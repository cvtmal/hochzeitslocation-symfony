<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\Command\ActivateDealPackage;
use App\Crm\Entity\Deal;
use App\Crm\Exception\DealNotWaiting;
use App\Crm\Exception\InvalidContractLength;
use App\Crm\Exception\StaleProperty;
use App\Crm\ReadModel\TimelineEntry;
use App\Crm\ReadModel\TimelineQuery;
use App\Crm\ValueObject\RecordKind;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\TaskFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Paket aktivieren» (S39, R-126, R-127): the venue gets the deal's package as a bought one and keeps its award, the deal
 * gets its term. Two audit rows, purges after the commit, stale when the package moved, and a failure on either side of
 * the nested dispatch leaves nothing behind. No invoice task, because winning wrote it.
 */
final class ActivateDealPackageTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase;

    public function test_premium_reaches_the_venue_with_two_audit_rows_and_the_award_stays(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal(award: Award::Empfehlung);
        $purger = $this->purger();
        $purger->onListings = function () use ($deal, $venue): void {
            self::assertSame(1, \count($this->auditRows('deal', $deal->id())), 'The purge runs after the outer command, not inside it.');
            self::assertSame(1, \count($this->auditRows('venue', (string) $venue->number())));
        };

        $this->dispatch(self::activation($deal->id(), Package::Free));

        self::assertSame(['package' => 'premium', 'award' => 'empfehlung'], $this->packageOf($venue));
        self::assertEquals(
            [['command' => ActivateDealPackage::class, 'changes' => ['expected' => 'free', 'start_on' => '2027-01-01', 'months' => 13]]],
            $this->auditRows('deal', $deal->id()),
        );
        self::assertEquals(
            [['command' => ChangeVenuePackage::class, 'changes' => ['changed' => ['package', 'award', 'granted'], 'package' => 'premium', 'award' => 'empfehlung', 'granted' => false]]],
            $this->auditRows('venue', (string) $venue->number()),
        );
        self::assertSame([$venue->number()], $purger->venues);
        self::assertSame(1, $purger->listings);
    }

    public function test_a_standard_deal_makes_a_gratis_venue_standard(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal(package: Package::Standard, award: Award::Empfehlung);

        $this->dispatch(self::activation($deal->id(), Package::Free));

        self::assertSame(['package' => 'standard', 'award' => 'empfehlung'], $this->packageOf($venue));
        self::assertEquals(
            [['command' => ChangeVenuePackage::class, 'changes' => ['changed' => ['package', 'award', 'granted'], 'package' => 'standard', 'award' => 'empfehlung', 'granted' => false]]],
            $this->auditRows('venue', (string) $venue->number()),
        );
    }

    public function test_a_premium_deal_makes_a_standard_venue_premium(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal(venuePackage: Package::Standard);

        $this->dispatch(self::activation($deal->id(), Package::Standard));

        self::assertSame(['package' => 'premium', 'award' => null], $this->packageOf($venue));
    }

    public function test_a_standard_deal_makes_a_premium_venue_standard(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal(package: Package::Standard, venuePackage: Package::Premium);

        $this->dispatch(self::activation($deal->id(), Package::Premium));

        self::assertSame(['package' => 'standard', 'award' => null], $this->packageOf($venue));
    }

    /**
     * Issue #23: a deal sells, so a granted package becomes a bought one.
     */
    public function test_a_standard_deal_makes_a_granted_premium_venue_a_bought_standard_one(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->dealOnGrantedPremium(Package::Standard);

        $this->dispatch(self::activation($deal->id(), Package::Premium));

        self::assertSame(['package' => 'standard', 'package_granted' => false], $this->grantOf($venue));
    }

    /**
     * S39: the same package, given away until now, is sold: the grant ends.
     */
    public function test_a_premium_deal_makes_a_granted_premium_venue_a_bought_one(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->dealOnGrantedPremium(Package::Premium);

        $this->dispatch(self::activation($deal->id(), Package::Premium));

        self::assertSame(['package' => 'premium', 'package_granted' => false], $this->grantOf($venue));
        self::assertSame(['2027-01-01', '2028-02-01'], $this->termOf($deal));
    }

    public function test_the_deal_gets_its_term(): void
    {
        ['deal' => $deal] = $this->wonDeal();

        $this->dispatch(self::activation($deal->id(), Package::Free));

        self::assertSame(['2027-01-01', '2028-02-01'], $this->termOf($deal));
    }

    /**
     * A start that somebody typed before this cycle does not count as a term; the activation replaces it.
     */
    public function test_a_deal_with_only_a_start_is_activated(): void
    {
        ['deal' => $deal] = $this->wonDeal(startOn: '2026-06-01');

        $this->dispatch(self::activation($deal->id(), Package::Free));

        self::assertSame(['2027-01-01', '2028-02-01'], $this->termOf($deal));
    }

    public function test_it_writes_no_task(): void
    {
        ['deal' => $deal] = $this->wonDeal();

        $this->dispatch(self::activation($deal->id(), Package::Free));

        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks'), 'Winning wrote «Rechnung stellen» (R-127).');
    }

    public function test_an_open_renewal_task_follows_the_new_end(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        ['deal' => $deal] = $this->wonDeal();
        $task = TaskFactory::createOne(['deal' => $deal, 'isRenewal' => true, 'dueOn' => new \DateTimeImmutable('2026-12-01')]);
        $this->em->clear();

        $this->dispatch(self::activation($deal->id(), Package::Free));

        self::assertSame('2028-01-02', $this->connection->fetchOne('SELECT due_on FROM crm_tasks WHERE id = ?', [$task->id()]));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function stages(): iterable
    {
        yield 'a term that runs' => ['2027-01-01', 13, 'customer'];
        yield 'a backdated term that is over' => ['2025-01-01', 12, 'former_customer'];
    }

    #[DataProvider('stages')]
    public function test_the_term_decides_the_stage_of_the_company(string $startOn, int $months, string $stage): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        ['deal' => $deal, 'companyId' => $companyId] = $this->wonDeal();

        $this->dispatch(self::activation($deal->id(), Package::Free, $startOn, $months));

        self::assertSame($stage, $this->connection->fetchOne('SELECT stage FROM crm_companies WHERE id = ?', [$companyId]));
    }

    public function test_it_locks_the_company_then_the_deal_then_the_venue(): void
    {
        ['deal' => $deal] = $this->wonDeal();

        self::assertSame(['crm_companies', 'crm_deals', 'venues'], $this->lockOrder(self::activation($deal->id(), Package::Free)));
    }

    public function test_the_change_shows_on_the_company_timeline(): void
    {
        ['deal' => $deal, 'venue' => $venue, 'companyId' => $companyId] = $this->wonDeal(award: Award::BeliebteLocation);

        $this->dispatch(self::activation($deal->id(), Package::Free));

        $timeline = self::getContainer()->get(TimelineQuery::class);
        self::assertInstanceOf(TimelineQuery::class, $timeline);
        $system = array_values(array_filter(
            $timeline->page(RecordKind::Company, $companyId, null, null)->entries,
            static fn (TimelineEntry $entry): bool => TimelineEntry::EVENT_PACKAGE_CHANGED === $entry->typeCode,
        ));
        self::assertCount(1, $system);
        self::assertSame($venue->name(), $system[0]->venueName);
        self::assertSame(Package::Premium, $system[0]->package);
        self::assertSame(Award::BeliebteLocation, $system[0]->award);
    }

    public function test_another_package_than_the_expected_one_is_stale(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal();
        $purger = $this->purger();

        $failure = $this->failure(self::activation($deal->id(), Package::Standard), StaleProperty::class);

        self::assertSame('package', $failure->field);
        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame([], $this->auditRows('deal', $deal->id()));
        self::assertSame([], $purger->venues);
    }

    public function test_a_deal_that_is_not_won_is_refused(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal('offer');

        $this->failure(self::activation($deal->id(), Package::Free), DealNotWaiting::class);

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
    }

    public function test_a_deal_without_a_package_or_a_venue_is_refused(): void
    {
        ['deal' => $noPackage, 'venue' => $venue] = $this->wonDeal(package: null);
        $noVenue = DealFactory::new()->inStage('won')->create(['package' => Package::Premium]);

        $this->failure(self::activation($noPackage->id(), Package::Free), DealNotWaiting::class);
        $this->failure(self::activation($noVenue->id(), Package::Free), DealNotWaiting::class);

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame([], $this->auditRows('venue', (string) $venue->number()));
    }

    public function test_a_venue_no_longer_linked_is_refused(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal();
        $this->connection->executeStatement('UPDATE crm_companies SET venue_id = NULL');

        $this->failure(self::activation($deal->id(), Package::Free), DealNotWaiting::class);

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
    }

    public function test_a_venue_that_has_bought_the_deals_package_already_is_refused(): void
    {
        foreach ([Package::Standard, Package::Premium] as $package) {
            ['deal' => $deal, 'venue' => $venue] = $this->wonDeal(package: $package, venuePackage: $package);

            $this->failure(self::activation($deal->id(), $package), DealNotWaiting::class);

            self::assertSame([], $this->auditRows('venue', (string) $venue->number()), $package->value);
        }
    }

    public function test_a_deal_with_an_end_is_refused_and_keeps_its_term(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal(startOn: '2026-06-01', endOn: '2027-05-31');

        $this->failure(self::activation($deal->id(), Package::Free), DealNotWaiting::class);

        self::assertSame(['2026-06-01', '2027-05-31'], $this->termOf($deal));
        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
    }

    public function test_a_length_outside_the_range_is_refused(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal();

        foreach ([0, 61] as $months) {
            self::assertSame($months, $this->failure(self::activation($deal->id(), Package::Free, months: $months), InvalidContractLength::class)->months);
        }

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame([null, null], $this->termOf($deal));
    }

    public function test_a_failure_inside_the_nested_command_leaves_nothing_and_the_next_dispatch_works(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal();
        $purger = $this->purger();
        $this->refuse('BEFORE UPDATE ON venues');

        $this->assertDatabaseFailure(self::activation($deal->id(), Package::Free));

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame([null, null], $this->termOf($deal));
        self::assertSame([], $this->auditRows('deal', $deal->id()));
        self::assertSame([], $this->auditRows('venue', (string) $venue->number()));
        self::assertSame([], $purger->venues);
        self::assertSame(0, $purger->listings);

        $this->allow('venues');
        $this->dispatch(self::activation($deal->id(), Package::Free));

        self::assertSame(['package' => 'premium', 'award' => null], $this->packageOf($venue));
        self::assertSame([$venue->number()], $purger->venues);
    }

    public function test_a_failure_after_the_nested_command_undoes_it_and_purges_nothing(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal();
        $purger = $this->purger();
        // The outer audit row is written after the nested command returned: the last step of the transaction.
        $this->refuse("BEFORE INSERT ON admin_audit_log FOR EACH ROW WHEN (NEW.subject_type = 'deal')", 'admin_audit_log');

        $this->assertDatabaseFailure(self::activation($deal->id(), Package::Free));

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame([null, null], $this->termOf($deal));
        self::assertSame([], $this->auditRows('venue', (string) $venue->number()));
        self::assertSame([], $purger->venues);
        self::assertSame(0, $purger->listings);

        $this->allow('admin_audit_log');
        $this->dispatch(self::activation($deal->id(), Package::Free));

        self::assertSame(['package' => 'premium', 'award' => null], $this->packageOf($venue));
        self::assertSame(['2027-01-01', '2028-02-01'], $this->termOf($deal));
        self::assertSame(1, \count($this->auditRows('deal', $deal->id())));
    }

    private static function activation(string $dealId, Package $expected, string $startOn = '2027-01-01', int $months = 13): ActivateDealPackage
    {
        return new ActivateDealPackage($dealId, new \DateTimeImmutable($startOn), $months, $expected);
    }

    /**
     * @return array{deal: Deal, venue: Venue, companyId: string}
     */
    private function wonDeal(string $stage = 'won', ?Package $package = Package::Premium, Package $venuePackage = Package::Free, ?Award $award = null, ?string $startOn = null, ?string $endOn = null): array
    {
        $venue = VenueFactory::new()->withoutLocation(null)->package($venuePackage)->award($award)->create();
        $company = CompanyFactory::new()->withVenue($venue)->create();
        $deal = DealFactory::new()->inStage($stage)->create([
            'company' => $company,
            'venue' => $venue,
            'package' => $package,
            'contractStartOn' => null === $startOn ? null : new \DateTimeImmutable($startOn),
            'contractEndOn' => null === $endOn ? null : new \DateTimeImmutable($endOn),
        ]);
        $this->em->clear();

        return ['deal' => $deal, 'venue' => $venue, 'companyId' => $company->id()];
    }

    /**
     * @return array{deal: Deal, venue: Venue}
     */
    private function dealOnGrantedPremium(Package $package): array
    {
        $venue = VenueFactory::new()->withoutLocation(null)->grantedPackage(Package::Premium)->create();
        $company = CompanyFactory::new()->withVenue($venue)->create();
        $deal = DealFactory::new()->inStage('won')->create(['company' => $company, 'venue' => $venue, 'package' => $package]);
        $this->em->clear();

        return ['deal' => $deal, 'venue' => $venue];
    }

    /**
     * @return array<string, mixed>
     */
    private function grantOf(Venue $venue): array
    {
        $row = $this->connection->fetchAssociative('SELECT package, package_granted FROM venues WHERE number = ?', [$venue->number()]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return list<?string>
     */
    private function termOf(Deal $deal): array
    {
        $row = $this->connection->fetchNumeric('SELECT contract_start_on, contract_end_on FROM crm_deals WHERE id = ?', [$deal->id()]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * A database refusal, as a real failure is, on the test's own transaction. The function lives in `pg_temp`.
     */
    private function refuse(string $when, string $table = 'venues'): void
    {
        $this->connection->executeStatement("CREATE FUNCTION pg_temp.refuse() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RAISE EXCEPTION ''refused''; END'");
        $spec = str_contains($when, 'FOR EACH ROW') ? $when : $when.' FOR EACH ROW';
        $this->connection->executeStatement(\sprintf('CREATE TRIGGER refuse_%s %s EXECUTE FUNCTION pg_temp.refuse()', $table, $spec));
    }

    private function allow(string $table): void
    {
        $this->connection->executeStatement(\sprintf('DROP TRIGGER refuse_%1$s ON %1$s', $table));
    }

    private function assertDatabaseFailure(object $command): void
    {
        try {
            $this->dispatch($command);
        } catch (HandlerFailedException|DriverException $failure) {
            self::assertStringContainsString('refused', $failure->getMessage());

            return;
        }

        self::fail('The command should have failed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function packageOf(Venue $venue): array
    {
        $row = $this->connection->fetchAssociative('SELECT package, award FROM venues WHERE number = ?', [$venue->number()]);
        self::assertIsArray($row);

        return $row;
    }

    private function purger(): RecordingHttpCachePurger
    {
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);

        return $purger;
    }
}
