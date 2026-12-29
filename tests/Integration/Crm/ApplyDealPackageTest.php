<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\Command\ApplyDealPackage;
use App\Crm\Entity\Deal;
use App\Crm\Exception\DealPackageNotApplicable;
use App\Crm\Exception\StaleProperty;
use App\Crm\ReadModel\TimelineEntry;
use App\Crm\ReadModel\TimelineQuery;
use App\Crm\ValueObject\RecordKind;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Zenstruck\Foundry\Test\Factories;

/**
 * "Paket auf Eintrag anwenden" (D19, #65 D6): two audit rows, purges after the commit, stale when the package moved,
 * and a failure on either side of the nested dispatch leaves nothing behind (Probe 3). The venue gets the deal's
 * package and keeps its award.
 */
final class ApplyDealPackageTest extends KernelTestCase
{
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

        $invoiceDue = $this->dispatch(new ApplyDealPackage($deal->id(), Package::Free));

        self::assertTrue($invoiceDue, 'The handler passes on what ChangeVenuePackage answered.');
        self::assertSame(['package' => 'premium', 'award' => 'empfehlung'], $this->packageOf($venue));
        self::assertSame(
            [['command' => ApplyDealPackage::class, 'changes' => ['expected' => 'free']]],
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

        self::assertTrue($this->dispatch(new ApplyDealPackage($deal->id(), Package::Free)));

        self::assertSame(['package' => 'standard', 'award' => 'empfehlung'], $this->packageOf($venue));
        self::assertEquals(
            [['command' => ChangeVenuePackage::class, 'changes' => ['changed' => ['package', 'award', 'granted'], 'package' => 'standard', 'award' => 'empfehlung', 'granted' => false]]],
            $this->auditRows('venue', (string) $venue->number()),
        );
    }

    public function test_a_premium_deal_makes_a_standard_venue_premium(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal(venuePackage: Package::Standard);

        self::assertTrue($this->dispatch(new ApplyDealPackage($deal->id(), Package::Standard)));

        self::assertSame(['package' => 'premium', 'award' => null], $this->packageOf($venue));
    }

    public function test_a_standard_deal_makes_a_premium_venue_standard(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal(package: Package::Standard, venuePackage: Package::Premium);

        self::assertTrue($this->dispatch(new ApplyDealPackage($deal->id(), Package::Premium)), 'Standard is a paid package too.');

        self::assertSame(['package' => 'standard', 'award' => null], $this->packageOf($venue));
    }

    /**
     * Issue #23: a deal sells, so a granted package becomes a bought one and the invoice is due.
     */
    public function test_a_standard_deal_makes_a_granted_premium_venue_a_bought_standard_one(): void
    {
        $venue = VenueFactory::new()->withoutLocation(null)->grantedPackage(Package::Premium)->create();
        $company = CompanyFactory::new()->withVenue($venue)->create();
        $deal = DealFactory::new()->inStage('won')->create(['company' => $company, 'venue' => $venue, 'package' => Package::Standard]);
        $this->em->clear();

        self::assertTrue($this->dispatch(new ApplyDealPackage($deal->id(), Package::Premium)));

        self::assertSame(
            ['package' => 'standard', 'package_granted' => false],
            $this->connection->fetchAssociative('SELECT package, package_granted FROM venues WHERE number = ?', [$venue->number()]),
        );
    }

    public function test_the_change_shows_on_the_company_timeline(): void
    {
        ['deal' => $deal, 'venue' => $venue, 'companyId' => $companyId] = $this->wonDeal(award: Award::BeliebteLocation);

        $this->dispatch(new ApplyDealPackage($deal->id(), Package::Free));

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

        $failure = $this->failure(new ApplyDealPackage($deal->id(), Package::Standard), StaleProperty::class);

        self::assertSame('package', $failure->field);
        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame([], $this->auditRows('deal', $deal->id()));
        self::assertSame([], $purger->venues);
    }

    public function test_a_deal_that_is_not_won_applies_nothing(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal('negotiation');

        $this->failure(new ApplyDealPackage($deal->id(), Package::Free), DealPackageNotApplicable::class);

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
    }

