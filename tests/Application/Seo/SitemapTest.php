<?php

declare(strict_types=1);

namespace App\Tests\Application\Seo;

use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveExpertReport;
use App\Cms\Command\SaveGuide;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\ValueObject\Canton;
use App\Portal\Command\ApprovePartnerSubmission;
use App\Shared\Uid\EntityId;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Search\LandingFixtures;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\AssignVenueRegions;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * SEO-3. The schemas are local copies, so the test needs no network. Paging past 1,000 venues is
 * proven at query level (VenueSitemapQueryTest). Landing pages (#66): indexable, at least
 * `%landing.min_venues%` venues, `lastmod` the later of the page's and its venues' newest change (P8).
 */
final class SitemapTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use LandingFixtures;

    private const string SITEMAP_NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';
    private const string IMAGE_NS = 'http://www.google.com/schemas/sitemap-image/1.1';
    private const string SCHEMAS = __DIR__.'/../../Fixtures/Seo/';

    private KernelBrowser $client;
    private Connection $connection;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_the_index_lists_the_pages_and_every_venue_file(): void
    {
        DetailVenues::minimal();

        $xml = $this->fetch('/sitemap.xml');

        self::assertSame(['http://localhost/sitemap-pages.xml', 'http://localhost/sitemap-venues-1.xml'], $this->values($xml, 'loc', self::SITEMAP_NS));
        self::assertCount(2, $xml->getElementsByTagNameNS(self::SITEMAP_NS, 'lastmod'));
        $this->assertValid($xml, 'siteindex.xsd');
    }

    public function test_without_venues_the_index_still_lists_the_pages(): void
    {
        $xml = $this->fetch('/sitemap.xml');

        self::assertSame(['http://localhost/sitemap-pages.xml'], $this->values($xml, 'loc', self::SITEMAP_NS));
        $this->assertValid($xml, 'siteindex.xsd');
    }

    public function test_every_published_venue_is_listed_and_no_unpublished_one(): void
    {
        DetailVenues::full($this->em);
        DetailVenues::minimal();
        VenueTranslationFactory::createOne([
            'venue' => VenueFactory::createOne(['status' => VenueStatus::Unpublished, 'town' => DetailVenues::town('Bern')]),
            'slug' => 'nicht-oeffentlich',
        ]);

        $xml = $this->fetch('/sitemap-venues-1.xml');

        $locs = $this->values($xml, 'loc', self::SITEMAP_NS);
        self::assertCount(2, $locs);
        self::assertContains('http://localhost/location/'.DetailVenues::FULL_SLUG, $locs);
        self::assertContains('http://localhost/location/'.DetailVenues::MINIMAL_SLUG, $locs);
        $images = $this->values($xml, 'loc', self::IMAGE_NS);
        self::assertCount(5, $images);
        self::assertStringStartsWith('http://localhost/media/', $images[0]);
        $this->assertValid($xml, 'sitemap-with-images.xsd');
    }

    public function test_the_pages_file_lists_the_listing_with_its_newest_change(): void
    {
        DetailVenues::minimal();

        $xml = $this->fetch('/sitemap-pages.xml');

        self::assertSame(['http://localhost/', 'http://localhost/locations', 'http://localhost/fuer-locations', 'http://localhost/backlink', 'http://localhost/ueber-uns', 'http://localhost/in-meiner-naehe', 'http://localhost/impressum', 'http://localhost/datenschutz', 'http://localhost/agb'], $this->values($xml, 'loc', self::SITEMAP_NS));
        self::assertCount(3, $xml->getElementsByTagNameNS(self::SITEMAP_NS, 'lastmod'));
        $this->assertValid($xml, 'sitemap-with-images.xsd');
    }

    public function test_zentralschweiz_is_listed_from_three_venues(): void
    {
        $this->inRegions(Canton::ZG, 3);
        $this->em->flush();

        self::assertContains('http://localhost/zentralschweiz', $this->values($this->fetch('/sitemap-pages.xml'), 'loc', self::SITEMAP_NS));
    }

    public function test_the_pages_file_lists_every_indexable_landing_page_with_three_venues_once_with_its_newest_change(): void
    {
        $zurich = $this->inRegions(Canton::ZH, 3);
        $this->inRegions(Canton::AG, 2);
        $this->inRegions(Canton::TI, 3);
        VenuePhotoFactory::createOne(['venue' => $zurich[2], 'position' => 1]);
        $this->em->flush();
        $this->connection->executeStatement("UPDATE landing_pages SET indexable = FALSE WHERE slug = 'tessin'");
        $this->connection->executeStatement("UPDATE landing_pages SET updated_at = '2025-06-01 10:00:00+00'");
        foreach (['venues', 'venue_translations', 'venue_photos'] as $table) {
            $this->connection->executeStatement(\sprintf('UPDATE %s SET updated_at = :at', $table), ['at' => '2026-01-01 10:00:00+00']);
        }
        $this->setUpdatedAt('venue_translations', 'venue_id', $zurich[1]->id(), '2026-03-01 10:00:00+00');
        $this->setUpdatedAt('venue_photos', 'venue_id', $zurich[2]->id(), '2026-02-01 10:00:00+00');

        $xml = $this->fetch('/sitemap-pages.xml');

        $lastmods = $this->lastmods($xml);
        self::assertSame('http://localhost/', array_key_first($lastmods));
        ksort($lastmods);
        // Aargau (2 venues) is under the threshold, Tessin (3) is marked not indexable: neither is listed.
        self::assertSame([
            'http://localhost/' => '2026-03-01T10:00:00+00:00',
            'http://localhost/agb' => null,
            'http://localhost/backlink' => null,
            'http://localhost/datenschutz' => null,
            'http://localhost/fuer-locations' => null,
            'http://localhost/impressum' => null,
            'http://localhost/in-meiner-naehe' => '2026-03-01T10:00:00+00:00',
            'http://localhost/locations' => '2026-03-01T10:00:00+00:00',
            'http://localhost/ueber-uns' => null,
            'http://localhost/zuerich' => '2026-03-01T10:00:00+00:00',
        ], $lastmods);
        $this->assertValid($xml, 'sitemap-with-images.xsd');

        foreach (array_keys($lastmods) as $loc) {
            self::assertStringNotContainsString('hochzeitslocations', $loc);
            $this->client->request('GET', $loc);
            self::assertResponseIsSuccessful($loc);
        }
    }

    public function test_a_landing_page_edited_after_its_venues_takes_its_own_date(): void
    {
        $this->inRegions(Canton::ZH, 3);
        $this->em->flush();
        $this->connection->executeStatement(\sprintf('UPDATE %s SET updated_at = :at', 'venues'), ['at' => '2026-01-01 10:00:00+00']);
        $this->connection->executeStatement(\sprintf('UPDATE %s SET updated_at = :at', 'venue_translations'), ['at' => '2026-01-01 10:00:00+00']);
        $this->connection->executeStatement("UPDATE landing_pages SET updated_at = '2026-05-01 10:00:00+00' WHERE slug = 'zuerich'");

        $lastmods = $this->lastmods($this->fetch('/sitemap-pages.xml'));

        self::assertSame('2026-05-01T10:00:00+00:00', $lastmods['http://localhost/zuerich'] ?? null);
        self::assertSame('2026-01-01T10:00:00+00:00', $lastmods['http://localhost/locations'] ?? null);
    }

    public function test_the_partner_page_is_listed_only_once_a_partner_is_approved_with_that_date(): void
    {
        $id = EntityId::generate();
        $this->connection->insert('partner_submissions', [
            'id' => $id,
            'name' => 'Blumen Muster',
            'website' => 'https://blumen-muster.ch',
            'email' => 'hallo@blumen-muster.ch',
            'category' => 'floristik',
            'logo' => '{"width":400,"height":200,"dominantColor":"#aabbcc","variants":{"widths":[360],"formats":["jpg"]}}',
            'logo_extension' => 'png',
            'submitted_at' => '2026-11-30 10:00:00+00',
        ]);

        $before = $this->lastmods($this->fetch('/sitemap-pages.xml'));

        self::assertArrayHasKey('http://localhost/backlink', $before);
        self::assertNull($before['http://localhost/backlink']);
        self::assertArrayNotHasKey('http://localhost/partner', $before);

        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new ApprovePartnerSubmission($id));
        $this->connection->executeStatement("UPDATE partner_submissions SET decided_at = '2026-12-01 10:00:00+00'");

        $xml = $this->fetch('/sitemap-pages.xml');
        $after = $this->lastmods($xml);

        self::assertSame('2026-12-01T10:00:00+00:00', $after['http://localhost/partner'] ?? null);
        self::assertSame(['http://localhost/fuer-locations', 'http://localhost/backlink', 'http://localhost/partner', 'http://localhost/ueber-uns', 'http://localhost/in-meiner-naehe'], \array_slice(array_keys($after), 2, 5));
        $this->assertValid($xml, 'sitemap-with-images.xsd');
        $this->client->request('GET', '/partner');
        self::assertResponseIsSuccessful();
    }

    public function test_published_guides_and_their_authors_are_listed_and_drafts_are_not(): void
    {
        $clock = self::getContainer()->get(ClockInterface::class);
        self::assertInstanceOf(ClockInterface::class, $clock);
        $today = $clock->now()->setTimezone(new \DateTimeZone('Europe/Zurich'));
        $toni = $this->saveAuthor('toni-test');
        $vera = $this->saveAuthor('vera-entwurf');
        $this->saveGuide('freie-trauung', $toni, $today->modify('-1 day')->format('Y-m-d'));
        $this->saveGuide('apero-planen', $toni, $today->format('Y-m-d'));
        $this->saveGuide('entwurf', $vera, null);
        $this->saveGuide('morgen', $vera, $today->modify('+1 day')->format('Y-m-d'));
        $this->connection->executeStatement("UPDATE authors SET updated_at = '2026-01-01 10:00:00+00'");
        $this->connection->executeStatement("UPDATE guides SET updated_at = '2026-02-01 10:00:00+00'");
        $this->connection->executeStatement("UPDATE guides SET updated_at = '2026-03-01 10:00:00+00' WHERE slug = 'apero-planen'");

        $xml = $this->fetch('/sitemap-pages.xml');
        $lastmods = $this->lastmods($xml);

        self::assertSame([
            'http://localhost/ratgeber' => '2026-03-01T10:00:00+00:00',
            'http://localhost/ratgeber/apero-planen' => '2026-03-01T10:00:00+00:00',
            'http://localhost/ratgeber/freie-trauung' => '2026-02-01T10:00:00+00:00',
            // The later of the author's and their newest published guide's change: the page lists the guides.
            'http://localhost/ratgeber/autor/toni-test' => '2026-03-01T10:00:00+00:00',
            'http://localhost/ueber-uns' => null,
        ], \array_slice($lastmods, 4, 5, true));
        $this->assertValid($xml, 'sitemap-with-images.xsd');
        foreach (['entwurf', 'morgen', 'autor/vera-entwurf'] as $hidden) {
            self::assertArrayNotHasKey('http://localhost/ratgeber/'.$hidden, $lastmods);
        }
        foreach (array_keys(\array_slice($lastmods, 4, 5, true)) as $loc) {
            $this->client->request('GET', $loc);
            self::assertResponseIsSuccessful($loc);
        }
    }

    public function test_published_reports_and_their_authors_are_listed_and_drafts_are_not(): void
    {
        $clock = self::getContainer()->get(ClockInterface::class);
        self::assertInstanceOf(ClockInterface::class, $clock);
        $today = $clock->now()->setTimezone(new \DateTimeZone('Europe/Zurich'));
        $venue = DetailVenues::minimal();
        $dj = $this->saveAuthor('dj-test');
        foreach (['moschti' => $today->format('Y-m-d'), 'entwurf' => null, 'morgen' => $today->modify('+1 day')->format('Y-m-d')] as $slug => $publishedOn) {
            $this->bus()->dispatch(new SaveExpertReport(null, $slug, null, null, 'Bericht '.$slug, null, 'Text.', null, null, $venue->number(), $dj, $publishedOn));
        }
        $this->connection->executeStatement("UPDATE authors SET updated_at = '2026-01-01 10:00:00+00'");
        $this->connection->executeStatement("UPDATE expert_reports SET updated_at = '2026-03-01 10:00:00+00'");

        $lastmods = $this->lastmods($this->fetch('/sitemap-pages.xml'));

        $expected = [
            'http://localhost/ratgeber/autor/dj-test',
            'http://localhost/profi-empfehlungen',
            'http://localhost/profi-empfehlungen/moschti',
        ];
        foreach ($expected as $loc) {
            self::assertSame('2026-03-01T10:00:00+00:00', $lastmods[$loc] ?? null, $loc);
            $this->client->request('GET', $loc);
            self::assertResponseIsSuccessful($loc);
        }
        self::assertArrayNotHasKey('http://localhost/ratgeber', $lastmods);
        foreach (['entwurf', 'morgen'] as $hidden) {
            self::assertArrayNotHasKey('http://localhost/profi-empfehlungen/'.$hidden, $lastmods);
        }
    }

    public function test_without_a_published_guide_the_guide_index_is_not_listed(): void
    {
        $this->saveGuide('entwurf', $this->saveAuthor('vera-entwurf'), null);

        $lastmods = $this->lastmods($this->fetch('/sitemap-pages.xml'));

        self::assertArrayNotHasKey('http://localhost/ratgeber', $lastmods);
        self::assertArrayNotHasKey('http://localhost/profi-empfehlungen', $lastmods);
        self::assertArrayNotHasKey('http://localhost/ratgeber/autor/vera-entwurf', $lastmods);
        self::assertArrayHasKey('http://localhost/ueber-uns', $lastmods);
    }

    public function test_without_venues_the_listing_has_no_lastmod(): void
    {
        $xml = $this->fetch('/sitemap-pages.xml');

        self::assertCount(0, $xml->getElementsByTagNameNS(self::SITEMAP_NS, 'lastmod'));
        $this->assertValid($xml, 'sitemap-with-images.xsd');
    }

    public function test_it_is_cacheable_xml_without_priority_or_changefreq(): void
    {
        DetailVenues::minimal();

        foreach (['/sitemap.xml', '/sitemap-pages.xml', '/sitemap-venues-1.xml'] as $path) {
            $this->client->request('GET', $path);

            $response = $this->client->getResponse();
            self::assertSame('application/xml; charset=UTF-8', $response->headers->get('Content-Type'), $path);
            self::assertStringContainsString('s-maxage=86400', (string) $response->headers->get('Cache-Control'), $path);
            self::assertStringContainsString('public', (string) $response->headers->get('Cache-Control'), $path);
            self::assertStringStartsWith('<?xml', (string) $response->getContent(), $path);
            self::assertStringNotContainsString('priority', (string) $response->getContent(), $path);
            self::assertStringNotContainsString('changefreq', (string) $response->getContent(), $path);
        }
    }

    public function test_a_file_past_the_end_is_a_404(): void
    {
        DetailVenues::minimal();

        foreach (['/sitemap-venues-2.xml', '/sitemap-venues-0.xml', '/sitemap-venues-99999999999999999999.xml'] as $path) {
            $this->client->request('GET', $path);

            self::assertResponseStatusCodeSame(404, $path);
        }
    }

    public function test_the_schema_can_fail(): void
    {
        DetailVenues::minimal();
        $xml = $this->fetch('/sitemap-venues-1.xml');
        $lastmod = $xml->getElementsByTagNameNS(self::SITEMAP_NS, 'lastmod')->item(0);
        self::assertNotNull($lastmod);
        $lastmod->textContent = 'gestern';

        self::assertFalse($this->isValid($xml, 'sitemap-with-images.xsd'));
    }

    /**
     * Published venues in the canton, without a town, their regions assigned through the bus.
     *
     * @return list<Venue>
     */
    private function inRegions(Canton $canton, int $count): array
    {
        $venues = $this->inCanton($canton, $count);
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        foreach ($venues as $venue) {
            $bus->dispatch(new AssignVenueRegions($venue->number()));
        }

        return $venues;
    }

    /**
     * @return array<string, string|null> loc => lastmod, in document order
     */
    private function lastmods(\DOMDocument $xml): array
    {
        $lastmods = [];
        foreach ($xml->getElementsByTagNameNS(self::SITEMAP_NS, 'url') as $url) {
            $loc = $url->getElementsByTagNameNS(self::SITEMAP_NS, 'loc')->item(0)?->textContent;
            self::assertIsString($loc);
            self::assertArrayNotHasKey($loc, $lastmods, $loc.' is listed twice');
            $lastmods[$loc] = $url->getElementsByTagNameNS(self::SITEMAP_NS, 'lastmod')->item(0)?->textContent;
        }

        return $lastmods;
    }

    private function saveAuthor(string $slug): string
    {
        $id = $this->bus()->dispatch(new SaveAuthor(null, $slug, ucwords(str_replace('-', ' ', $slug)), null, null, null))->last(HandledStamp::class)?->getResult();
        self::assertIsString($id);

        return $id;
    }

    private function saveGuide(string $slug, string $authorId, ?string $publishedOn): void
    {
        $this->bus()->dispatch(new SaveGuide(null, $slug, null, null, 'Ratgeber '.$slug, null, "## Abschnitt\n\nText.", [], null, [], $authorId, $publishedOn));
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }

    private function setUpdatedAt(string $table, string $column, string $id, string $at): void
    {
        $this->connection->executeStatement(\sprintf('UPDATE %s SET updated_at = :at WHERE %s = :id', $table, $column), ['at' => $at, 'id' => $id]);
    }

    private function fetch(string $path): \DOMDocument
    {
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful($path);

        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML((string) $this->client->getResponse()->getContent()), $path);

        return $xml;
    }

    /**
     * @return list<string>
     */
    private function values(\DOMDocument $xml, string $name, string $namespace): array
    {
        $values = [];
        foreach ($xml->getElementsByTagNameNS($namespace, $name) as $element) {
            $values[] = $element->textContent;
        }

        return $values;
    }

    private function assertValid(\DOMDocument $xml, string $schema): void
    {
        self::assertTrue($this->isValid($xml, $schema), implode("\n", array_map(
            static fn (\LibXMLError $error): string => $error->message,
            libxml_get_errors(),
        )));
    }

    private function isValid(\DOMDocument $xml, string $schema): bool
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            return $xml->schemaValidate(self::SCHEMAS.$schema);
        } finally {
            libxml_use_internal_errors($previous);
        }
    }
}
