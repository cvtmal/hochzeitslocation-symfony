<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\ReadModel\DealActivation;
use App\Crm\ReadModel\DealActivationQuery;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * Which won deals wait for their activation (S39), read live. Every case asks both the deal and the list, which have to
 * agree.
 */
final class DealActivationQueryTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_a_waiting_deal_says_what_was_sold_and_what_the_eintrag_has(): void
    {
        $venue = VenueFactory::new()->withoutLocation(null)->create(['name' => 'Schloss Seeblick']);
        $deal = DealFactory::new()->inStage('won', new \DateTimeImmutable('2026-12-01 10:00:00 UTC'))->create([
            'name' => 'Premium 2027',
            'company' => CompanyFactory::new()->withVenue($venue)->create(['name' => 'Seeblick Events']),
            'venue' => $venue,
            'package' => Package::Premium,
        ])->id();

        self::assertTrue($this->waits($deal));
        $activation = $this->ofDeal($deal);
        self::assertSame([$deal, 'Premium 2027', 'Seeblick Events'], [$activation->dealId, $activation->dealName, $activation->companyName]);
        self::assertTrue($activation->won);
        self::assertSame(Package::Premium, $activation->sold);
        self::assertSame(['Schloss Seeblick', Package::Free, false], [$activation->venueName, $activation->current, $activation->granted]);
        self::assertSame([null, null, false], [$activation->startOn, $activation->endOn, $activation->hasTerm()]);
        self::assertSame((new \DateTimeImmutable('2026-12-01 10:00:00 UTC'))->getTimestamp(), $activation->closedAt?->getTimestamp());
        self::assertEquals([$activation], $this->activations()->waiting());
    }

    /**
     * @return iterable<string, array{Package, Package}>
     */
    public static function otherPackages(): iterable
    {
        yield 'premium on gratis' => [Package::Premium, Package::Free];
        yield 'standard on gratis' => [Package::Standard, Package::Free];
        yield 'premium on standard' => [Package::Premium, Package::Standard];
        yield 'standard on premium' => [Package::Standard, Package::Premium];
    }

    #[DataProvider('otherPackages')]
    public function test_an_eintrag_with_another_package_waits(Package $sold, Package $current): void
    {
        $deal = $this->deal($sold, $current);

        self::assertTrue($this->waits($deal));
        self::assertSame([$sold, $current], [$this->ofDeal($deal)->sold, $this->ofDeal($deal)->current]);
    }

    public function test_the_same_package_waits_only_while_it_is_a_granted_one(): void
    {
        foreach ([Package::Standard, Package::Premium] as $package) {
            $bought = $this->deal($package, $package);
            $granted = $this->deal($package, $package, granted: true);

            self::assertFalse($this->waits($bought), $package->value);
            self::assertFalse($this->ofDeal($bought)->granted);
            self::assertTrue($this->waits($granted), $package->value);
            self::assertTrue($this->ofDeal($granted)->granted);
        }
    }

    public function test_another_granted_package_waits_too(): void
    {
        self::assertTrue($this->waits($this->deal(Package::Standard, Package::Premium, granted: true)));
    }

    public function test_a_start_alone_still_waits(): void
    {
        $deal = $this->deal(Package::Premium, Package::Free, startOn: '2027-01-01');

        self::assertTrue($this->waits($deal));
        self::assertSame(['2027-01-01', null, true], [$this->ofDeal($deal)->startOn, $this->ofDeal($deal)->endOn, $this->ofDeal($deal)->hasTerm()]);
    }

    /**
     * R-127: such a term was typed before the activation existed, or the package was changed on the CMS card since.
     */
    public function test_a_term_never_waits_whatever_the_eintrag_has(): void
    {
        $both = $this->deal(Package::Premium, Package::Free, startOn: '2026-03-01', endOn: '2027-02-28');
        $end = $this->deal(Package::Premium, Package::Premium, granted: true, endOn: '2027-02-28');

        self::assertFalse($this->waits($both));
        self::assertSame(['2026-03-01', '2027-02-28', true], [$this->ofDeal($both)->startOn, $this->ofDeal($both)->endOn, $this->ofDeal($both)->hasTerm()]);
        self::assertFalse($this->waits($end));
        self::assertTrue($this->ofDeal($end)->hasTerm());
    }

    public function test_a_deal_that_is_not_won_does_not_wait(): void
    {
        foreach (['new', 'offer', 'lost'] as $stage) {
            $deal = $this->deal(Package::Premium, Package::Free, stage: $stage);

            self::assertFalse($this->waits($deal), $stage);
            self::assertFalse($this->ofDeal($deal)->won, $stage);
        }
    }

    public function test_a_deal_without_a_package_does_not_wait(): void
    {
        $deal = $this->deal(null, Package::Free);

        self::assertFalse($this->waits($deal));
        self::assertNull($this->ofDeal($deal)->sold);

        // Also on a granted Eintrag, where the rule's last part alone is true.
        self::assertFalse($this->waits($this->deal(null, Package::Premium, granted: true)));
    }

    public function test_a_deal_without_an_eintrag_does_not_wait(): void
    {
        $deal = DealFactory::new()->inStage('won')->create(['package' => Package::Premium])->id();

        self::assertFalse($this->waits($deal));
        $this->assertNoEintrag($deal);
    }

    public function test_an_eintrag_released_from_the_location_does_not_wait(): void
    {
        $deal = $this->deal(Package::Premium, Package::Free);
        $this->connection->executeStatement('UPDATE crm_companies SET venue_id = NULL');

        self::assertFalse($this->waits($deal));
        $this->assertNoEintrag($deal);
    }

    public function test_an_eintrag_of_another_location_does_not_wait(): void
    {
        $deal = $this->deal(Package::Premium, Package::Premium, granted: true);
        // Released from the deal's Location, then assigned to another one (the unique key forbids one step).
        $venueId = $this->connection->fetchOne('SELECT venue_id FROM crm_deals WHERE id = ?', [$deal]);
        $this->connection->executeStatement('UPDATE crm_companies SET venue_id = NULL WHERE venue_id = ?', [$venueId]);
        $this->connection->executeStatement('UPDATE crm_companies SET venue_id = ? WHERE id = ?', [$venueId, CompanyFactory::createOne()->id()]);

        self::assertFalse($this->waits($deal));
        $this->assertNoEintrag($deal);
    }

    public function test_the_list_has_the_oldest_win_first(): void
    {
        $second = $this->deal(Package::Premium, Package::Free, wonAt: '2026-12-02 10:00:00 UTC');
        $third = $this->deal(Package::Standard, Package::Free, wonAt: '2026-12-02 10:00:01 UTC');
        $first = $this->deal(Package::Premium, Package::Premium, granted: true, wonAt: '2026-11-30 10:00:00 UTC');
        $this->deal(Package::Premium, Package::Premium, wonAt: '2026-10-01 10:00:00 UTC');

        self::assertSame([$first, $second, $third], $this->waitingIds());
    }

    public function test_an_unknown_or_malformed_id_is_null(): void
    {
        self::assertNull($this->activations()->ofDeal('019a0000-0000-7000-8000-000000000000'));
        self::assertNull($this->activations()->ofDeal('nope'));
    }

    private function deal(?Package $sold, Package $current, bool $granted = false, string $stage = 'won', ?string $startOn = null, ?string $endOn = null, ?string $wonAt = null): string
    {
        $venues = VenueFactory::new()->withoutLocation(null);
        $venue = ($granted ? $venues->grantedPackage($current) : $venues->package($current))->create();

        return DealFactory::new()->inStage($stage, null === $wonAt ? null : new \DateTimeImmutable($wonAt))->create([
            'company' => CompanyFactory::new()->withVenue($venue)->create(),
            'venue' => $venue,
            'package' => $sold,
            'contractStartOn' => null === $startOn ? null : new \DateTimeImmutable($startOn),
            'contractEndOn' => null === $endOn ? null : new \DateTimeImmutable($endOn),
        ])->id();
    }

    /**
     * What the deal says, after checking that the list says the same.
     */
    private function waits(string $dealId): bool
    {
        $waiting = $this->ofDeal($dealId)->waiting;
        self::assertSame($waiting, \in_array($dealId, $this->waitingIds(), true), 'ofDeal() and waiting() disagree.');

        return $waiting;
    }

    private function assertNoEintrag(string $dealId): void
    {
        $activation = $this->ofDeal($dealId);
        self::assertSame([null, null, false], [$activation->venueName, $activation->current, $activation->granted]);
    }

    private function ofDeal(string $dealId): DealActivation
    {
        $activation = $this->activations()->ofDeal($dealId);
        self::assertNotNull($activation);

        return $activation;
    }

    /**
     * @return list<string>
     */
    private function waitingIds(): array
    {
        return array_map(static fn (DealActivation $activation): string => $activation->dealId, $this->activations()->waiting());
    }

    private function activations(): DealActivationQuery
    {
        $activations = self::getContainer()->get(DealActivationQuery::class);
        self::assertInstanceOf(DealActivationQuery::class, $activations);

        return $activations;
    }
}
