<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Command\CreateInvitation;
use App\Contributions\Command\CreateTopic;
use App\Contributions\Command\DeleteTopic;
use App\Contributions\Command\EditTopic;
use App\Contributions\Command\SetTopicState;
use App\Contributions\Event\InvitationStateChanged;
use App\Contributions\Exception\TopicHasInvitations;
use App\Contributions\Exception\TopicNotFound;
use App\Contributions\ReadModel\PieceProgress;
use App\Contributions\ReadModel\TopicQuery;
use App\Contributions\ReadModel\TopicRow;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\PieceStage;
use App\Contributions\ValueObject\TopicState;
use App\Factory\InvitationFactory;
use App\Factory\TopicFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The commands of a topic (#99, R-103), and how its state follows its invitations (R-105).
 */
final class TopicCommandsTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_create_and_edit_store_every_field_and_the_order_of_the_questions(): void
    {
        $id = EntityId::generate();
        $this->dispatch(new CreateTopic($id, 'Hochzeitsauto', 'oldtimer mieten', 90, 'Vermieter', 'Das Auto', ['Zweite?', 'Erste?', 'Dritte?']));

        self::assertEquals(
            new TopicRow($id, 'Hochzeitsauto', 'oldtimer mieten', 90, 'Vermieter', 'Das Auto', ['Zweite?', 'Erste?', 'Dritte?'], TopicState::Open, 0, new PieceProgress(InvitationKind::Guide, PieceStage::Open, topicId: $id)),
            $this->topic($id),
        );

        $this->dispatch(new EditTopic($id, 'Kutsche', null, 0, 'Kutscherin', 'Die Kutsche', ['Dritte?', 'Zweite?']));

        self::assertEquals(
            new TopicRow($id, 'Kutsche', null, 0, 'Kutscherin', 'Die Kutsche', ['Dritte?', 'Zweite?'], TopicState::Open, 0, new PieceProgress(InvitationKind::Guide, PieceStage::Open, topicId: $id)),
            $this->topic($id),
        );
        self::assertSame([CreateTopic::class, EditTopic::class], array_column($this->audit($id), 'command'));
    }

    public function test_staff_set_the_state_also_backwards(): void
    {
        $id = TopicFactory::createOne()->id();

        $this->dispatch(new SetTopicState($id, TopicState::Published));
        self::assertSame(TopicState::Published, $this->topic($id)?->state);

        $this->dispatch(new SetTopicState($id, TopicState::Open));
        self::assertSame(TopicState::Open, $this->topic($id)?->state);

        $audit = $this->audit($id);
        self::assertCount(2, $audit);
        self::assertStringContainsString('published', (string) $audit[0]['changes']);
    }

    public function test_delete_removes_a_topic_without_invitations(): void
    {
        $id = TopicFactory::createOne()->id();

        $this->dispatch(new DeleteTopic($id));

        self::assertNull($this->topic($id));
    }

    public function test_a_topic_with_an_invitation_stays(): void
    {
        $topic = TopicFactory::createOne();
        InvitationFactory::createOne(['kind' => InvitationKind::Guide, 'topic' => $topic]);

        try {
            $this->dispatch(new DeleteTopic($topic->id()));
            self::fail('A topic with an invitation was deleted.');
        } catch (HandlerFailedException $exception) {
            self::assertInstanceOf(TopicHasInvitations::class, $exception->getPrevious());
        }
        self::assertNotNull($this->topic($topic->id()));
    }

    public function test_an_invitation_stores_its_topic_and_refuses_an_unknown_one(): void
    {
        $topicId = TopicFactory::createOne()->id();
        $id = EntityId::generate();

        $this->dispatch(new CreateInvitation($id, InvitationKind::Guide, 'Gina', null, null, null, null, $topicId));
        self::assertSame($topicId, $this->connection->fetchOne('SELECT topic_id FROM contribution_invitations WHERE id = ?', [$id]));

        foreach ([EntityId::generate(), 'keine-id'] as $unknown) {
            try {
                $this->dispatch(new CreateInvitation(EntityId::generate(), InvitationKind::Guide, 'Gina', null, null, null, null, $unknown));
                self::fail('An unknown topic was accepted.');
            } catch (HandlerFailedException $exception) {
                self::assertInstanceOf(TopicNotFound::class, $exception->getPrevious());
            }
        }
    }

    public function test_the_state_follows_the_events_of_an_invitation(): void
    {
        $topic = TopicFactory::createOne();
        $invitationId = InvitationFactory::createOne(['kind' => InvitationKind::Guide, 'topic' => $topic])->id();

        foreach ([
            [InvitationState::Open, TopicState::Requested],
            [InvitationState::Opened, TopicState::Requested],
            [InvitationState::Started, TopicState::InProgress],
            [InvitationState::Submitted, TopicState::Submitted],
            [InvitationState::Open, TopicState::Submitted],
        ] as [$invitation, $expected]) {
            $this->publish($invitationId, $invitation);
            self::assertSame($expected, $this->topic($topic->id())?->state, $invitation->value);
        }
        self::assertSame([], $this->audit($topic->id()));
    }

    public function test_an_invitation_without_a_topic_moves_none(): void
    {
        $before = $this->states();

        $this->publish(InvitationFactory::createOne()->id(), InvitationState::Started);

        self::assertSame($before, $this->states());
    }

    /**
     * Past `ContributionsEvents`, which would hide a failing listener.
     */
    private function publish(string $invitationId, InvitationState $state): void
    {
        $dispatcher = self::getContainer()->get(EventDispatcherInterface::class);
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new InvitationStateChanged($invitationId, $state));
    }

    private function dispatch(object $command): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch($command);
    }

    private function topic(string $id): ?TopicRow
    {
        $topics = self::getContainer()->get(TopicQuery::class);
        self::assertInstanceOf(TopicQuery::class, $topics);

        return $topics->find($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function states(): array
    {
        return $this->connection->fetchAllKeyValue('SELECT id, state FROM contribution_topics ORDER BY id');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function audit(string $id): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT command, changes::text AS changes FROM admin_audit_log WHERE subject_type = 'contribution_topic' AND subject_id = ? ORDER BY created_at, id",
            [$id],
        );
    }
}
