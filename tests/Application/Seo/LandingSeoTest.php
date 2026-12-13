<?php

declare(strict_types=1);

namespace App\Tests\Application\Seo;

use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Entity\Canton as CantonRow;
use App\Geo\ValueObject\Canton;
use App\Venues\Command\AssignVenueRegions;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * The meta of a landing page (#66, R-23, R-24, S21, D10): `noindex, follow` unless the page is indexable, holds at
 * least `%landing.min_venues%` (3) venues and the URL has no query string; the canonical is the page's own absolute
 * path, none with a query string; title, description and introduction fall back to texts built from name and count.
 */
final class LandingSeoTest extends WebTestCase
{
    use Factories;

    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_the_threshold_is_three_in_every_environment(): void
    {
        self::assertSame(3, self::getContainer()->getParameter('landing.min_venues'));
    }

    public function test_two_venues_are_noindex_and_three_are_indexable(): void
    {
        $this->zurich(2);
        $crawler = $this->get('/zuerich');
        self::assertSame('noindex, follow', $this->robots($crawler));
        self::assertSame('http://localhost/zuerich', $crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertCount(0, $crawler->filter('link[rel="alternate"][hreflang]'));
        self::assertStringNotContainsString('"ItemList"', (string) $this->client->getResponse()->getContent());

        $this->zurich(1);
        $crawler = $this->get('/zuerich');
        self::assertNull($this->robots($crawler));
        self::assertSame('http://localhost/zuerich', $crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertCount(2, $crawler->filter('link[rel="alternate"][hreflang]'));
        self::assertStringContainsString('"ItemList"', (string) $this->client->getResponse()->getContent());
    }

    public function test_a_page_staff_marked_not_indexable_stays_noindex_with_five_venues(): void
    {
        $this->zurich(5);
        $this->connection->executeStatement("UPDATE landing_pages SET indexable = FALSE WHERE slug = 'zuerich'");

        self::assertSame('noindex, follow', $this->robots($this->get('/zuerich')));
    }

    public function test_a_query_string_makes_the_page_noindex_without_canonical(): void
    {
        $this->zurich(3);

        $crawler = $this->get('/zuerich?x=1');

        self::assertSame('noindex, follow', $this->robots($crawler));
        self::assertCount(0, $crawler->filter('link[rel="canonical"], meta[property="og:url"]'));
        self::assertCount(3, $crawler->filter('article.card'));
    }

    public function test_the_fallbacks_are_built_from_name_and_count(): void
    {
        $this->zurich(2, 40, 120);
        $this->zurich(1, null, 450);

        $crawler = $this->get('/zuerich');

        self::assertSame('Hochzeitslocations Zürich: 3 Locations | Hochzeitslocation', $crawler->filter('title')->text());
        self::assertSame(
            'Hochzeitslocations Zürich: 3 Locations mit Fotos, Platz für Gäste und Lage im Vergleich.',
            $crawler->filter('meta[name="description"]')->attr('content'),
        );
        self::assertSame('Hochzeitslocations Zürich', $crawler->filter('h1')->text());
        self::assertSame('3 Hochzeitslocations Zürich – von 40 bis 450 Gäste.', $crawler->filter('.listing-hero__intro > p')->text());
    }

    public function test_a_kind_page_puts_its_name_first_in_the_h1(): void
    {
        self::assertSame('Schloss & Burg: Hochzeitslocations', $this->get('/schloss')->filter('h1')->text());
    }

    public function test_staff_texts_replace_the_fallbacks(): void
    {
        $this->zurich(3);
        $this->connection->executeStatement(
            "UPDATE landing_pages SET title = 'Heiraten in Zürich', meta_description = 'Die schönsten Orte für deine Hochzeit in Zürich.', h1 = 'Hochzeit in Zürich', intro = 'Ein **Text**.' WHERE slug = 'zuerich'",
        );

        $crawler = $this->get('/zuerich');

        self::assertSame('Heiraten in Zürich', $crawler->filter('title')->text());
        self::assertSame('Die schönsten Orte für deine Hochzeit in Zürich.', $crawler->filter('meta[name="description"]')->attr('content'));
        self::assertSame('Hochzeit in Zürich', $crawler->filter('h1')->text());
        self::assertSame('Text', $crawler->filter('.listing-hero__intro strong')->text());
    }

    private function zurich(int $count, ?int $capacityMin = 40, int $capacityMax = 200): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        for ($i = 0; $i < $count; ++$i) {
            $venue = VenueFactory::new()->withoutLocation(repository(CantonRow::class)->find(Canton::ZH->value))
                ->create(['capacityMin' => $capacityMin, 'capacityMax' => $capacityMax]);
            VenueTranslationFactory::createOne(['venue' => $venue]);
            $bus->dispatch(new AssignVenueRegions($venue->number()));
        }
    }

    private function get(string $uri): Crawler
    {
        $crawler = $this->client->request('GET', $uri);
        self::assertResponseIsSuccessful($uri);

        return $crawler;
    }

    private function robots(Crawler $crawler): ?string
    {
        $robots = $crawler->filter('meta[name="robots"]');

        return 0 === $robots->count() ? null : $robots->attr('content');
    }
}
