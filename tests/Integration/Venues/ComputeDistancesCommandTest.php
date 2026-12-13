<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;

/**
 * `app:venues:compute-distances` (#85) against app_test in a rolled-back transaction, on the Geo fixture: the
 * counts line, a dry run that writes nothing, a second run that changes nothing.
 */
final class ComputeDistancesCommandTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;
    use UsesTransportPoints;

    public function test_it_prints_the_counts(): void
    {
        $this->loadPoints();
        $number = $this->venueAtPin(self::KRIENS_LAT, self::KRIENS_LNG)->number();
        $venues = (int) $this->connection->fetchOne('SELECT count(*) FROM venues');
        $without = (int) $this->connection->fetchOne('SELECT count(*) FROM venues WHERE lat IS NULL');

        [$status, $output] = $this->compute();

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertSame(\sprintf("Venues: %d. Changed: 1, unchanged: %d, without coordinates: %d, with a pair set by hand: 0.\n", $venues, $venues - 1, $without), $output);
        self::assertSame('Kriens Mattenhof', $this->storedPairs($number)[0][1]);
    }

    public function test_a_dry_run_writes_nothing_and_a_second_run_changes_nothing(): void
    {
        $this->loadPoints();
        $number = $this->venueAtPin(self::LUZERN_LAT, self::LUZERN_LNG)->number();

        [$status, $output] = $this->compute(dryRun: true);
        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringStartsWith('Dry run: Venues: ', $output);
        self::assertStringContainsString('Changed: 1, ', $output);
        self::assertNull($this->storedPairs($number)[0][1]);

        $this->compute();
        [, $second] = $this->compute();
        self::assertStringContainsString('Changed: 0, ', $second);
        self::assertSame('Luzern', $this->storedPairs($number)[0][1]);
    }

    /**
     * @return array{int, string}
     */
    private function compute(bool $dryRun = false): array
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester((new Application($kernel))->find('app:venues:compute-distances'));
        $status = $tester->execute($dryRun ? ['--dry-run' => true] : []);

        return [$status, $tester->getDisplay()];
    }
}
