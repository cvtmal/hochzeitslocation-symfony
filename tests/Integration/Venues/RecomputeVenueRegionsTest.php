<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Geo\Command\SaveRegion;
use App\Geo\ValueObject\RegionRule;
use App\Geo\ValueObject\RegionType;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\AssignVenueRegions;
use App\Venues\Command\RecomputeVenueRegions;
use App\Venues\ValueObject\RecomputeRegionsResult;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * RecomputeVenueRegions (#60) through command.bus against app_test in a rolled-back transaction: every
 * venue is recomputed and counted, a second run and a dry run write nothing, and a changed rule moves
 * the venues. Results are read by SQL, because the handler clears the entity manager. A changed set
 * purges the listings once after the commit (#66: the landing pages select by region).
 */
final class RecomputeVenueRegionsTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use RollsBackDatabase;

    public function test_it_recomputes_every_venue_and_counts(): void
    {
        $inZuerich = DetailVenues::inCantonOnly(cantonCode: 'zh')->number();
        $placeless = DetailVenues::withoutPlace()->number();
        $venues = (int) $this->connection->fetchOne('SELECT count(*) FROM venues');

        $result = $this->recompute();

        self::assertSame($venues, $result->venues);
        self::assertSame(1, $result->changed);
        self::assertSame($venues - 1, $result->unchanged);
        self::assertSame($venues - 1, $result->withoutRegion);
        self::assertSame([], $result->lockedPrimaryLost);
        self::assertSame(['zuerich'], $this->primaries($inZuerich));
        self::assertSame(0, $this->rowCount($placeless));
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $inZuerich = DetailVenues::inCantonOnly(cantonCode: 'zh')->number();
        $this->recompute();
        $this->connection->executeStatement("UPDATE venue_regions SET created_at = '2026-01-01 00:00:00+00'");

        $result = $this->recompute();

        self::assertSame(0, $result->changed);
        self::assertSame($result->venues, $result->unchanged);
        self::assertSame(1, $this->rowCount($inZuerich));
        self::assertSame(0, (int) $this->connection->fetchOne("SELECT count(*) FROM venue_regions WHERE created_at <> '2026-01-01 00:00:00+00'"));
    }

    public function test_a_dry_run_counts_and_writes_nothing(): void
    {
        DetailVenues::inCantonOnly(cantonCode: 'zh');
        DetailVenues::withoutPlace();

        $result = $this->recompute(dryRun: true);

        self::assertSame(1, $result->changed);
        self::assertSame($result->venues - 1, $result->unchanged);
        self::assertSame($result->venues - 1, $result->withoutRegion);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM venue_regions'));
    }

    public function test_changing_a_rule_and_recomputing_moves_venues(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'zh')->number();
        $this->recompute();
        self::assertSame(['zuerich'], $this->primaries($number));

        $this->dispatch($this->withCantons('zuerich', ['ge']));
        $this->dispatch($this->withCantons('aargau', ['ag', 'zh']));
        $result = $this->recompute();

        self::assertSame(1, $result->changed);
        self::assertSame(['aargau'], $this->primaries($number));
        self::assertSame(1, $this->rowCount($number));
    }

    public function test_a_run_that_changes_a_set_purges_the_listings_once(): void
    {
        DetailVenues::inCantonOnly(cantonCode: 'zh');
        DetailVenues::inCantonOnly(slug: 'zweite-location', cantonCode: 'ag');
        $before = $this->purger()->listings;

        $result = $this->recompute();

        self::assertSame(2, $result->changed);
        self::assertSame($before + 1, $this->purger()->listings);
    }

    public function test_an_unchanged_run_and_a_dry_run_purge_nothing(): void
    {
        DetailVenues::inCantonOnly(cantonCode: 'zh');
        $this->recompute();
        $before = $this->purger()->listings;

        self::assertSame(0, $this->recompute()->changed);
        self::assertSame($before, $this->purger()->listings);

        $this->connection->executeStatement('DELETE FROM venue_regions');
        self::assertSame(1, $this->recompute(dryRun: true)->changed);
        self::assertSame($before, $this->purger()->listings);
    }

    public function test_assigning_one_venue_purges_the_listings_only_when_its_set_changed(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'zh')->number();
        $before = $this->purger()->listings;

        $this->dispatch(new AssignVenueRegions($number));
        $afterTheChange = $this->purger()->listings;
        $this->dispatch(new AssignVenueRegions($number));

        self::assertSame(['zuerich'], $this->primaries($number));
        self::assertSame([$before + 1, $before + 1], [$afterTheChange, $this->purger()->listings]);
    }

    private function recompute(bool $dryRun = false): RecomputeRegionsResult
    {
        $result = $this->dispatch(new RecomputeVenueRegions($dryRun));
        self::assertInstanceOf(RecomputeRegionsResult::class, $result);

        return $result;
    }

    /**
     * The seeded region as it is, with these cantons as its whole rule.
     *
     * @param list<string> $cantons
     */
    private function withCantons(string $slug, array $cantons): SaveRegion
    {
        $row = $this->connection->fetchAssociative('SELECT id, name, type, parent_id, main_keyword, is_lake, stated FROM regions WHERE slug = ?', [$slug]);
        self::assertIsArray($row);

        return new SaveRegion(
            (string) $row['id'],
            $slug,
            (string) $row['name'],
            RegionType::from((string) $row['type']),
            null === $row['parent_id'] ? null : (string) $row['parent_id'],
            (string) $row['main_keyword'],
            (bool) $row['is_lake'],
            (bool) $row['stated'],
            RegionRule::fromArray(['cantons' => $cantons]),
        );
    }

    /**
     * @return list<string> the slugs of the venue's primary regions
     */
    private function primaries(int $number): array
    {
        /** @var list<string> $slugs */
        $slugs = $this->connection->fetchFirstColumn(
            'SELECT r.slug FROM venue_regions x JOIN regions r ON r.id = x.region_id JOIN venues v ON v.id = x.venue_id
             WHERE v.number = ? AND x.is_primary ORDER BY r.slug',
            [$number],
        );

        return $slugs;
    }

    private function rowCount(int $number): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT count(*) FROM venue_regions x JOIN venues v ON v.id = x.venue_id WHERE v.number = ?',
            [$number],
        );
    }
}
