<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Command\CreateInvitation;
use App\Contributions\Command\DeleteInvitation;
use App\Contributions\Command\ExtendInvitation;
use App\Contributions\Command\LockInvitation;
use App\Contributions\Command\OpenInvitation;
use App\Contributions\Exception\InvitationNotFound;
use App\Contributions\Exception\InvitationVenueNotFound;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationToken;
use App\Contributions\ValueObject\Profession;
use App\Factory\InvitationFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * The commands of an invitation (#95, R-87): what they store, and that the audit log names nobody.
 */
final class InvitationCommandsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_create_stores_trimmed_values_a_token_and_60_days(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $venue = VenueFactory::createOne();
        $id = EntityId::generate();

        $this->dispatch(new CreateInvitation($id, InvitationKind::ExpertReport, ' Anna Muster ', ' anna@example.ch ', Profession::DjMusic, $venue->id(), '  '));

        $row = $this->row($id);
        self::assertIsString($row['token']);
        self::assertTrue(InvitationToken::isValid($row['token']));
        self::assertSame('Anna Muster', $row['name']);
        self::assertSame('anna@example.ch', $row['email']);
        self::assertSame('dj_music', $row['profession']);
        self::assertSame($venue->id(), $row['venue_id']);
        self::assertNull($row['note']);
        self::assertSame('open', $row['state']);
        self::assertNull($row['last_activity_at']);
        self::assertSame('2027-03-02', substr((string) $row['expires_at'], 0, 10));
    }

    public function test_create_refuses_an_unknown_venue(): void
    {
        foreach ([EntityId::generate(), 'keine-id'] as $venueId) {
            try {
                $this->dispatch(new CreateInvitation(EntityId::generate(), InvitationKind::ExpertReport, 'Anna', null, null, $venueId, null));
                self::fail('An unknown venue was accepted.');
            } catch (HandlerFailedException $exception) {
                self::assertInstanceOf(InvitationVenueNotFound::class, $exception->getPrevious());
            }
        }
    }

    public function test_the_audit_row_of_a_creation_names_nobody(): void
    {
        $id = EntityId::generate();
        $this->dispatch(new CreateInvitation($id, InvitationKind::Guide, 'Anna Muster', 'anna@example.ch', null, null, 'geheime Notiz'));

        $audit = $this->audit($id);
        self::assertCount(1, $audit);
        self::assertSame(CreateInvitation::class, $audit[0]['command']);
        $stored = json_encode($audit, \JSON_THROW_ON_ERROR);
        self::assertStringContainsString('guide', $stored);
        $token = $this->row($id)['token'];
        self::assertIsString($token);
        foreach (['Anna', 'example.ch', 'Notiz', $token] as $private) {
            self::assertStringNotContainsString($private, $stored);
        }
    }

    public function test_extend_counts_from_now_and_lock_and_delete_work(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $id = InvitationFactory::createOne()->id();

        self::mockTime('2027-02-01 10:00:00 UTC');
        $this->dispatch(new ExtendInvitation($id));
        self::assertSame('2027-04-02', substr((string) $this->row($id)['expires_at'], 0, 10));
        self::assertNull($this->row($id)['locked_at']);

        $this->dispatch(new LockInvitation($id));
        self::assertNotNull($this->row($id)['locked_at']);

        $this->dispatch(new DeleteInvitation($id));
        self::assertSame(0, $this->connection->fetchOne('SELECT COUNT(*) FROM contribution_invitations WHERE id = ?', [$id]));
        self::assertSame(
            [ExtendInvitation::class, LockInvitation::class, DeleteInvitation::class],
            array_column($this->audit($id), 'command'),
        );
    }

    public function test_an_unknown_invitation_is_refused(): void
    {
        try {
            $this->dispatch(new LockInvitation(EntityId::generate()));
            self::fail('An unknown invitation was accepted.');
        } catch (HandlerFailedException $exception) {
            self::assertInstanceOf(InvitationNotFound::class, $exception->getPrevious());
        }
    }

    public function test_open_changes_the_state_once_and_is_not_audited(): void
    {
        $id = InvitationFactory::createOne()->id();

        self::assertTrue($this->dispatch(new OpenInvitation($id)));
        self::assertFalse($this->dispatch(new OpenInvitation($id)));

        self::assertSame('opened', $this->row($id)['state']);
        self::assertSame([], $this->audit($id));
    }

    public function test_the_invitation_outlives_its_venue(): void
    {
        $venue = VenueFactory::createOne();
        $id = InvitationFactory::createOne(['venue' => $venue])->id();

        $this->connection->executeStatement('DELETE FROM venues WHERE id = ?', [$venue->id()]);

        self::assertNull($this->row($id)['venue_id']);
    }

    private function dispatch(object $command): mixed
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus->dispatch($command)->last(HandledStamp::class)?->getResult();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM contribution_invitations WHERE id = ?', [$id]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function audit(string $id): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT command, changes::text AS changes FROM admin_audit_log WHERE subject_type = 'contribution_invitation' AND subject_id = ? ORDER BY created_at, id",
            [$id],
        );
    }
}
