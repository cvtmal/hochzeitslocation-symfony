<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\ReadModel\InvitationListQuery;
use App\Contributions\ReadModel\InvitationRow;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\NextStep;
use App\Contributions\ValueObject\PieceStage;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\TopicFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * The invitations with the post made from each (#92): the list of the Location-Empfehlungen and the page of a topic.
 */
final class InvitationListQueryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase {
        setUp as private openTransaction;
    }

    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2027-01-01 10:00:00 UTC');
        self::mockTime($this->now);
        $this->openTransaction();
        $this->connection->executeStatement('DELETE FROM contribution_invitations');
        $this->connection->executeStatement('DELETE FROM expert_reports');
    }

    public function test_an_invitation_without_a_report_goes_by_its_state(): void
    {
        $venue = VenueFactory::createOne(['name' => 'Schloss Laufen']);
        $open = InvitationFactory::createOne(['name' => 'Offen', 'venue' => $venue]);
        $opened = InvitationFactory::new()->opened()->create(['name' => 'Geöffnet']);
        InvitationFactory::new()->started()->create(['name' => 'Begonnen']);
        $sent = InvitationFactory::new()->submitted()->create(['name' => 'Gesendet']);
        QuestionnaireSubmissionFactory::new()->answers(['location' => ['text' => 'Unser Garten, Stäfa', 'venue' => null]], 7)->submitted()->create(['invitation' => $sent]);
        $locked = InvitationFactory::new()->locked()->create(['name' => 'Gesperrt']);
        InvitationFactory::new()->expired()->create(['name' => 'Abgelaufen']);
        InvitationFactory::createOne(['name' => 'Hochzeitstipp', 'kind' => InvitationKind::Guide, 'topic' => TopicFactory::createOne()]);

        $rows = $this->byName();

        self::assertCount(6, $rows);
        $steps = array_map(static fn (InvitationRow $row): array => [$row->progress->stage, $row->progress->nextStep()], $rows);
        self::assertEquals([
            'Offen' => [PieceStage::Requested, NextStep::CopyLink],
            'Geöffnet' => [PieceStage::Requested, NextStep::CopyLink],
            'Begonnen' => [PieceStage::InProgress, NextStep::CopyLink],
            'Gesendet' => [PieceStage::Submitted, NextStep::ViewAnswers],
            'Gesperrt' => [PieceStage::Requested, NextStep::OpenInvitation],
            'Abgelaufen' => [PieceStage::Requested, NextStep::OpenInvitation],
        ], $steps);
        self::assertSame([$open->id(), 'Schloss Laufen', $open->token()], [$rows['Offen']->id, $rows['Offen']->venueName, $rows['Offen']->progress->linkToken]);
        self::assertNull($rows['Offen']->lastActivityAt);
        self::assertEquals($this->now, $rows['Geöffnet']->lastActivityAt);
        self::assertSame($opened->token(), $rows['Geöffnet']->progress->linkToken);
        self::assertSame([$sent->id(), 'Unser Garten, Stäfa'], [$rows['Gesendet']->progress->sentInvitationId, $rows['Gesendet']->venueName]);
        self::assertSame([$locked->id(), true, false], [$rows['Gesperrt']->progress->invitationId, $rows['Gesperrt']->locked, $rows['Gesperrt']->expired]);
        self::assertSame([false, true], [$rows['Abgelaufen']->locked, $rows['Abgelaufen']->expired]);
    }

    public function test_a_report_shares_the_row_of_its_invitation_and_has_one_of_its_own_without(): void
    {
        $venue = VenueFactory::createOne(['name' => 'Schloss Laufen']);
        $invitation = InvitationFactory::new()->submitted()->create(['name' => 'Anna Muster']);
        QuestionnaireSubmissionFactory::new()->answers(['full_name' => 'Anna Muster'], 7)->submitted()->create(['invitation' => $invitation]);
        $draft = $this->report('entwurf', $venue->id(), null, '2027-01-02 10:00:00+00');
        $live = $this->report('live', $venue->id(), '2026-01-15', '2027-01-03 10:00:00+00');
        $this->connection->executeStatement('UPDATE contribution_submissions SET expert_report_id = ?', [$draft]);

        $page = $this->list()->expertReports(1, $this->now);

        self::assertSame(2, $page->total);
        [$first, $second] = $page->rows;
        self::assertSame([null, 'Toni', 'Titel live', 'Schloss Laufen'], [$first->id, $first->name, $first->postTitle, $first->venueName]);
        self::assertSame([$live, PieceStage::Published, NextStep::ViewPage, 'live'], [$first->progress->postId, $first->progress->stage, $first->progress->nextStep(), $first->progress->postSlug]);
        self::assertFalse($first->expired);
        self::assertSame([$invitation->id(), 'Anna Muster', 'Titel entwurf', 'Schloss Laufen'], [$second->id, $second->name, $second->postTitle, $second->venueName]);
        self::assertSame([$draft, PieceStage::Draft, NextStep::EditText], [$second->progress->postId, $second->progress->stage, $second->progress->nextStep()]);
        self::assertEquals(new \DateTimeImmutable('2027-01-02 10:00:00 UTC'), $second->lastActivityAt);
    }

    public function test_the_last_activity_comes_first_and_the_page_is_clamped(): void
    {
        InvitationFactory::createOne(['name' => 'Älteste', 'at' => $this->now->modify('-70 days')]);
        InvitationFactory::createMany(InvitationListQuery::PER_PAGE - 1, ['at' => $this->now->modify('-1 day')]);
        InvitationFactory::createOne(['name' => 'Neueste']);

        $first = $this->list()->expertReports(1, $this->now);
        self::assertSame([InvitationListQuery::PER_PAGE + 1, 2], [$first->total, $first->lastPage]);
        self::assertCount(InvitationListQuery::PER_PAGE, $first->rows);
        self::assertSame('Neueste', $first->rows[0]->name);

        $second = $this->list()->expertReports(2, $this->now);
        self::assertSame(['Älteste'], array_map(static fn (InvitationRow $row): string => $row->name, $second->rows));
        self::assertSame(2, $this->list()->expertReports(\PHP_INT_MAX, $this->now)->page);
        self::assertSame(1, $this->list()->expertReports(-3, $this->now)->page);
    }

    public function test_an_empty_list_has_one_page(): void
    {
        $page = $this->list()->expertReports(1, $this->now);

        self::assertSame([], $page->rows);
        self::assertSame(1, $page->lastPage);
    }

    public function test_of_topic_lists_its_invitations_newest_first(): void
    {
        $topic = TopicFactory::createOne();
        $guide = ['kind' => InvitationKind::Guide, 'topic' => $topic];
        InvitationFactory::createOne($guide + ['name' => 'Erste', 'at' => $this->now->modify('-1 day')]);
        InvitationFactory::createOne($guide + ['name' => 'Zweite']);
        InvitationFactory::createOne(['kind' => InvitationKind::Guide, 'topic' => TopicFactory::createOne()]);

        $rows = $this->list()->ofTopic($topic->id(), $this->now);

        self::assertSame(['Zweite', 'Erste'], array_map(static fn (InvitationRow $row): string => $row->name, $rows));
        self::assertSame([InvitationKind::Guide, NextStep::CopyLink], [$rows[0]->progress->kind, $rows[0]->progress->nextStep()]);
    }

    private function report(string $slug, string $venueId, ?string $publishedOn, string $updatedAt): string
    {
        $author = $this->connection->fetchOne("SELECT id FROM authors WHERE slug = 'toni'");
        if (!\is_string($author)) {
            $author = EntityId::generate();
            $this->connection->executeStatement("INSERT INTO authors (id, slug, name) VALUES (?, 'toni', 'Toni')", [$author]);
        }
        $id = EntityId::generate();
        $this->connection->executeStatement(
            'INSERT INTO expert_reports (id, slug, h1, body, venue_id, author_id, published_on, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $slug, 'Titel '.$slug, 'Text', $venueId, $author, $publishedOn, $updatedAt],
        );

        return $id;
    }

    /**
     * @return array<string, InvitationRow>
     */
    private function byName(): array
    {
        $rows = [];
        foreach ($this->list()->expertReports(1, $this->now)->rows as $row) {
            $rows[$row->name] = $row;
        }

        return $rows;
    }

    private function list(): InvitationListQuery
    {
        return new InvitationListQuery($this->connection);
    }
}
