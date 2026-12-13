<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\ReadModel\DealPackageOfferQuery;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * D20's offer, read live: won, a venue set, the venue still the company's, the deal sold a package and the venue has
 * another one (#65 D6).
 */
final class DealPackageOfferTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_a_won_premium_deal_offers_premium(): void
    {
        $deal = $this->deal(Package::Premium, Package::Free, 'won');

        $offer = $this->offers()->forDeal($deal);

        self::assertNotNull($offer);
        self::assertSame($deal, $offer->dealId);
        self::assertSame($this->connection->fetchOne('SELECT venue_id FROM crm_deals WHERE id = ?', [$deal]), $offer->venueId);
        self::assertSame('Schloss Seeblick', $offer->venueName);
        self::assertSame(Package::Free, $offer->current);
        self::assertSame(Package::Premium, $offer->offered);
    }

    public function test_a_won_standard_deal_offers_standard(): void
    {
        $offer = $this->offers()->forDeal($this->deal(Package::Standard, Package::Free, 'won'));

        self::assertNotNull($offer);
        self::assertSame(Package::Free, $offer->current);
        self::assertSame(Package::Standard, $offer->offered);
    }

    public function test_a_premium_deal_offers_premium_to_a_standard_venue(): void
    {
        $offer = $this->offers()->forDeal($this->deal(Package::Premium, Package::Standard, 'won'));

        self::assertNotNull($offer);
        self::assertSame(Package::Standard, $offer->current);
        self::assertSame(Package::Premium, $offer->offered);
    }

    public function test_a_standard_deal_offers_standard_to_a_premium_venue(): void
    {
        $offer = $this->offers()->forDeal($this->deal(Package::Standard, Package::Premium, 'won'));

        self::assertNotNull($offer);
        self::assertSame(Package::Premium, $offer->current);
        self::assertSame(Package::Standard, $offer->offered);
    }

    public function test_a_venue_with_the_deals_package_offers_nothing(): void
    {
        foreach ([Package::Standard, Package::Premium] as $package) {
            self::assertNull($this->offers()->forDeal($this->deal($package, $package, 'won')), $package->value);
        }
    }

    public function test_a_later_change_offers_it_again(): void
    {
        $deal = $this->deal(Package::Premium, Package::Premium, 'won');
        $this->connection->executeStatement("UPDATE venues SET package = 'standard' WHERE name = 'Schloss Seeblick'");

        self::assertSame(Package::Standard, $this->offers()->forDeal($deal)?->current);
    }

    public function test_a_deal_not_won_offers_nothing(): void
    {
        foreach (['new', 'negotiation', 'lost'] as $stage) {
            self::assertNull($this->offers()->forDeal($this->deal(Package::Premium, Package::Free, $stage)), $stage);
        }
    }

    public function test_a_deal_without_package_offers_nothing(): void
    {
        self::assertNull($this->offers()->forDeal($this->deal(null, Package::Free, 'won')));
    }

    public function test_a_deal_without_venue_offers_nothing(): void
    {
        $deal = DealFactory::new()->inStage('won')->create(['package' => Package::Premium]);

        self::assertNull($this->offers()->forDeal($deal->id()));
    }

    public function test_a_venue_no_longer_linked_offers_nothing(): void
    {
        $deal = $this->deal(Package::Premium, Package::Free, 'won');
        $this->connection->executeStatement('UPDATE crm_companies SET venue_id = NULL');

        self::assertNull($this->offers()->forDeal($deal));
    }

    public function test_a_venue_linked_to_another_company_offers_nothing(): void
    {
        $deal = $this->deal(Package::Premium, Package::Free, 'won');
        // Released from the deal's Location, then assigned to another one (the unique key forbids one step).
        $venueId = $this->connection->fetchOne('SELECT venue_id FROM crm_deals WHERE id = ?', [$deal]);
        $this->connection->executeStatement('UPDATE crm_companies SET venue_id = NULL WHERE venue_id = ?', [$venueId]);
        $this->connection->executeStatement('UPDATE crm_companies SET venue_id = ? WHERE id = ?', [$venueId, CompanyFactory::createOne()->id()]);

        self::assertNull($this->offers()->forDeal($deal));
    }

    public function test_an_unknown_or_malformed_id_offers_nothing(): void
    {
        self::assertNull($this->offers()->forDeal('019a0000-0000-7000-8000-000000000000'));
        self::assertNull($this->offers()->forDeal('nope'));
    }

    private function deal(?Package $dealPackage, Package $venuePackage, string $stage): string
    {
        $venue = VenueFactory::new()->withoutLocation(null)->package($venuePackage)->create(['name' => 'Schloss Seeblick']);
        $company = CompanyFactory::new()->withVenue($venue)->create();

        return DealFactory::new()->inStage($stage)->create(['company' => $company, 'venue' => $venue, 'package' => $dealPackage])->id();
    }

    private function offers(): DealPackageOfferQuery
    {
        $offers = self::getContainer()->get(DealPackageOfferQuery::class);
        self::assertInstanceOf(DealPackageOfferQuery::class, $offers);

        return $offers;
    }
}
