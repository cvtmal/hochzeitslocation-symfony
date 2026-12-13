<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Factory\VenueFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Portal\PortalSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The card "Badge für deine Website" on a manager's location page (#84, R-50): the same three embed codes as
 * /backlink, linking the venue's page while it is published and has a slug, else the home page, on the configured
 * host (`DEFAULT_URI`), and a link to the partner form.
 */
final class LocationBadgeTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use PortalSession;

    public function test_a_published_venue_gets_three_codes_linking_its_page(): void
    {
        $venue = $this->managed(DetailVenues::minimal());

        $codes = $this->codes($this->client->request('GET', $this->url($venue)));

        self::assertResponseIsSuccessful();
        self::assertSame(['location-badge-hell', 'location-badge-dunkel', 'location-badge-text'], array_keys($codes));
        $href = 'href="'.$this->baseUrl().'/location/'.DetailVenues::MINIMAL_SLUG.'"';
        foreach ($codes as $id => $code) {
            self::assertStringContainsString($href, $code, $id);
        }
        self::assertStringContainsString('src="'.$this->baseUrl().'/badge/hochzeitslocation-hell.svg"', $codes['location-badge-hell']);
    }

    public function test_an_unpublished_venue_links_the_home_page(): void
    {
        $venue = DetailVenues::minimal();
        $venue->unpublish();
        $this->portalEntityManager()->flush();
        $this->managed($venue);

        $codes = $this->codes($this->client->request('GET', $this->url($venue)));

        self::assertResponseIsSuccessful();
        self::assertCount(3, $codes);
        foreach ($codes as $id => $code) {
            self::assertStringContainsString('href="'.$this->baseUrl().'/"', $code, $id);
            self::assertStringNotContainsString('/location/', $code, $id);
        }
    }

    public function test_a_venue_without_slug_links_the_home_page(): void
    {
        $venue = $this->managed(VenueFactory::new()->withoutLocation()->create());

        $codes = $this->codes($this->client->request('GET', $this->url($venue)));

        self::assertResponseIsSuccessful();
        self::assertCount(3, $codes);
        foreach ($codes as $id => $code) {
            self::assertStringContainsString('href="'.$this->baseUrl().'/"', $code, $id);
        }
    }

    public function test_the_card_links_the_partner_form(): void
    {
        $crawler = $this->client->request('GET', $this->url($this->managed(DetailVenues::minimal())));

        self::assertSame('Badge für deine Website', $crawler->filter('#location-badge-title')->text());
        self::assertSame('/backlink#eintragen', $crawler->filter('#badge a[href^="/backlink"]')->attr('href'));
    }

    private function managed(Venue $venue): Venue
    {
        PortalVenueAccessFactory::new()->active()->create(['user' => $this->logInAsManager(), 'venue' => $venue]);

        return $venue;
    }

    /**
     * @return array<string, string> textarea id → code
     */
    private function codes(Crawler $crawler): array
    {
        $codes = [];
        $crawler->filter('#badge textarea[readonly]')->each(static function (Crawler $field) use (&$codes): void {
            $codes[(string) $field->attr('id')] = $field->text();
        });

        return $codes;
    }

    private function baseUrl(): string
    {
        $uri = $_SERVER['DEFAULT_URI'] ?? $_ENV['DEFAULT_URI'] ?? null;
        self::assertIsString($uri);

        return rtrim($uri, '/');
    }

    private function url(Venue $venue): string
    {
        return '/konto/locations/'.$venue->number();
    }
}
