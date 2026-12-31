<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geo;

use App\Geo\ReadModel\RegionMatch;
use App\Geo\ReadModel\RegionMatcher;
use App\Geo\ValueObject\RegionRulePart;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * RegionMatcher against the 38 seeded regions (#60) and the real towns dataset.
 */
final class RegionMatcherTest extends KernelTestCase
{
    use ImportsTownDataset;

    private RegionMatcher $matcher;
    private Connection $connection;

    protected function setUp(): void
    {
        // Not wired anywhere yet, so the container has removed the service.
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->matcher = new RegionMatcher($connection);
    }

    public function test_a_town_in_a_canton_and_inside_a_circle(): void
    {
        $matches = $this->bySlug($this->matcher->forPlace('lu', $this->townId('6010', 'Kriens'), null, null));

        self::assertSame(['luzern', 'vierwaldstaettersee', 'zentralschweiz'], array_keys($matches));
        self::assertSame(RegionRulePart::CantonList, $matches['luzern']->part);
        self::assertNull($matches['luzern']->distanceKm);
        self::assertSame(RegionRulePart::Circle, $matches['vierwaldstaettersee']->part);
        self::assertNotNull($matches['vierwaldstaettersee']->distanceKm);
        self::assertGreaterThan(2.2, $matches['vierwaldstaettersee']->distanceKm);
        self::assertLessThan(2.4, $matches['vierwaldstaettersee']->distanceKm);
        self::assertTrue($matches['vierwaldstaettersee']->isLake);
        self::assertFalse($matches['luzern']->isLake);
        self::assertSame(RegionRulePart::CantonList, $matches['zentralschweiz']->part);
        self::assertNull($matches['zentralschweiz']->distanceKm);
        self::assertFalse($matches['zentralschweiz']->isLake);
    }

    public function test_a_canton_alone(): void
    {
        self::assertSame(['liechtenstein'], array_keys($this->bySlug($this->matcher->forPlace('li', null, null, null))));
    }

    public function test_the_town_list_beats_the_circle_and_the_circle_beats_the_canton(): void
    {
        $matches = $this->bySlug($this->matcher->forPlace('be', $this->townId('3600', 'Thun'), null, null));

        self::assertArrayHasKey('thun', $matches);
        self::assertSame(RegionRulePart::TownList, $matches['thun']->part);
        self::assertNotNull($matches['thun']->distanceKm);
        self::assertLessThan(0.1, $matches['thun']->distanceKm);

        self::assertArrayHasKey('interlaken', $matches);
        self::assertSame(RegionRulePart::Circle, $matches['interlaken']->part);
        self::assertNotNull($matches['interlaken']->distanceKm);
        self::assertGreaterThan(19.0, $matches['interlaken']->distanceKm);
        self::assertLessThan(20.0, $matches['interlaken']->distanceKm);

        self::assertArrayHasKey('bern', $matches);
        self::assertSame(RegionRulePart::CantonList, $matches['bern']->part);
    }

    public function test_given_coordinates_beat_the_towns(): void
    {
        $slugs = array_keys($this->bySlug($this->matcher->forPlace('lu', $this->townId('6010', 'Kriens'), 46.856535, 9.529309)));

        self::assertContains('chur', $slugs);
        self::assertContains('luzern', $slugs);
        self::assertNotContains('vierwaldstaettersee', $slugs);
    }

    public function test_the_canton_is_the_given_code_not_the_towns(): void
    {
        $slugs = array_keys($this->bySlug($this->matcher->forPlace(null, $this->townId('6010', 'Kriens'), null, null)));

        self::assertNotContains('luzern', $slugs);
    }

    public function test_nothing_given_matches_nothing(): void
    {
        self::assertSame([], $this->matcher->forPlace(null, null, null, null));
    }

    public function test_a_town_id_that_is_no_uuid_counts_as_no_town(): void
    {
        self::assertSame(['zuerich'], array_keys($this->bySlug($this->matcher->forPlace('zh', 'x', null, null))));
    }

    /**
     * @param list<RegionMatch> $matches
     *
     * @return array<string, RegionMatch> in the matcher's order
     */
    private function bySlug(array $matches): array
    {
        $bySlug = [];
        foreach ($matches as $match) {
            $bySlug[$match->slug] = $match;
        }

        return $bySlug;
    }

    private function townId(string $zip, string $name): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM towns WHERE zip = :zip AND name = :name', ['zip' => $zip, 'name' => $name]);
        self::assertIsString($id);

        return $id;
    }
}
