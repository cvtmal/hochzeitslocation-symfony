<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Command\TakeOverGuide;
use App\Contributions\ReadModel\TopicQuery;
use App\Contributions\ReadModel\TopicRow;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\TopicState;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\TopicFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * A topic is Published while the guide made from it is public (#108, R-105, S30).
 */
final class TopicQueryTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_the_state_follows_the_date_of_the_guide(): void
    {
        $topic = TopicFactory::new()->inState(TopicState::Submitted)->create();
        $id = $topic->id();
        $other = TopicFactory::new()->inState(TopicState::Requested)->create()->id();
        $invitation = InvitationFactory::new()->submitted()->create(['kind' => InvitationKind::Guide, 'topic' => $topic]);
        QuestionnaireSubmissionFactory::new()
            ->answers(['full_name' => 'Anna Muster', 'profession' => 'dj_music', 'portrait' => 'Ich lege auf.'], 4)
            ->submitted()
            ->create(['invitation' => $invitation]);
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new TakeOverGuide($invitation->id()));
        $guide = $this->connection->fetchOne('SELECT id FROM guides');
        self::assertIsString($guide);

        $this->assertState(TopicState::Submitted, null, $id, 'a draft');

        $this->publish('0');
        $this->assertState(TopicState::Published, $guide, $id, 'public from today');
        $this->assertState(TopicState::Requested, null, $other, 'another topic');

        $this->publish('1');
        $this->assertState(TopicState::Submitted, null, $id, 'planned for tomorrow');

        $this->publish('-1');
        $this->assertState(TopicState::Published, $guide, $id, 'public since yesterday');

        $this->connection->executeStatement('DELETE FROM guides');
        $this->assertState(TopicState::Submitted, null, $id, 'the guide was deleted');
    }

    /**
     * @param numeric-string $days from today in Zurich
     */
    private function publish(string $days): void
    {
        $this->connection->executeStatement("UPDATE guides SET published_on = (now() AT TIME ZONE 'Europe/Zurich')::date + :days::int", ['days' => $days]);
    }

    private function assertState(TopicState $state, ?string $liveGuideId, string $topicId, string $case): void
    {
        $query = new TopicQuery($this->connection);
        $listed = array_find($query->all(), static fn (TopicRow $row): bool => $row->id === $topicId);
        foreach (['find()' => $query->find($topicId), 'all()' => $listed] as $method => $row) {
            self::assertSame($state, $row?->state, $case.', '.$method);
            self::assertSame($liveGuideId, $row->liveGuideId, $case.', '.$method);
        }
    }
}
