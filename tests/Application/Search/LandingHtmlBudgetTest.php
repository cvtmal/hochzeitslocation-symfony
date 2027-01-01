<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Entity\Town;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Search\ExpertReports;
use App\Venues\Entity\Venue;
use App\Venues\Entity\VenueTranslation;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * #66, P7: the largest landing page holds 60 KB gzip. 250 venues of one region in the fixture of the Step 3.3 probe
 * (one photo, a 60-character name, 200-character summary and ambience that the lean card leaves out, a price level,
 * a Haupt-Art; every tenth a Premium badge, every one «Profi-Empfehlung», #22) over 40 towns, plus staff texts at a realistic maximum: an intro of
 * 1,500 characters, three sections of 2,500, ten FAQ entries with 800-character answers. The page is requested
 * without a query string, so it is the indexable shape with canonical, hreflang and the 250-item ItemList.
 * (The test environment renders no toolbar, so `?_profile=0` is not needed and would make the page `noindex`.)
 * A Google key is set, so the page carries its map's box and button (GH-98).
 * SEARCH_PERF_REPORT=1 prints the size.
 */
#[Group('budget')]
final class LandingHtmlBudgetTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;

    private const int CARDS = 250;
    private const int BUDGET_BYTES = 60 * 1024;
    /** A landing page's venues sit in many places; one town for all would compress better than a real list. */
    private const int TOWNS = 40;

    /** Words for names and texts that do not compress better than real copy would. */
    private const array WORDS = [
        'Hochzeit', 'Apéro', 'Seeufer', 'Garten', 'Scheune', 'Festsaal', 'Trauung', 'Bankett', 'Weinkeller', 'Terrasse',
        'Brautpaar', 'Gäste', 'Tanzfläche', 'Kerzenlicht', 'Alpenblick', 'Schlosspark', 'Menü', 'Dessertbuffet', 'Fotograf', 'Blumen',
        'ländlich', 'elegant', 'festlich', 'romantisch', 'grosszügig', 'ruhig', 'historisch', 'modern', 'sonnig', 'gemütlich',
    ];

    public function test_the_largest_landing_page_holds_60_kb_gzip(): void
    {
        $saved = [$_SERVER['GOOGLE_MAPS_JS_KEY'] ?? null, $_ENV['GOOGLE_MAPS_JS_KEY'] ?? null];
        $_SERVER['GOOGLE_MAPS_JS_KEY'] = $_ENV['GOOGLE_MAPS_JS_KEY'] = str_repeat('k3y', 13);
        $client = self::createClient();
        $client->disableReboot();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $connection->beginTransaction();

        try {
            $towns = $connection->fetchFirstColumn('SELECT id FROM towns WHERE canton_code = ? ORDER BY name LIMIT ?', ['zh', self::TOWNS]);
            self::assertCount(self::TOWNS, $towns);
            $ids = [];
            for ($i = 0; $i < self::CARDS; ++$i) {
                $town = repository(Town::class)->find($towns[$i % self::TOWNS]);
                self::assertInstanceOf(Town::class, $town);
                $venue = $this->fullVenue($i, $town);
                ExpertReports::insert($connection, $venue, ExpertReports::day(), 'bericht-'.$i);
                $ids[] = $venue->id();
            }
            // The rules give every Zürich venue the region; SQL, as 250 dispatches would only cost time.
            $connection->executeStatement(
                "INSERT INTO venue_regions (venue_id, region_id, source, is_primary) SELECT v.id, r.id, 'rule', TRUE FROM venues v CROSS JOIN regions r WHERE r.slug = 'zuerich' AND v.id IN (?)",
                [$ids],
                [ArrayParameterType::STRING],
            );
            $connection->executeStatement(
                'UPDATE landing_pages SET intro = :intro, sections = CAST(:sections AS jsonb), faq = CAST(:faq AS jsonb) WHERE slug = :slug',
                ['slug' => 'zuerich', 'intro' => $this->text(1500, 1), 'sections' => $this->sections(), 'faq' => $this->faq()],
            );

            $crawler = $client->request('GET', '/zuerich');
            self::assertResponseIsSuccessful();
            self::assertCount(self::CARDS, $crawler->filter('.listing__results > .listing__item > .card'));
            self::assertCount(self::CARDS, $crawler->filter('.card__badges .badge--award'));
            self::assertCount(1, $crawler->filter('[data-near-me-map]'));
            self::assertCount(3, $crawler->filter('.landing__section'));
            self::assertCount(10, $crawler->filter('.landing__faq details'));
            self::assertCount(1, $crawler->filter('link[rel="canonical"]'), 'The indexable shape.');

            $html = (string) $client->getResponse()->getContent();
            $gzip = \strlen((string) gzencode($html, 9));
            if ('1' === getenv('SEARCH_PERF_REPORT')) {
                fwrite(\STDERR, \sprintf("[html-budget] landing-%d %d B gzip (%d raw)\n", self::CARDS, $gzip, \strlen($html)));
            }
            self::assertLessThanOrEqual(self::BUDGET_BYTES, $gzip);
        } finally {
            $connection->rollBack();
            [$_SERVER['GOOGLE_MAPS_JS_KEY'], $_ENV['GOOGLE_MAPS_JS_KEY']] = $saved;
        }
    }

    private function fullVenue(int $i, Town $town): Venue
    {
        $ambience = mb_substr(str_repeat('Romantisch und ländlich am See. ', 2), 0, 60);
        $venue = VenueFactory::new()
            ->mainKind(VenueKind::cases()[$i % \count(VenueKind::cases())])
            // Standard, not Gratis: a Gratis card hides its Preisniveau tag (D-035), and the budget measures the worst case.
            ->package(0 === $i % 10 ? Package::Premium : Package::Standard)
            ->afterInstantiate(static fn (Venue $venue) => $venue->changePriceLevel(PriceLevel::cases()[$i % 3]))
            ->create(['name' => $this->venueName($i), 'capacityMin' => 40, 'capacityMax' => 1200, 'town' => $town]);
        VenueTranslationFactory::new()
            ->afterInstantiate(static fn (VenueTranslation $translation) => $translation->describeWedding($ambience, null))
            ->create(['venue' => $venue, 'summary' => $this->text(200, $i)]);
        VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 1]);

        return $venue;
    }

    private function sections(): string
    {
        $sections = [];
        for ($i = 0; $i < 3; ++$i) {
            $sections[] = ['heading' => $this->text(80, 100 + $i), 'body' => $this->text(2500, 200 + $i)];
        }

        return json_encode($sections, \JSON_THROW_ON_ERROR);
    }

    private function faq(): string
    {
        $faq = [];
        for ($i = 0; $i < 10; ++$i) {
            $faq[] = ['question' => rtrim($this->text(120, 300 + $i), '.').'?', 'answer' => $this->text(800, 400 + $i)];
        }

        return json_encode($faq, \JSON_THROW_ON_ERROR);
    }

    /** 60 code points, different for every venue. */
    private function venueName(int $i): string
    {
        return mb_substr(\sprintf('%03d ', $i).$this->text(80, 1000 + $i), 0, 60);
    }

    /** Seeded words, cut to at most $length code points, ending in a full stop. */
    private function text(int $length, int $seed): string
    {
        mt_srand($seed);
        $text = '';
        while (mb_strlen($text) < $length) {
            $text .= self::WORDS[mt_rand(0, \count(self::WORDS) - 1)].' ';
        }

        return rtrim(mb_substr($text, 0, $length - 1)).'.';
    }
}
