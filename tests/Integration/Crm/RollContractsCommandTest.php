<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;

/**
 * `app:crm:roll-contracts` (S41): a second run changes nothing, one failure costs one contract and exit 1, a good night
 * under `--quiet` prints nothing.
 */
final class RollContractsCommandTest extends KernelTestCase
{
    use BuildsContracts;
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase {
        setUp as rollBackSetUp;
    }

    protected function setUp(): void
    {
        $this->rollBackSetUp();
        self::mockTime('2028-01-01 02:15:00 UTC');
    }

    public function test_it_rolls_every_ended_contract_and_a_second_run_rolls_none(): void
    {
        $deal = $this->contract('2027-01-01', '2028-01-01');
        $this->contract('2024-11-01', '2025-11-01');
        $this->contract('2027-01-02', '2028-01-02');

        [$status, $output] = $this->rollContracts();

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame('2 contracts rolled, 0 skipped, 0 failed.', trim($output));
        self::assertSame(['2028-01-01', '2029-01-01'], $this->termOf($deal));

        self::assertSame('0 contracts rolled, 0 skipped, 0 failed.', trim($this->rollContracts()[1]));
        self::assertSame(['2028-01-01', '2029-01-01'], $this->termOf($deal));
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $deal = $this->contract('2027-01-01', '2028-01-01');

        [$status, $output] = $this->rollContracts(['--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame('1 contracts to roll.', trim($output));
        self::assertSame(['2027-01-01', '2028-01-01'], $this->termOf($deal));
    }

    public function test_a_good_night_under_quiet_prints_nothing(): void
    {
        $deal = $this->contract('2027-01-01', '2028-01-01');

        [$status, $output] = $this->rollContracts([], OutputInterface::VERBOSITY_QUIET);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame('', $output);
        self::assertSame(['2028-01-01', '2029-01-01'], $this->termOf($deal));
    }

    public function test_one_failing_contract_is_named_the_run_goes_on_and_it_exits_1(): void
    {
        $failing = $this->contract('2026-12-01', '2027-12-01');
        $fine = $this->contract('2027-01-01', '2028-01-01');
        // A real refusal of the database, on the test's own transaction.
        $this->connection->executeStatement("CREATE FUNCTION pg_temp.refuse() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RAISE EXCEPTION ''refused''; END'");
        $this->connection->executeStatement(\sprintf("CREATE TRIGGER refuse_deal BEFORE UPDATE ON crm_deals FOR EACH ROW WHEN (OLD.id = '%s') EXECUTE FUNCTION pg_temp.refuse()", $failing->id()));

        [$status, $output] = $this->rollContracts([], OutputInterface::VERBOSITY_QUIET);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringStartsWith($failing->id().': ', $output);
        self::assertStringContainsString('refused', $output);
        self::assertStringNotContainsString($fine->id(), $output);
        self::assertSame(['2026-12-01', '2027-12-01'], $this->termOf($failing));
        self::assertSame(['2028-01-01', '2029-01-01'], $this->termOf($fine));
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{int, string}
     */
    private function rollContracts(array $input = [], int $verbosity = OutputInterface::VERBOSITY_NORMAL): array
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester((new Application($kernel))->find('app:crm:roll-contracts'));
        $status = $tester->execute($input, ['verbosity' => $verbosity]);

        return [$status, $tester->getDisplay()];
    }
}
