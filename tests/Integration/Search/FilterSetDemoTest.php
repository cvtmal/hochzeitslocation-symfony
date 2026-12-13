<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Geo\Repository\TownRepository;
use App\Media\MediaPaths;
use App\Search\ReadModel\KnownTerms;
use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Search\ValueObject\FilterSet;
use App\Story\DemoMedia;
use App\Story\DemoStory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Media\MediaFiles;
use App\Venues\Command\RecomputeVenueRegions;
use App\Venues\Repository\TaxonomyTermRepository;
use App\Venues\Repository\VenueRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * Every filter of the set narrows the demo list (#78, Done-when): with the demo data loaded
 * (`make seed`'s DemoStory plus the regions), one probe per filter key of FilterSet::FIELDS
 * lists some published venues, but not all of them. A coded key (`param=code`) probes that code;
 * the other keys take a value from VALUES, or one the demo data holds (canton, place, region).
 * A new key without a probe fails the test. Set-up as in DemoStoryTest: one rolled-back
 * transaction, the test public dir removed afterwards.
 */
final class FilterSetDemoTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    /** The probe of each key without a code whose value the demo data does not decide. */
    private const VALUES = [
        'kind' => 'kind[]=castle',
        'setting' => 'setting[]=lake',
        'style' => 'style[]=romantic',
        'guests' => 'guests=50',
        'capacity_min' => 'capacity_min=150',
        'curfew' => 'curfew=none',
        'party' => 'party=1',
        'kids' => 'kids=1',
        'menu' => 'menu=100',
    ];

    private EntityManagerInterface $em;
    private Connection $connection;
    private MediaPaths $paths;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        $this->paths = $paths;
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        MediaFiles::removeDirectory($this->paths->publicDirectory());
        parent::tearDown();
    }

    public function test_each_filter_narrows_the_demo_list(): void
    {
        $this->story()->build();
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new RecomputeVenueRegions());

        $listing = self::getContainer()->get(ListingQuery::class);
        self::assertInstanceOf(ListingQuery::class, $listing);
        $known = (new KnownTermsQuery($this->connection))->all();
        $total = $listing->count(SearchCriteria::none());
        self::assertGreaterThan(1, $total);

        $probes = $this->probes();
        $failures = [];
        foreach ($probes as $key => $query) {
            $criteria = $this->criteria($query, $known);
            self::assertNotSame([], $criteria->toQuery(), \sprintf('The probe "%s" of %s is dropped by the codec.', $query, $key));
            $count = $listing->count($criteria);
            if ($count <= 0 || $count >= $total) {
                $failures[] = \sprintf('%s (%s): %d of %d', $key, $query, $count, $total);
            }
        }

        self::assertSame([], $failures, 'Each probe lists some, but not all, published demo venues.');
    }

    /**
     * One probe per distinct key of FilterSet::FIELDS.
     *
     * @return array<string, string> key → query string
     */
    private function probes(): array
    {
        $town = $this->connection->fetchOne(<<<'SQL'
            SELECT town_id FROM venues WHERE town_id IS NOT NULL GROUP BY town_id ORDER BY count(*) DESC, town_id LIMIT 1
            SQL);
        self::assertIsString($town);
        $data = [
            'canton' => 'canton='.$this->first(<<<'SQL'
                SELECT canton_code FROM venues WHERE canton_code IS NOT NULL GROUP BY canton_code ORDER BY count(*) DESC, canton_code LIMIT 1
                SQL),
            'place' => 'place='.$town,
            'radius' => 'place='.$town.'&radius=0',
            'region' => 'region='.$this->first(<<<'SQL'
                SELECT r.slug FROM regions r JOIN venue_regions vr ON vr.region_id = r.id
                GROUP BY r.slug HAVING count(*) < (SELECT count(*) FROM venues)
                ORDER BY count(*) DESC, r.slug LIMIT 1
                SQL),
        ];

        $probes = [];
        foreach (FilterSet::FIELDS as $field => $keys) {
            foreach ($keys as $key) {
                if (str_contains($key, '=')) {
                    [$param, $code] = explode('=', $key, 2);
                    $probes[$key] = $param.'[]='.$code;
                    continue;
                }
                $probes[$key] = self::VALUES[$key] ?? $data[$key] ?? self::fail(\sprintf('No probe for "%s" (%s).', $key, $field));
            }
        }

        return $probes;
    }

    private function first(string $sql): string
    {
        $value = $this->connection->fetchOne($sql);
        self::assertIsString($value, $sql);

        return $value;
    }

    private function criteria(string $queryString, KnownTerms $known): SearchCriteria
    {
        parse_str($queryString, $parameters);
        /** @var array<string, mixed> $parameters */
        /** @var InputBag<string> $bag */
        $bag = new InputBag($parameters);

        return SearchCriteria::fromQuery($bag, $known);
    }

    private function story(): DemoStory
    {
        $container = self::getContainer();
        $venues = $container->get(VenueRepository::class);
        $terms = $container->get(TaxonomyTermRepository::class);
        $towns = $container->get(TownRepository::class);
        $media = $container->get(DemoMedia::class);
        self::assertInstanceOf(VenueRepository::class, $venues);
        self::assertInstanceOf(TaxonomyTermRepository::class, $terms);
        self::assertInstanceOf(TownRepository::class, $towns);
        self::assertInstanceOf(DemoMedia::class, $media);

        return new DemoStory($venues, $terms, $towns, $media);
    }
}
