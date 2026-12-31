<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Factory\PortalUserFactory;
use App\Factory\PortalVenueAccessFactory;
use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Portal\Command\RememberEntryScreen;
use App\Portal\Command\SaveEntryDraft;
use App\Portal\Command\StartEntry;
use App\Portal\Entity\PortalUser;
use App\Portal\Exception\EntryDraftNotFound;
use App\Portal\Exception\TooManyUnfinishedLocations;
use App\Portal\ReadModel\EntryDraftQuery;
use App\Portal\ReadModel\SubmissionQuery;
use App\Portal\ValueObject\EntryAnswers;
use App\Portal\ValueObject\EntryScreen;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * An entry before its location exists (#97): starting, saving, whose draft it is, and the limit it counts towards.
 */
final class EntryDraftTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase;

    public function test_a_start_creates_a_draft_on_the_first_screen(): void
    {
        $manager = PortalUserFactory::createOne();

        $draft = $this->query()->find($this->start($manager), $manager->id());

        self::assertSame(EntryScreen::Kind, $draft?->screen);
        self::assertEquals(new EntryAnswers(), $draft->answers);
        self::assertSame('{}', $this->connection->fetchOne('SELECT answers::text FROM portal_entry_drafts'));
    }

    public function test_an_empty_draft_is_taken_up_again_and_an_answered_one_is_not(): void
    {
        $manager = PortalUserFactory::createOne();
        $first = $this->start($manager);

        self::assertSame($first, $this->start($manager));

        $this->save($first, $manager, ['kind' => 'castle'], EntryScreen::Setting);
        self::assertNotSame($first, $this->start($manager));
    }

    public function test_the_tenth_entry_is_allowed_and_the_eleventh_refused(): void
    {
        $manager = PortalUserFactory::createOne();
        for ($i = 0; $i < 5; ++$i) {
            $venue = VenueFactory::createOne(['status' => VenueStatus::Unpublished]);
            SubmissionFactory::createOne(['venue' => $venue]);
            PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);
        }
        for ($i = 0; $i < 5; ++$i) {
            $this->save($this->start($manager), $manager, ['setting' => 'lake'], EntryScreen::Setting);
        }

        try {
            $this->start($manager);
            self::fail('The account is at its limit.');
        } catch (HandlerFailedException $failure) {
            self::assertInstanceOf(TooManyUnfinishedLocations::class, $failure->getPrevious());
        }

        self::assertCount(5, $this->query()->ofManager($manager->id()));
    }

    public function test_saving_merges_the_answers_and_null_takes_one_back(): void
    {
        $manager = PortalUserFactory::createOne();
        $id = $this->start($manager);

        $this->save($id, $manager, ['kind' => 'castle'], EntryScreen::Setting);
        $this->save($id, $manager, ['setting' => 'lake'], EntryScreen::Address);
        $draft = $this->query()->find($id, $manager->id());
        self::assertSame(EntryScreen::Address, $draft?->screen);
        self::assertEquals(new EntryAnswers(kind: VenueKind::Castle, setting: 'lake'), $draft->answers);

        $this->save($id, $manager, ['setting' => null], EntryScreen::Setting);
        self::assertEquals(new EntryAnswers(kind: VenueKind::Castle), $this->query()->find($id, $manager->id())?->answers);

        $this->save($id, $manager, ['kind' => null], EntryScreen::Kind);
        self::assertSame('{}', $this->connection->fetchOne('SELECT answers::text FROM portal_entry_drafts'));
    }

    public function test_the_last_one_worked_on_comes_first(): void
    {
        $manager = PortalUserFactory::createOne();
        $clock = self::mockTime('2026-12-31 10:00:00 UTC');
        $older = $this->start($manager);
        $this->save($older, $manager, ['kind' => 'castle'], EntryScreen::Setting);
        $newer = $this->start($manager);
        $this->save($newer, $manager, ['kind' => 'villa'], EntryScreen::Setting);
        self::assertSame([$newer, $older], array_column($this->query()->ofManager($manager->id()), 'id'));

        $clock->sleep(60);
        $this->save($older, $manager, ['setting' => 'lake'], EntryScreen::Address);

        self::assertSame([$older, $newer], array_column($this->query()->ofManager($manager->id()), 'id'));
    }

    public function test_another_managers_draft_is_not_found(): void
    {
        $owner = PortalUserFactory::createOne();
        $other = PortalUserFactory::createOne();
        $id = $this->start($owner);

        self::assertNull($this->query()->find($id, $other->id()));
        self::assertSame([], $this->query()->ofManager($other->id()));

        try {
            $this->save($id, $other, ['kind' => 'castle'], EntryScreen::Setting);
            self::fail('The draft belongs to another manager.');
        } catch (HandlerFailedException $failure) {
            self::assertInstanceOf(EntryDraftNotFound::class, $failure->getPrevious());
        }

        self::assertEquals(new EntryAnswers(), $this->query()->find($id, $owner->id())?->answers);
    }

    public function test_the_drafts_go_with_their_manager(): void
    {
        $manager = PortalUserFactory::createOne();
        $this->start($manager);

        $this->connection->executeStatement('DELETE FROM portal_users WHERE id = ?', [$manager->id()]);

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM portal_entry_drafts'));
    }

    public function test_a_location_remembers_its_screen_and_forgets_it(): void
    {
        $venue = VenueFactory::createOne(['status' => VenueStatus::Unpublished]);
        SubmissionFactory::createOne(['venue' => $venue]);
        $submissions = self::getContainer()->get(SubmissionQuery::class);
        self::assertInstanceOf(SubmissionQuery::class, $submissions);
        self::assertNull($submissions->currentScreen($venue->id()));

        $this->bus()->dispatch(new RememberEntryScreen($venue->number(), EntryScreen::Guests));
        self::assertSame(EntryScreen::Guests, $submissions->currentScreen($venue->id()));

        $this->bus()->dispatch(new RememberEntryScreen($venue->number(), null));
        self::assertNull($submissions->currentScreen($venue->id()));
    }

    public function test_a_claimed_location_has_no_screen_to_remember(): void
    {
        $venue = VenueFactory::createOne();

        $this->bus()->dispatch(new RememberEntryScreen($venue->number(), EntryScreen::Guests));

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM portal_submissions'));
    }

    private function start(PortalUser $manager): string
    {
        $id = $this->bus()->dispatch(new StartEntry($manager->id()))->last(HandledStamp::class)?->getResult();
        self::assertIsString($id);

        return $id;
    }

    /**
     * @param array<string, scalar|null> $answers
     */
    private function save(string $id, PortalUser $manager, array $answers, EntryScreen $screen): void
    {
        $this->bus()->dispatch(new SaveEntryDraft($id, $manager->id(), $answers, $screen));
    }

    private function query(): EntryDraftQuery
    {
        return new EntryDraftQuery($this->connection);
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
