<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Geo\Repository\TownRepository;
use App\Media\MediaPaths;
use App\Story\DemoMedia;
use App\Story\DemoStory;
use App\Story\RegionsStory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Media\MediaFiles;
use App\Venues\Repository\TaxonomyTermRepository;
use App\Venues\Repository\VenueRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * RegionsStory against the real towns and the seeded regions (#60): the Kriens venue lies in
 * three regions, the Liechtenstein venue of DemoStory in one, and a second build adds nothing.
 * Each test runs in a rolled-back transaction; the test public dir is removed afterwards.
 */
final class RegionsStoryTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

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

    public function test_the_demo_venues_in_kriens_and_liechtenstein_get_their_regions(): void
    {
        $this->media()->warm();
        $this->story()->build();

        $this->regions()->build();

        self::assertSame(
            ['luzern' => 'primary', 'vierwaldstaettersee' => 'other', 'zentralschweiz' => 'other'],
            $this->regionsOf('t.slug = :value', RegionsStory::KRIENS_SLUG),
        );
        self::assertSame(['liechtenstein' => 'primary'], $this->regionsOf('v.canton_code = :value', 'li'));
        self::assertSame(DemoStory::VENUES + 1, $this->rows('SELECT count(*) FROM venues'));
        self::assertSame(0, $this->rows(
            'SELECT count(*) FROM (SELECT venue_id FROM venue_regions GROUP BY venue_id HAVING NOT bool_or(is_primary)) without_primary',
        ));
    }

    public function test_a_second_build_adds_nothing(): void
    {
        $this->regions()->build();
        $this->regions()->build();

        self::assertSame(1, $this->rows(\sprintf(
            "SELECT count(*) FROM venue_translations WHERE locale = 'de' AND slug = '%s'",
            RegionsStory::KRIENS_SLUG,
        )));
        self::assertSame(1, $this->rows('SELECT count(*) FROM venues'));
    }

    /**
     * @return array<string, string> region slug => 'primary' or 'other', of the venues the condition selects
     */
    private function regionsOf(string $condition, string $value): array
    {
        /** @var array<string, string> $regions */
        $regions = $this->connection->fetchAllKeyValue(
            <<<SQL
                SELECT r.slug, CASE WHEN vr.is_primary THEN 'primary' ELSE 'other' END
                FROM venues v
                JOIN venue_translations t ON t.venue_id = v.id AND t.locale = 'de'
                JOIN venue_regions vr ON vr.venue_id = v.id
                JOIN regions r ON r.id = vr.region_id
                WHERE {$condition}
                ORDER BY r.slug
                SQL,
            ['value' => $value],
        );

        return $regions;
    }

    private function media(): DemoMedia
    {
        $media = self::getContainer()->get(DemoMedia::class);
        self::assertInstanceOf(DemoMedia::class, $media);

        return $media;
    }

    private function story(): DemoStory
    {
        $container = self::getContainer();
        $venues = $container->get(VenueRepository::class);
        $terms = $container->get(TaxonomyTermRepository::class);
        $towns = $container->get(TownRepository::class);
        self::assertInstanceOf(VenueRepository::class, $venues);
        self::assertInstanceOf(TaxonomyTermRepository::class, $terms);
        self::assertInstanceOf(TownRepository::class, $towns);

        return new DemoStory($venues, $terms, $towns, $this->media());
    }

    private function regions(): RegionsStory
    {
        // From the container, so the constructor arguments are autowired.
        $story = self::getContainer()->get(RegionsStory::class);
        self::assertInstanceOf(RegionsStory::class, $story);

        return $story;
    }

    private function rows(string $sql): int
    {
        return (int) $this->connection->fetchOne($sql);
    }
}
