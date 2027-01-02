<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Crm\Command\ActivateDealPackage;
use App\Crm\Command\ChangeContractTerm;
use App\Crm\Command\ChangeDealProperty;
use App\Crm\Command\CreateDeal;
use App\Crm\Command\DeleteCompany;
use App\Crm\Command\DeleteDeal;
use App\Crm\Command\MoveDealStage;
use App\Crm\Command\WinDeal;
use App\Crm\Entity\ActivityType;
use App\Crm\Entity\Deal;
use App\Crm\Exception\CompanyHasDeals;
use App\Crm\Exception\CompanyHasNoVenue;
use App\Crm\Exception\CompanyNotFound;
use App\Crm\Exception\DealNeedsWinning;
use App\Crm\Exception\DealNotFound;
use App\Crm\Exception\InvalidPropertyValue;
use App\Crm\Exception\LostReasonRequired;
use App\Crm\Exception\PackageNotForSale;
use App\Crm\Exception\StaleProperty;
use App\Crm\Exception\UnknownDealStage;
use App\Crm\Exception\VenueNotLinked;
use App\Crm\ValueObject\DealProperty;
use App\Crm\ValueObject\LostReason;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\TaskFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * CRM-7's writes through command.bus against app_test in a rolled-back transaction: the rows, the rules, the lock
 * order (D11), and the audit row, which names fields or stage codes only.
 */
