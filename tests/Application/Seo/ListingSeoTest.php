<?php

declare(strict_types=1);

namespace App\Tests\Application\Seo;

use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Entity\Town;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Search\LandingFixtures;
use App\Venues\Command\RecomputeVenueRegions;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * SEO-1, SEO-2 and SEO-4 on the listing and the landing pages (#66, research D10): `/locations`
 * with no criteria is indexable with its own canonical; any criterion, `page` included, gives
 * `noindex, follow` and no canonical (an unknown parameter is dropped like before). A landing page
 * is indexable with its own canonical at `landing.min_venues` or more; any query string gives
 * `noindex, follow` without a canonical. The 49 venues in the town Zürich fill the region page
 * `zuerich` once their regions are computed.
 */
final class ListingSeoTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use LandingFixtures;

    private const string CLEAN = 'http://localhost/locations';
    private const string TITLE = 'Hochzeitslocations in der Schweiz | Hochzeitslocation';
    private const string PAGE_2_TITLE = 'Hochzeitslocations Schweiz – Seite 2 | Hochzeitslocation';
    private const string ZURICH = 'http://localhost/zuerich';
    private const string ZURICH_TITLE = 'Hochzeitslocations Zürich: 49 Locations | Hochzeitslocation';
    private const string CASTLE = 'http://localhost/schloss';
    private const string CASTLE_TITLE = 'Hochzeitslocations Schloss & Burg | Hochzeitslocation';
    private const string HALLS = 'http://localhost/zuerich/hochzeitssaal';
    private const string HALLS_TITLE = 'Hochzeitslocations Hochzeitssaal Zürich | Hochzeitslocation';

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

    public function test_every_url_shape_has_its_canonical_robots_hreflang_and_title(): void
    {
        $this->venues(49);
        $town = $this->town('Zürich')->id();

        // [url, canonical, noindex, hreflang links, title]
        $shapes = [
            ['/locations', self::CLEAN, false, 2, self::TITLE],
            ['/locations?', self::CLEAN, false, 2, self::TITLE],
            ['/locations?canton=&place=&radius=5', self::CLEAN, false, 2, self::TITLE],
            // Decided on the parsed criteria: a dropped parameter leaves the clean page.
            ['/locations?page=1', self::CLEAN, false, 2, self::TITLE],
            ['/locations?page=abc', self::CLEAN, false, 2, self::TITLE],
            ['/locations?utm_source=x', self::CLEAN, false, 2, self::TITLE],
            ['/locations?page=2', null, true, 0, self::PAGE_2_TITLE],
            ['/locations?place='.$town.'&radius=5', null, true, 0, self::TITLE],
            ['/locations?place='.$town.'&radius=0', null, true, 0, self::TITLE],
            ['/locations?guests=100&canton=zh', null, true, 0, self::TITLE],
            ['/locations?setting[]=lake', null, true, 0, self::TITLE],
            ['/locations?kind[]=castle', null, true, 0, self::TITLE],
            ['/locations?canton=zh&page=2', null, true, 0, self::PAGE_2_TITLE],
        ];

        foreach ($shapes as [$url, $canonical, $noindex, $hreflang, $title]) {
            $this->assertShape($url, $canonical, $noindex, $hreflang, $title);
        }

        $this->client->request('GET', '/locations?page=99');
        self::assertResponseStatusCodeSame(404);
    }

    public function test_every_landing_url_shape_has_its_canonical_robots_hreflang_and_title(): void
    {
        $this->withKind($this->venues(49), VenueKind::Castle);
        $this->computeRegions();

        // [url, canonical, noindex, hreflang links, title]
        $shapes = [
            ['/zuerich', self::ZURICH, false, 2, self::ZURICH_TITLE],
            // Any query string, a dropped one included, takes the landing page out of the index.
            ['/zuerich?page=1', null, true, 0, self::ZURICH_TITLE],
            ['/zuerich?utm_source=x', null, true, 0, self::ZURICH_TITLE],
            ['/zuerich?guests=100', null, true, 0, self::ZURICH_TITLE],
            ['/zuerich?kind[]=castle', null, true, 0, self::ZURICH_TITLE],

            ['/schloss', self::CASTLE, false, 2, self::CASTLE_TITLE],
            ['/schloss?guests=100', null, true, 0, self::CASTLE_TITLE],
            ['/schloss?canton=zh', null, true, 0, self::CASTLE_TITLE],

            // No venue is a hall: under `landing.min_venues`, noindex with its own canonical.
            ['/zuerich/hochzeitssaal', self::HALLS, true, 0, self::HALLS_TITLE],
            ['/zuerich/hochzeitssaal?x=1', null, true, 0, self::HALLS_TITLE],
        ];

        foreach ($shapes as [$url, $canonical, $noindex, $hreflang, $title]) {
            $this->assertShape($url, $canonical, $noindex, $hreflang, $title);
        }
    }

    public function test_an_indexable_landing_page_lists_its_venues_and_a_filtered_one_does_not(): void
    {
        $this->withKind($this->venues(49), VenueKind::Castle);
        $this->computeRegions();

        foreach (['/zuerich', '/schloss'] as $url) {
            $items = $this->itemList($this->get($url));
            self::assertSame(range(1, 49), array_column($items, 'position'), $url);
        }

        foreach (['/zuerich?guests=100', '/locations?canton=zh', '/schloss?guests=100', '/zuerich/hochzeitssaal'] as $url) {
            self::assertSame([], $this->blocks($this->get($url), 'ItemList'), $url);
        }
    }

    public function test_landing_titles_and_descriptions_fit(): void
    {
        $this->withKind($this->venues(49), VenueKind::Castle);
        $this->computeRegions();

        foreach (['/zuerich', '/schloss', '/zuerich/hochzeitssaal'] as $url) {
            $crawler = $this->get($url);
            self::assertLessThanOrEqual(60, mb_strlen($crawler->filter('title')->text()), $url);
            $description = (string) $crawler->filter('meta[name="description"]')->attr('content');
            self::assertNotSame('', $description, $url);
            self::assertLessThanOrEqual(155, mb_strlen($description), $url);
            self::assertCount(1, $crawler->filter('h1'), $url);
        }
    }

    public function test_page_one_and_two_have_their_own_title_and_description(): void
    {
        $this->venues(49);

        $first = $this->get('/locations');
        $second = $this->get('/locations?page=2');

        self::assertNotSame($first->filter('title')->text(), $second->filter('title')->text());
        self::assertNotSame(
            $first->filter('meta[name="description"]')->attr('content'),
            $second->filter('meta[name="description"]')->attr('content'),
        );
        foreach ([$first, $second] as $crawler) {
            self::assertLessThanOrEqual(60, mb_strlen($crawler->filter('title')->text()));
            self::assertLessThanOrEqual(155, mb_strlen((string) $crawler->filter('meta[name="description"]')->attr('content')));
            self::assertCount(1, $crawler->filter('h1'));
        }
    }

    public function test_the_first_card_photo_is_the_share_image(): void
    {
        $venue = $this->venues(1)[0];
        VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 1]);

        $crawler = $this->get('/locations');

        self::assertSame('website', $crawler->filter('meta[property="og:type"]')->attr('content'));
        self::assertMatchesRegularExpression('#^http://localhost/media/\d+/[0-9a-f-]+-1280\.jpg$#', (string) $crawler->filter('meta[property="og:image"]')->attr('content'));
        self::assertSame('1280', $crawler->filter('meta[property="og:image:width"]')->attr('content'));
        self::assertSame('854', $crawler->filter('meta[property="og:image:height"]')->attr('content'));
        self::assertSame('summary_large_image', $crawler->filter('meta[name="twitter:card"]')->attr('content'));
        self::assertSame($crawler->filter('meta[property="og:image"]')->attr('content'), $crawler->filter('meta[name="twitter:image"]')->attr('content'));
        self::assertSame($crawler->filter('title')->text(), $crawler->filter('meta[name="twitter:title"]')->attr('content'));
        self::assertSame($crawler->filter('meta[name="description"]')->attr('content'), $crawler->filter('meta[name="twitter:description"]')->attr('content'));
        self::assertSame('de_CH', $crawler->filter('meta[property="og:locale"]')->attr('content'));
        self::assertSame('Hochzeitslocation', $crawler->filter('meta[property="og:site_name"]')->attr('content'));
    }

    public function test_without_a_photo_there_is_no_image_and_a_small_card(): void
    {
        $this->venues(1);

        $crawler = $this->get('/locations');

        self::assertCount(0, $crawler->filter('meta[property="og:image"]'));
        self::assertCount(0, $crawler->filter('meta[name="twitter:image"]'));
        self::assertSame('summary', $crawler->filter('meta[name="twitter:card"]')->attr('content'));
    }

    public function test_the_clean_listing_lists_its_venues_with_running_positions(): void
    {
        $this->venues(49);

        $first = $this->itemList($this->get('/locations'));

        self::assertCount(48, $first);
        self::assertSame(range(1, 48), array_column($first, 'position'));
        self::assertStringStartsWith('http://localhost/location/', $first[0]['url']);
        self::assertNotSame('', $first[0]['name']);
        self::assertSame([], $this->blocks($this->get('/locations?page=2'), 'ItemList'), 'Page 2 is noindex (#66).');
    }

    public function test_a_filter_page_has_no_item_list(): void
    {
        $this->venues(1);

        self::assertSame([], $this->blocks($this->get('/locations?canton=zh'), 'ItemList'));
    }

    public function test_an_empty_listing_has_no_item_list(): void
    {
        self::assertSame([], $this->blocks($this->get('/locations'), 'ItemList'));
    }

    public function test_every_page_has_one_site_graph(): void
    {
        $this->venues(1);

        $crawler = $this->get('/locations');

        $graphs = array_values(array_filter(
            $this->jsonLd($crawler),
            static fn (array $block): bool => isset($block['@graph']),
        ));
        self::assertCount(1, $graphs);
        self::assertIsArray($graphs[0]['@graph']);
        self::assertSame(['WebSite', 'Organization'], array_column($graphs[0]['@graph'], '@type'));
        self::assertSame('http://localhost/', $graphs[0]['@graph'][0]['url']);
        self::assertSame('Pick n Roll GmbH', $graphs[0]['@graph'][1]['legalName']);
        self::assertSame('8006', $graphs[0]['@graph'][1]['address']['postalCode']);
    }

    private function assertShape(string $url, ?string $canonical, bool $noindex, int $hreflang, string $title): void
    {
        $crawler = $this->get($url);

        self::assertSame($canonical, $this->attribute($crawler, 'link[rel="canonical"]', 'href'), $url);
        self::assertSame($noindex ? ['noindex, follow'] : [], $crawler->filter('meta[name="robots"]')->each(static fn (Crawler $meta): ?string => $meta->attr('content')), $url);
        self::assertCount($hreflang, $crawler->filter('link[hreflang]'), $url);
        self::assertSame($title, $crawler->filter('title')->text(), $url);
        self::assertSame($canonical, $this->attribute($crawler, 'meta[property="og:url"]', 'content'), $url);
        self::assertSame('website', $crawler->filter('meta[property="og:type"]')->attr('content'), $url);
    }

    private function attribute(Crawler $crawler, string $selector, string $name): ?string
    {
        $nodes = $crawler->filter($selector);

        return 0 === $nodes->count() ? null : $nodes->attr($name);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function jsonLd(Crawler $crawler): array
    {
        return $crawler->filter('script[type="application/ld+json"]')->each(static function (Crawler $script): array {
            $data = json_decode($script->text(null, false), true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($data);

            /* @var array<string, mixed> */
            return $data;
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function blocks(Crawler $crawler, string $type): array
    {
        return array_values(array_filter($this->jsonLd($crawler), static fn (array $block): bool => $type === ($block['@type'] ?? null)));
    }

    /**
     * @return list<array{position: int, url: string, name: string}>
     */
    private function itemList(Crawler $crawler): array
    {
        $lists = $this->blocks($crawler, 'ItemList');
        self::assertCount(1, $lists);
        /** @var list<array{position: int, url: string, name: string}> $items */
        $items = $lists[0]['itemListElement'];

        return $items;
    }

    private function get(string $uri): Crawler
    {
        $crawler = $this->client->request('GET', $uri);
        self::assertResponseIsSuccessful($uri);

        return $crawler;
    }

    /**
     * @return list<Venue>
     */
    private function venues(int $count): array
    {
        $town = $this->town('Zürich');
        $venues = [];
        for ($i = 0; $i < $count; ++$i) {
            $venue = VenueFactory::createOne(['town' => $town]);
            VenueTranslationFactory::createOne(['venue' => $venue]);
            $venues[] = $venue;
        }

        return $venues;
    }

    private function computeRegions(): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new RecomputeVenueRegions());
    }

    private function town(string $name): Town
    {
        $town = repository(Town::class)->findOneBy(['name' => $name]);
        self::assertInstanceOf(Town::class, $town);

        return $town;
    }
}
