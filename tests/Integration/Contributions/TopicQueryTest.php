<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Command\TakeOverGuide;
use App\Contributions\Entity\Invitation;
use App\Contributions\Entity\Topic;
use App\Contributions\ReadModel\GuideWithoutTopicQuery;
use App\Contributions\ReadModel\GuideWithoutTopicRow;
use App\Contributions\ReadModel\TopicQuery;
use App\Contributions\ReadModel\TopicRow;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\NextStep;
use App\Contributions\ValueObject\PieceStage;
use App\Contributions\ValueObject\TopicState;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\TopicFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The stage of a topic follows the guide made from it, and the state only until there is one (#108, R-105, S30, #92).
 */
final class TopicQueryTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_the_stage_follows_the_date_of_the_guide(): void
    {
        $topic = TopicFactory::new()->inState(TopicState::Submitted)->create();
        $other = TopicFactory::new()->inState(TopicState::Requested)->create();
        $invitation = $this->sent($topic);
        $this->assertStage(PieceStage::Submitted, null, NextStep::ViewAnswers, $topic, 'sent');

        $guide = $this->takeOver($invitation);
        $this->assertStage(PieceStage::Draft, $guide, NextStep::EditText, $topic, 'a draft');

        $this->publish($guide, '0');
        $this->assertStage(PieceStage::Published, $guide, NextStep::ViewPage, $topic, 'public from today');
        $this->assertStage(PieceStage::Requested, null, NextStep::Invite, $other, 'another topic');

        $this->publish($guide, '1');
        $this->assertStage(PieceStage::Scheduled, $guide, NextStep::EditText, $topic, 'planned for tomorrow');

        $this->publish($guide, '-1');
        $this->assertStage(PieceStage::Published, $guide, NextStep::ViewPage, $topic, 'public since yesterday');

        $this->connection->executeStatement('DELETE FROM guides');
        $this->assertStage(PieceStage::Submitted, null, NextStep::ViewAnswers, $topic, 'the guide was deleted');
    }

    public function test_of_several_guides_the_furthest_counts(): void
    {
        $topic = TopicFactory::new()->inState(TopicState::Submitted)->create();
        $first = $this->takeOver($this->sent($topic));
        $second = $this->takeOver($this->sent($topic));
        $third = $this->takeOver($this->sent($topic));

        $this->publish($second, '3');
        $this->assertStage(PieceStage::Scheduled, $second, NextStep::EditText, $topic, 'scheduled before draft');
        $this->publish($third, '0');
        $this->assertStage(PieceStage::Published, $third, NextStep::ViewPage, $topic, 'live before scheduled');
        $this->publish($first, '-3');
        $this->assertStage(PieceStage::Published, $first, NextStep::ViewPage, $topic, 'the older of two live ones');
    }

    public function test_the_link_is_the_newest_that_still_works(): void
    {
        $topic = TopicFactory::new()->inState(TopicState::Requested)->create();
        $this->assertStage(PieceStage::Requested, null, NextStep::Invite, $topic, 'nobody was invited');

        $guide = ['kind' => InvitationKind::Guide, 'topic' => $topic];
        $older = InvitationFactory::createOne($guide + ['at' => new \DateTimeImmutable('-2 days')]);
        $newer = InvitationFactory::new()->started()->create($guide + ['at' => new \DateTimeImmutable('-1 day')]);
        InvitationFactory::new()->locked()->create($guide);
        InvitationFactory::new()->submitted()->create($guide);
        InvitationFactory::new()->expired()->create($guide);

        $row = $this->topic($topic);
        self::assertSame([$newer->token(), NextStep::CopyLink, 5], [$row->progress->linkToken, $row->progress->nextStep(), $row->invitations]);

        $this->connection->executeStatement('UPDATE contribution_invitations SET locked_at = now() WHERE id = ?', [$newer->id()]);
        self::assertSame($older->token(), $this->topic($topic)->progress->linkToken);

        $this->connection->executeStatement('UPDATE contribution_invitations SET locked_at = now() WHERE id = ?', [$older->id()]);
        $this->assertStage(PieceStage::Requested, null, NextStep::Invite, $topic, 'no link works');
    }

    public function test_a_state_set_by_hand_offers_only_what_exists(): void
    {
        foreach ([[TopicState::Open, NextStep::Invite], [TopicState::Submitted, NextStep::Invite], [TopicState::Published, null]] as [$state, $step]) {
            $topic = TopicFactory::new()->inState($state)->create();
            $this->assertStage(PieceStage::ofTopic($state), null, $step, $topic, $state->value);
        }
    }

    public function test_guides_without_a_topic(): void
    {
        $ofTopic = $this->takeOver($this->sent(TopicFactory::createOne()));
        $deleted = $this->sent(TopicFactory::createOne());
        $orphan = $this->takeOver($deleted);
        self::assertSame([], $this->withoutTopic());

        $this->connection->executeStatement('DELETE FROM contribution_invitations WHERE id = ?', [$deleted->id()]);
        $author = $this->connection->fetchOne('SELECT author_id FROM guides WHERE id = ?', [$ofTopic]);
        $byHand = EntityId::generate();
        $this->connection->executeStatement(
            "INSERT INTO guides (id, slug, h1, author_id, published_on, updated_at) VALUES (?, 'von-hand', 'Von Hand', ?, '2026-01-15', now() + interval '1 day')",
            [$byHand, $author],
        );

        $rows = $this->withoutTopic();
        self::assertSame([$byHand, $orphan], array_map(static fn (GuideWithoutTopicRow $row): string => $row->id, $rows));
        self::assertSame(['Von Hand', 'Anna Muster', PieceStage::Published, NextStep::ViewPage], [$rows[0]->h1, $rows[0]->authorName, $rows[0]->progress->stage, $rows[0]->progress->nextStep()]);
        self::assertSame('2026-01-15', $rows[0]->progress->publishedOn?->format('Y-m-d'));
        self::assertSame([PieceStage::Draft, NextStep::EditText], [$rows[1]->progress->stage, $rows[1]->progress->nextStep()]);
    }

    /**
     * @return list<GuideWithoutTopicRow>
     *
     * @phpstan-impure
     */
    private function withoutTopic(): array
    {
        return (new GuideWithoutTopicQuery($this->connection))->all();
    }

    private function sent(Topic $topic): Invitation
    {
        $invitation = InvitationFactory::new()->submitted()->create(['kind' => InvitationKind::Guide, 'topic' => $topic]);
        QuestionnaireSubmissionFactory::new()
            ->answers(['full_name' => 'Anna Muster', 'profession' => 'dj_music', 'portrait' => 'Ich lege auf.'], 4)
            ->submitted()
            ->create(['invitation' => $invitation]);

        return $invitation;
    }

    private function takeOver(Invitation $invitation): string
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new TakeOverGuide($invitation->id()));
        $guide = $this->connection->fetchOne('SELECT guide_id FROM contribution_submissions WHERE invitation_id = ?', [$invitation->id()]);
        self::assertIsString($guide);

        return $guide;
    }

    /**
     * @param numeric-string $days from today in Zurich
     */
    private function publish(string $guide, string $days): void
    {
        $this->connection->executeStatement("UPDATE guides SET published_on = (now() AT TIME ZONE 'Europe/Zurich')::date + :days::int WHERE id = :id", ['days' => $days, 'id' => $guide]);
    }

    private function topic(Topic $topic): TopicRow
    {
        $row = (new TopicQuery($this->connection))->find($topic->id());
        self::assertNotNull($row);

        return $row;
    }

    private function assertStage(PieceStage $stage, ?string $guideId, ?NextStep $step, Topic $topic, string $case): void
    {
        $listed = array_find((new TopicQuery($this->connection))->all(), static fn (TopicRow $row): bool => $row->id === $topic->id());
        foreach (['find()' => $this->topic($topic), 'all()' => $listed] as $method => $row) {
            self::assertSame($stage, $row?->progress->stage, $case.', '.$method);
            self::assertSame($guideId, $row->progress->postId, $case.', '.$method);
            self::assertSame($step, $row->progress->nextStep(), $case.', '.$method);
        }
    }
}
