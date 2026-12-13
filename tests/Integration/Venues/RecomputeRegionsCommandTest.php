<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\ChangeVenueRegions;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;

/**
 * `app:venues:recompute-regions` (#60) against app_test in a rolled-back transaction: the counts line, a
 * second run that changes nothing, a dry run that writes nothing, and the line that names a venue whose
 * locked primary region gave way. The regions are the seeded ones.
 */
final class RecomputeRegionsCommandTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use RollsBackDatabase;

    public function test_it_prints_the_counts(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'zh')->number();
        DetailVenues::withoutPlace();
        $venues = (int) $this->connection->fetchOne('SELECT count(*) FROM venues');

        [$status, $output] = $this->recompute();

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertSame(\sprintf("Venues: %d. Changed: 1, unchanged: %d, without a region: %d, lake added: 0.\n", $venues, $venues - 1, $venues - 1), $output);
        self::assertSame(['zuerich'], $this->regionSlugs($number));
    }

    public function test_a_second_run_changes_nothing(): void
    {
        DetailVenues::inCantonOnly(cantonCode: 'zh');
        $this->recompute();

        [$status, $output] = $this->recompute();

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString('Changed: 0, unchanged: ', $output);
    }

    public function test_a_dry_run_writes_no_row(): void
    {
        DetailVenues::inCantonOnly(cantonCode: 'zh');

        [$status, $output] = $this->recompute(dryRun: true);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringStartsWith('Dry run: Venues: ', $output);
        self::assertStringContainsString('Changed: 1, unchanged: ', $output);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM venue_regions'));
    }

    public function test_a_run_that_adds_lake_purges_the_listings_once(): void
    {
        DetailVenues::inCantonOnly(cantonCode: 'sz');
        DetailVenues::inCantonOnly(slug: 'scheune-am-see', cantonCode: 'sz');

        [, $dryOutput] = $this->recompute(dryRun: true);
        self::assertStringEndsWith(", lake added: 2.\n", $dryOutput);
        self::assertSame(0, $this->purger()->listings);

        [$status, $output] = $this->recompute();
        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringEndsWith(", lake added: 2.\n", $output);
        self::assertSame(1, $this->purger()->listings);

        [, $second] = $this->recompute();
        self::assertStringEndsWith(", lake added: 0.\n", $second);
        self::assertSame(1, $this->purger()->listings);
    }

    public function test_it_names_a_venue_whose_locked_primary_region_no_longer_matches(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'sz')->number();
        $schwyz = $this->connection->fetchOne("SELECT id FROM regions WHERE slug = 'schwyz'");
        self::assertIsString($schwyz);
        $this->dispatch(new ChangeVenueRegions($number, $this->token($number), ['primary', 'primaryLocked'], [], $schwyz, true));
        $this->connection->executeStatement("UPDATE venues SET canton_code = 'zh' WHERE number = ?", [$number]);
        $this->em->clear();

        [$status, $output] = $this->recompute();

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringContainsString("\nLocked primary region no longer matches, proposal applied: #".$number."\n", $output);
        self::assertSame(['zuerich'], $this->regionSlugs($number));
    }

    /**
     * @return array{int, string}
     */
    private function recompute(bool $dryRun = false): array
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester((new Application($kernel))->find('app:venues:recompute-regions'));
        $status = $tester->execute($dryRun ? ['--dry-run' => true] : []);

        return [$status, $tester->getDisplay()];
    }

    /**
     * @return list<string> the slugs of the venue's regions, in slug order
     */
    private function regionSlugs(int $number): array
    {
        /** @var list<string> $slugs */
        $slugs = $this->connection->fetchFirstColumn(
            'SELECT r.slug FROM venue_regions x JOIN regions r ON r.id = x.region_id JOIN venues v ON v.id = x.venue_id
             WHERE v.number = ? ORDER BY r.slug',
            [$number],
        );

        return $slugs;
    }
}