    public function test_a_deal_without_a_package_or_a_venue_applies_nothing(): void
    {
        ['deal' => $noPackage, 'venue' => $venue] = $this->wonDeal(package: null);
        $noVenue = DealFactory::new()->inStage('won')->create(['package' => Package::Premium]);

        $this->failure(new ApplyDealPackage($noPackage->id(), Package::Free), DealPackageNotApplicable::class);
        $this->failure(new ApplyDealPackage($noVenue->id(), Package::Free), DealPackageNotApplicable::class);

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame([], $this->auditRows('venue', (string) $venue->number()));
    }

    public function test_a_venue_no_longer_linked_applies_nothing(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal();
        $this->connection->executeStatement('UPDATE crm_companies SET venue_id = NULL');

        $this->failure(new ApplyDealPackage($deal->id(), Package::Free), DealPackageNotApplicable::class);

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
    }

    public function test_a_venue_that_has_the_deals_package_already_applies_nothing(): void
    {
        foreach ([Package::Standard, Package::Premium] as $package) {
            ['deal' => $deal, 'venue' => $venue] = $this->wonDeal(package: $package, venuePackage: $package);

            $this->failure(new ApplyDealPackage($deal->id(), $package), DealPackageNotApplicable::class);

            self::assertSame([], $this->auditRows('venue', (string) $venue->number()), $package->value);
        }
    }

    public function test_a_failure_inside_the_nested_command_leaves_nothing_and_the_next_dispatch_works(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal();
        $purger = $this->purger();
        $this->refuse('BEFORE UPDATE ON venues');

        $this->assertDatabaseFailure(new ApplyDealPackage($deal->id(), Package::Free));

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame([], $this->auditRows('deal', $deal->id()));
        self::assertSame([], $this->auditRows('venue', (string) $venue->number()));
        self::assertSame([], $purger->venues);
        self::assertSame(0, $purger->listings);

        $this->allow('venues');
        $this->dispatch(new ApplyDealPackage($deal->id(), Package::Free));

        self::assertSame(['package' => 'premium', 'award' => null], $this->packageOf($venue));
        self::assertSame([$venue->number()], $purger->venues);
    }

    public function test_a_failure_after_the_nested_command_undoes_it_and_purges_nothing(): void
    {
        ['deal' => $deal, 'venue' => $venue] = $this->wonDeal();
        $purger = $this->purger();
        // The outer audit row is written after the nested command returned: the last step of the transaction.
        $this->refuse("BEFORE INSERT ON admin_audit_log FOR EACH ROW WHEN (NEW.subject_type = 'deal')", 'admin_audit_log');

        $this->assertDatabaseFailure(new ApplyDealPackage($deal->id(), Package::Free));

        self::assertSame(['package' => 'free', 'award' => null], $this->packageOf($venue));
        self::assertSame([], $this->auditRows('venue', (string) $venue->number()));
        self::assertSame([], $purger->venues);
        self::assertSame(0, $purger->listings);

        $this->allow('admin_audit_log');
        $this->dispatch(new ApplyDealPackage($deal->id(), Package::Free));

        self::assertSame(['package' => 'premium', 'award' => null], $this->packageOf($venue));
        self::assertSame(1, \count($this->auditRows('deal', $deal->id())));
    }

    /**
     * @return array{deal: Deal, venue: Venue, companyId: string}
     */
    private function wonDeal(string $stage = 'won', ?Package $package = Package::Premium, Package $venuePackage = Package::Free, ?Award $award = null): array
    {
        $venue = VenueFactory::new()->withoutLocation(null)->package($venuePackage)->award($award)->create();
        $company = CompanyFactory::new()->withVenue($venue)->create();
        $deal = DealFactory::new()->inStage($stage)->create(['company' => $company, 'venue' => $venue, 'package' => $package]);
        $this->em->clear();

        return ['deal' => $deal, 'venue' => $venue, 'companyId' => $company->id()];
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