final class DealCommandsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase;

    public function test_a_new_deal_starts_at_new_with_its_links(): void
    {
        $venue = self::venue();
        $company = CompanyFactory::new()->withVenue($venue)->create();
        $owner = AdminUserFactory::createOne();
        $id = EntityId::generate();

        // 2027 in Zurich, still 2026 in UTC.
        self::mockTime('2026-12-31 23:30:00 UTC');
        $this->dispatch(new CreateDeal($id, $company->id(), Package::Premium, 120050, $owner->id()));

        self::assertSame(
            [
                'name' => 'Premium 2027',
                'company_id' => $company->id(),
                'venue_id' => $venue->id(),
                'package' => 'premium',
                'amount_rappen' => 120050,
                'contract_start_on' => null,
                'contract_end_on' => null,
                'expected_close_on' => null,
                'stage_code' => 'new',
                'owner_id' => $owner->id(),
                'started_by_id' => $owner->id(),
                'lost_reason' => null,
                'closed_at' => null,
            ],
            $this->connection->fetchAssociative('SELECT name, company_id, venue_id, package, amount_rappen, contract_start_on, contract_end_on, expected_close_on, stage_code, owner_id, started_by_id, lost_reason, closed_at FROM crm_deals WHERE id = ?', [$id]),
        );
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_deals WHERE id = ? AND stage_entered_at = created_at', $id));
        self::assertSame(
            [['command' => CreateDeal::class, 'changes' => ['fields' => ['name', 'venue', 'package', 'amount', 'owner', 'started_by']]]],
            $this->auditRows('deal', $id),
        );
    }

    public function test_a_deal_starts_with_package_and_price_open(): void
    {
        $starter = AdminUserFactory::createOne()->id();

        self::mockTime('2026-12-31 23:30:00 UTC');
        $id = $this->start($starter);

        self::assertSame(
            ['name' => 'Deal 2027', 'package' => null, 'amount_rappen' => null, 'stage_code' => 'new', 'owner_id' => $starter, 'started_by_id' => $starter],
            $this->connection->fetchAssociative('SELECT name, package, amount_rappen, stage_code, owner_id, started_by_id FROM crm_deals WHERE id = ?', [$id]),
        );
    }

    public function test_another_owner_does_not_change_who_started_the_deal(): void
    {
        $starter = AdminUserFactory::createOne()->id();
        $owner = AdminUserFactory::createOne()->id();
        $id = $this->start($starter);

        $this->dispatch(new ChangeDealProperty($id, DealProperty::Owner, $owner, $starter));
        $this->em->clear();
        $this->dispatch(new ChangeDealProperty($id, DealProperty::Owner, null, $owner));

        self::assertSame(
            ['owner_id' => null, 'started_by_id' => $starter],
            $this->connection->fetchAssociative('SELECT owner_id, started_by_id FROM crm_deals WHERE id = ?', [$id]),
        );
    }

    /** The year stays the one the deal was started in, in Zurich: here 2026, while it is still 2025 in UTC. */
    public function test_the_generated_name_follows_the_package(): void
    {
        $id = $this->start(AdminUserFactory::createOne()->id());
        $this->connection->executeStatement("UPDATE crm_deals SET created_at = '2025-12-31 23:30:00+00' WHERE id = ?", [$id]);

        $before = null;
        foreach (['standard' => 'Standard 2026', 'premium' => 'Premium 2026', '' => 'Deal 2026'] as $package => $name) {
            $this->em->clear();
            $this->dispatch(new ChangeDealProperty($id, DealProperty::Package, $package, $before));
            self::assertSame($name, $this->connection->fetchOne('SELECT name FROM crm_deals WHERE id = ?', [$id]));
            $before = $package;
        }
    }

    public function test_a_renamed_deal_keeps_its_name(): void
    {
        $id = $this->start(AdminUserFactory::createOne()->id());
        $name = (string) $this->connection->fetchOne('SELECT name FROM crm_deals WHERE id = ?', [$id]);

        $this->em->clear();
        $this->dispatch(new ChangeDealProperty($id, DealProperty::Name, 'Sommeraktion', $name));
        $this->em->clear();
        $this->dispatch(new ChangeDealProperty($id, DealProperty::Package, 'premium', null));

        self::assertSame(
            ['name' => 'Sommeraktion', 'package' => 'premium'],
            $this->connection->fetchAssociative('SELECT name, package FROM crm_deals WHERE id = ?', [$id]),
        );
    }

    public function test_a_new_deal_needs_a_company(): void
    {
        $this->failure(new CreateDeal(EntityId::generate(), EntityId::generate(), Package::Premium, 120000, AdminUserFactory::createOne()->id()), CompanyNotFound::class);
    }

    public function test_a_new_deal_needs_the_locations_eintrag(): void
    {
        $company = CompanyFactory::createOne();

        $failure = $this->failure(new CreateDeal(EntityId::generate(), $company->id(), Package::Premium, 120000, AdminUserFactory::createOne()->id()), CompanyHasNoVenue::class);

        self::assertSame($company->id(), $failure->companyId);
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_deals WHERE company_id = ?', $company->id()));
    }

    /**
     * @return iterable<string, array{DealProperty, string, string, string}>
     */
    public static function edits(): iterable
    {
        yield 'name' => [DealProperty::Name, '  Top Premium ', 'Top Premium', 'name'];
        yield 'package' => [DealProperty::Package, 'standard', 'standard', 'package'];
        yield 'amount as typed' => [DealProperty::Amount, "1'234.50", '123450', 'amount_rappen'];
        yield 'expected close' => [DealProperty::ExpectedClose, '2026-12-24', '2026-12-24', 'expected_close_on'];
    }

    #[DataProvider('edits')]
    public function test_an_edit_answers_the_stored_form(DealProperty $property, string $typed, string $stored, string $column): void
    {
        $deal = DealFactory::createOne(['name' => 'Premium']);
        $expected = DealProperty::Name === $property ? 'Premium' : null;

        self::assertSame($stored, $this->dispatch(new ChangeDealProperty($deal->id(), $property, $typed, $expected)));
        $this->em->clear();

        self::assertSame([['command' => ChangeDealProperty::class, 'changes' => ['field' => $property->value]]], $this->auditRows('deal', $deal->id()));
        self::assertSame($stored, (string) $this->connection->fetchOne('SELECT '.$column.' FROM crm_deals WHERE id = ?', [$deal->id()]));
    }

    public function test_a_stale_edit_is_refused_and_an_equal_value_is_a_no_op(): void
    {
        $deal = DealFactory::createOne(['name' => 'Premium', 'amountRappen' => 123450]);

        self::assertSame('name', $this->failure(new ChangeDealProperty($deal->id(), DealProperty::Name, 'Basic', 'Veraltet'), StaleProperty::class)->field);
        self::assertSame('123450', $this->dispatch(new ChangeDealProperty($deal->id(), DealProperty::Amount, "1'234.50", 'veraltet')));
        self::assertSame('Premium', $this->connection->fetchOne('SELECT name FROM crm_deals WHERE id = ?', [$deal->id()]));
    }

    public function test_a_field_can_be_emptied_but_the_name_cannot(): void
    {
        $deal = DealFactory::createOne(['name' => 'Premium', 'amountRappen' => 100]);

        self::assertNull($this->dispatch(new ChangeDealProperty($deal->id(), DealProperty::Amount, ' ', '100')));
        self::assertTrue($this->failure(new ChangeDealProperty($deal->id(), DealProperty::Name, ' ', 'Premium'), InvalidPropertyValue::class)->isRequired());
    }

    /**
     * @return iterable<string, array{DealProperty, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'three decimals' => [DealProperty::Amount, '12.345'];
        yield 'a negative amount' => [DealProperty::Amount, '-1'];
        yield 'above the limit' => [DealProperty::Amount, '100000000'];
        yield 'no date' => [DealProperty::ExpectedClose, 'morgen'];
        yield 'the 31st of a short month' => [DealProperty::ExpectedClose, '2027-02-31'];
        yield 'unknown package' => [DealProperty::Package, 'gold'];
        yield 'unknown owner' => [DealProperty::Owner, '019a0000-0000-7000-8000-00000000c999'];
    }

    #[DataProvider('unreadable')]
    public function test_a_value_that_cannot_be_read_is_refused(DealProperty $property, string $value): void
    {
        $deal = DealFactory::createOne();

        self::assertFalse($this->failure(new ChangeDealProperty($deal->id(), $property, $value, null), InvalidPropertyValue::class)->isRequired());
    }

    public function test_a_deal_never_sells_gratis(): void
    {
        $deal = DealFactory::createOne(['package' => Package::Standard]);

        self::assertSame(Package::Free, $this->failure(new ChangeDealProperty($deal->id(), DealProperty::Package, 'free', 'standard'), PackageNotForSale::class)->package);
        self::assertSame('standard', $this->connection->fetchOne('SELECT package FROM crm_deals WHERE id = ?', [$deal->id()]));
        self::assertSame([], $this->auditRows('deal', $deal->id()));

        $id = EntityId::generate();
        $this->failure(new CreateDeal($id, CompanyFactory::new()->withVenue(self::venue())->create()->id(), Package::Free, 0, AdminUserFactory::createOne()->id()), PackageNotForSale::class);
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM crm_deals WHERE id = ?', [$id]));
    }

    public function test_the_package_can_be_emptied_and_set_again(): void
    {
        $deal = DealFactory::createOne(['package' => Package::Premium]);

        self::assertNull($this->dispatch(new ChangeDealProperty($deal->id(), DealProperty::Package, null, 'premium')));
        $this->em->clear();
        self::assertSame('standard', $this->dispatch(new ChangeDealProperty($deal->id(), DealProperty::Package, 'standard', null)));
        self::assertSame('standard', $this->connection->fetchOne('SELECT package FROM crm_deals WHERE id = ?', [$deal->id()]));
    }

    public function test_the_venue_changes_only_to_one_of_the_companys(): void
    {
        $venue = self::venue();
        $company = CompanyFactory::new()->withVenue($venue)->create();
        $deal = DealFactory::createOne(['company' => $company]);

        $this->failure(new ChangeDealProperty($deal->id(), DealProperty::Venue, self::venue()->id(), null), VenueNotLinked::class);
        $this->em->clear();

        self::assertSame($venue->id(), $this->dispatch(new ChangeDealProperty($deal->id(), DealProperty::Venue, $venue->id(), null)));
    }

    public function test_a_move_writes_the_activity_and_the_audit_row_together(): void
    {
        $company = CompanyFactory::createOne();
        ContactFactory::createOne(['company' => $company]);
        $deal = DealFactory::createOne(['company' => $company, 'name' => 'Premium 2027']);
        $actor = AdminUserFactory::createOne();

        $this->dispatch(new MoveDealStage($deal->id(), 'offer', 'new', $actor->id()));

        self::assertSame('offer', $this->connection->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]));
        self::assertEquals([['command' => MoveDealStage::class, 'changes' => ['from' => 'new', 'to' => 'offer']]], $this->auditRows('deal', $deal->id()));

        $activity = $this->connection->fetchAssociative('SELECT id, type_code, actor_id, title, body, payload FROM crm_activities');
        self::assertIsArray($activity);
        self::assertSame(ActivityType::DEAL_STAGE_CHANGED, $activity['type_code']);
        self::assertSame($actor->id(), $activity['actor_id']);
        self::assertSame('Premium 2027', $activity['title']);
        self::assertNull($activity['body']);
        self::assertEquals(['deal_name' => 'Premium 2027', 'from' => 'new', 'to' => 'offer'], json_decode((string) $activity['payload'], true, flags: \JSON_THROW_ON_ERROR));
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_activity_deals WHERE activity_id = ? AND deal_id = ?', $activity['id'], $deal->id()));
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_activity_companies WHERE activity_id = ? AND company_id = ?', $activity['id'], $company->id()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function moves(): iterable
    {
        foreach (['new', 'contacted', 'offer', 'won', 'lost'] as $from) {
            foreach (['new', 'contacted', 'offer', 'lost'] as $to) {
                if ($from !== $to) {
                    yield \sprintf('%s to %s', $from, $to) => [$from, $to];
                }
            }
        }
    }

    /** R-115: every phase can be set by hand, from every other; won has its own command (WinDealTest). */
    #[DataProvider('moves')]
    public function test_a_deal_moves_from_every_phase_to_every_other_but_won(string $from, string $to): void
    {
        $deal = DealFactory::new()->inStage($from, new \DateTimeImmutable('2026-05-01 08:00:00 UTC'))->create();
        self::mockTime('2026-12-01 09:30:00 UTC');

        $this->dispatch(new MoveDealStage($deal->id(), $to, $from, AdminUserFactory::createOne()->id(), 'lost' === $to ? LostReason::Budget : null));

        $at = '2026-12-01 09:30';
        self::assertSame(
            [
                'stage_code' => $to,
                'closed_at' => 'lost' === $to ? $at : null,
                'lost_reason' => 'lost' === $to ? 'budget' : null,
                'stage_entered_at' => $at,
            ],
            $this->connection->fetchAssociative("SELECT stage_code, to_char(closed_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') AS closed_at, lost_reason, to_char(stage_entered_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') AS stage_entered_at FROM crm_deals WHERE id = ?", [$deal->id()]),
        );
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_activities a JOIN crm_activity_deals l ON l.activity_id = a.id WHERE l.deal_id = ? AND a.type_code = ?', $deal->id(), ActivityType::DEAL_STAGE_CHANGED));
    }

    /** The timeline does not show the reason; a move that loses nothing has no such key. */
    public function test_a_lost_deal_keeps_its_reason_in_the_entry(): void
    {
        $deal = DealFactory::createOne(['name' => 'Premium 2027']);

        $this->dispatch(new MoveDealStage($deal->id(), 'lost', 'new', AdminUserFactory::createOne()->id(), LostReason::Budget));

        self::assertEquals(
            ['deal_name' => 'Premium 2027', 'from' => 'new', 'to' => 'lost', 'lost_reason' => 'budget'],
            json_decode((string) $this->connection->fetchOne('SELECT payload FROM crm_activities'), true, flags: \JSON_THROW_ON_ERROR),
        );
    }

    public function test_a_second_identical_move_adds_nothing(): void
    {
        $deal = DealFactory::createOne();
        $actor = AdminUserFactory::createOne();

        $this->dispatch(new MoveDealStage($deal->id(), 'offer', 'new', $actor->id()));
        // The second person loaded the card at `new` too and chose the same target: no conflict.
        $this->dispatch(new MoveDealStage($deal->id(), 'offer', 'new', $actor->id()));

        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_activities'));
    }

    public function test_a_move_from_a_stage_that_is_gone_is_stale(): void
    {
        $deal = DealFactory::new()->inStage('contacted')->create();

        self::assertSame('stage', $this->failure(new MoveDealStage($deal->id(), 'offer', 'new', AdminUserFactory::createOne()->id()), StaleProperty::class)->field);
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_activities'));
    }

    public function test_an_unknown_stage_is_refused(): void
    {
        $deal = DealFactory::createOne();

        $this->failure(new MoveDealStage($deal->id(), 'pausiert', 'new', AdminUserFactory::createOne()->id()), UnknownDealStage::class);
    }

    public function test_a_lost_deal_needs_a_reason_and_keeps_it(): void
    {
        $deal = DealFactory::createOne();
        $actor = AdminUserFactory::createOne()->id();

        $this->failure(new MoveDealStage($deal->id(), 'lost', 'new', $actor), LostReasonRequired::class);
        $this->dispatch(new MoveDealStage($deal->id(), 'lost', 'new', $actor, LostReason::Budget));

        $row = $this->connection->fetchAssociative('SELECT stage_code, lost_reason, closed_at FROM crm_deals WHERE id = ?', [$deal->id()]);
        self::assertIsArray($row);
        self::assertSame(['lost', 'budget'], [$row['stage_code'], $row['lost_reason']]);
        self::assertNotNull($row['closed_at']);
    }

    public function test_reopening_clears_the_close_and_the_reason(): void
    {
        $deal = DealFactory::new()->inStage('lost', reason: LostReason::Competitor)->create();

        $this->dispatch(new MoveDealStage($deal->id(), 'offer', 'lost', AdminUserFactory::createOne()->id()));

        self::assertSame(
            ['stage_code' => 'offer', 'lost_reason' => null, 'closed_at' => null],
            $this->connection->fetchAssociative('SELECT stage_code, lost_reason, closed_at FROM crm_deals WHERE id = ?', [$deal->id()]),
        );
    }

    public function test_a_move_to_won_is_refused(): void
    {
        $deal = DealFactory::new()->inStage('offer')->create();

        self::assertSame($deal->id(), $this->failure(new MoveDealStage($deal->id(), 'won', 'offer', AdminUserFactory::createOne()->id()), DealNeedsWinning::class)->dealId);

        self::assertSame('offer', $this->connection->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]));
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_activities'));
    }

    public function test_deleting_a_deal_keeps_a_stage_change_on_the_company_and_says_so_in_the_audit(): void
    {
        $company = CompanyFactory::createOne();
        $deal = DealFactory::createOne(['company' => $company]);
        $this->dispatch(new MoveDealStage($deal->id(), 'offer', 'new', AdminUserFactory::createOne()->id()));
        $this->em->clear();

        $this->dispatch(new DeleteDeal($deal->id()));

        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_activities a JOIN crm_activity_companies l ON l.activity_id = a.id WHERE l.company_id = ?', $company->id()));
        self::assertSame(['command' => DeleteDeal::class, 'changes' => ['action' => 'deleted']], $this->auditRows('deal', $deal->id())[1]);
    }

    public function test_an_unknown_deal_is_refused_by_every_command(): void
    {
        $id = EntityId::generate();
        $actor = AdminUserFactory::createOne()->id();

        foreach ([
            new ChangeDealProperty($id, DealProperty::Name, 'Basic', null),
            new MoveDealStage($id, 'offer', 'new', $actor),
            new WinDeal($id, Package::Premium, 120000, 'new', $actor),
            new ActivateDealPackage($id, new \DateTimeImmutable('2027-01-01'), 12, Package::Free),
            new ChangeContractTerm($id, new \DateTimeImmutable('2027-01-01'), null, null, null),
            new DeleteDeal($id),
            new DeleteDeal('keine-uuid'),
        ] as $command) {
            $this->failure($command, DealNotFound::class);
        }
    }

    public function test_every_deal_write_locks_the_company_before_the_deal(): void
    {
        $company = CompanyFactory::createOne();
        // An admin, because winning writes an admin's task.
        $actor = AdminUserFactory::createOne(['role' => AdminRole::Admin])->id();

        $commands = [
            static fn (Deal $deal): object => new ChangeDealProperty($deal->id(), DealProperty::Name, 'Neu', $deal->name()),
            static fn (Deal $deal): object => new MoveDealStage($deal->id(), 'offer', 'new', $actor),
            static fn (Deal $deal): object => new WinDeal($deal->id(), Package::Premium, 120000, 'new', $actor),
            static fn (Deal $deal): object => new ChangeContractTerm($deal->id(), new \DateTimeImmutable('2027-01-01'), null, null, null),
            static fn (Deal $deal): object => new DeleteDeal($deal->id()),
        ];
        foreach ($commands as $command) {
            $deal = DealFactory::createOne(['company' => $company]);
            $this->em->clear();
            self::assertSame(['crm_companies', 'crm_deals'], $this->lockOrder($command($deal)), $command($deal)::class);
            $this->em->clear();
        }
    }

    public function test_a_company_with_a_deal_is_not_deleted(): void
    {
        $company = CompanyFactory::createOne();
        DealFactory::createOne(['company' => $company]);
        $this->em->clear();

        $this->failure(new DeleteCompany($company->id()), CompanyHasDeals::class);

        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_companies WHERE id = ?', $company->id()));
    }

    public function test_a_task_on_a_deal_goes_with_the_deal_only(): void
    {
        $company = CompanyFactory::createOne();
        $deal = DealFactory::createOne(['company' => $company]);
        $onCompany = TaskFactory::createOne(['company' => $company]);
        $onDeal = TaskFactory::createOne(['deal' => $deal]);
        $this->em->clear();

        $this->dispatch(new DeleteDeal($deal->id()));

        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_tasks WHERE id = ?', $onCompany->id()));
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks WHERE id = ?', $onDeal->id()));
    }

    /** A deal of a new Location with package and price open. */
    private function start(string $starterId): string
    {
        $id = EntityId::generate();
        $this->dispatch(new CreateDeal($id, CompanyFactory::new()->withVenue(self::venue())->create()->id(), null, null, $starterId));

        return $id;
    }

    private static function venue(): Venue
    {
        return VenueFactory::new()->withoutLocation(null)->create();
    }

    private function rows(string $sql, mixed ...$parameters): int
    {
        return (int) $this->connection->fetchOne($sql, array_values($parameters));
    }
}
