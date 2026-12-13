<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Factory\VenueFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * #78: a filter the «Ausstattung» sheet's column E does not keep is dropped silently. An old URL that still carries one
 * answers 200 with the unfiltered list, and neither the pill, a chip, a reset link, the live-count URL nor an overlay's
 * hidden state carries it on. One venue holds the data every removed filter would have matched, so a filter that still
 * worked would narrow the list. Set up like MoreFilterTest: own venues, the test's connection, rolled back afterwards.
 */
final class RemovedFilterParamsTest extends WebTestCase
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

    /**
     * The removed parameters and codes of the plan's "Read this first", each with its parameter name.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function removedFilters(): iterable
    {
        yield 'infra' => ['infra[]=wifi', 'infra'];
        yield 'furniture' => ['furniture[]=flipchart', 'furniture'];
        yield 'tech' => ['tech[]=sound_system', 'tech'];
        yield 'rooms' => ['rooms=2', 'rooms'];
        yield 'area' => ['area=100', 'area'];
        yield 'height' => ['height=3.5', 'height'];
        foreach (['spa_wellness', 'terrace', 'playground', 'barbecue', 'golf'] as $code) {
            yield 'surroundings '.$code => ['surroundings[]='.$code, 'surroundings'];
        }
        foreach (['church_nearby', 'rain_alternative'] as $code) {
            yield 'ceremony '.$code => ['ceremony[]='.$code, 'ceremony'];
        }
        yield 'amenity panorama' => ['amenity[]=panorama', 'amenity'];
        foreach (['highway', 'airport'] as $code) {
            yield 'access '.$code => ['access[]='.$code, 'access'];
        }
        foreach (['medium', 'exclusive'] as $code) {
            yield 'price '.$code => ['price[]='.$code, 'price'];
        }
    }

    #[DataProvider('removedFilters')]
    public function test_a_removed_filter_answers_200_and_leaves_no_trace(string $query, string $param): void
    {
        $this->venues();

        $crawler = $this->get('/locations?'.$query);

        self::assertSame(['Gut Ohne', 'Schloss Alles', 'Villa Exklusiv'], $this->names($crawler));
        self::assertSame([], $this->chips($crawler));
        self::assertSame('weitere Filter +', $crawler->filter('.filter-bar [popovertarget="filter-more"]:not([popovertargetaction])')->text());
        self::assertCount(0, $crawler->filter('#filter-more input[checked], #filter-more option[selected]'));
        $this->assertNoTrace($crawler, $param);
        $this->client->request('GET', '/_search/count?'.$query);
        self::assertSame(['count' => 3], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    #[DataProvider('removedFilters')]
    public function test_beside_a_kept_filter_only_the_kept_one_travels(string $query, string $param): void
    {
        $this->venues();

        $crawler = $this->get('/locations?guests=150&'.$query);

        self::assertSame(['Gut Ohne', 'Schloss Alles', 'Villa Exklusiv'], $this->names($crawler));
        self::assertSame(['bis 150 Gäste'], $this->chips($crawler));
        self::assertSame('/locations', $crawler->filter('.filter-bar a.chip')->attr('href'));
        self::assertSame('/locations?guests=150', $crawler->filter('#filter-region .overlay__footer a')->attr('href'));
        self::assertSame('/locations', $crawler->filter('#filter-guests .overlay__footer a')->attr('href'));
        self::assertSame('/locations?guests=150', $crawler->filter('#filter-more .overlay__footer a')->attr('href'));
        self::assertSame(['guests=150'], $this->hiddenState($crawler, '#filter-more-form'));
        self::assertSame(['guests=150'], $this->hiddenState($crawler, '#filter-region-form'));
        self::assertSame([], $this->hiddenState($crawler, '#filter-guests-form'));
        $this->assertNoTrace($crawler, $param);
    }

    /**
     * No link of the filter bar, no form action, count URL or hidden input carries the parameter.
     */
    private function assertNoTrace(Crawler $crawler, string $param): void
    {
        $needle = '/[?&]'.preg_quote($param, '/').'(%5B|\[|=)/';
        $urls = array_merge(
            $crawler->filter('.filter-bar a[href]')->each(static fn (Crawler $link): string => (string) $link->attr('href')),
            $crawler->filter('.filter-bar form')->each(static fn (Crawler $form): string => $form->attr('action').' '.$form->attr('data-live-count-url')),
        );
        foreach ($urls as $url) {
            self::assertDoesNotMatchRegularExpression($needle, $url);
        }
        self::assertCount(0, $crawler->filter(\sprintf('.filter-bar input[type="hidden"][name="%1$s"], .filter-bar input[type="hidden"][name="%1$s[]"]', $param)));
    }

    /**
     * Three published venues in the band "bis 150 Gäste": one carries every removed value, one a removed price level,
     * one nothing.
     */
    private function venues(): void
    {
        $all = $this->venue('Schloss Alles', static function (Venue $venue): void {
            $venue->changePackage(Package::Standard, null);
            $venue->changePriceLevel(PriceLevel::Medium);
            $venue->changeDistances('0.5', 'Bahnhof', '1.0', null, '2.0', null);
            $venue->summariseRooms(3, 150);
        });
        // #83 deleted the group furniture and the surroundings spa_wellness, barbecue and golf: no venue
        // can carry them any more, and their URL values are dropped as unknown codes.
        $terms = [
            [TermGroup::Infrastructure, 'wifi'],
            [TermGroup::Technology, 'sound_system'],
            [TermGroup::Amenity, 'panorama'],
            [TermGroup::Ceremony, 'church_nearby'],
            [TermGroup::Ceremony, 'rain_alternative'],
        ];
        foreach (['terrace', 'playground'] as $code) {
            $terms[] = [TermGroup::Surroundings, $code];
        }
        foreach ($terms as [$group, $code]) {
            VenueTermFactory::new()->term($group, $code)->create(['venue' => $all]);
        }
        $this->venue('Villa Exklusiv', static function (Venue $venue): void {
            $venue->changePackage(Package::Standard, null);
            $venue->changePriceLevel(PriceLevel::Exclusive);
        });
        $this->venue('Gut Ohne');
    }

    /**
     * @param (callable(Venue): void)|null $change applied before the venue is stored
     */
    private function venue(string $name, ?callable $change = null): Venue
    {
        $factory = VenueFactory::new();
        $venue = (null === $change ? $factory : $factory->afterInstantiate($change(...)))->create(['name' => $name, 'capacityMax' => 120]);
        VenueTranslationFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    private function get(string $uri): Crawler
    {
        $crawler = $this->client->request('GET', $uri);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @return list<string>
     */
    private function chips(Crawler $crawler): array
    {
        return $crawler->filter('.filter-bar .chip')->each(static fn (Crawler $chip): string => $chip->text());
    }

    /**
     * @return list<string> sorted
     */
    private function names(Crawler $crawler): array
    {
        $names = $crawler->filter('.card__link')->each(static fn (Crawler $link): string => $link->text());
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private function hiddenState(Crawler $crawler, string $form): array
    {
        return $crawler->filter($form.' input[type="hidden"]:not([data-region-value])')->each(
            static fn (Crawler $input): string => $input->attr('name').'='.$input->attr('value'),
        );
    }
}
