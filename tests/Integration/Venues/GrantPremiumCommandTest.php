<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\GrantVenuePackage;
use App\Venues\Command\RevokeGrantedPackage;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;

/**
 * `app:venues:grant-premium` (issue #23) against app_test in a rolled-back transaction: two Gratis folder venues
 * with a photo, one that bought Standard, and one eventlokale listing outside the selection. The dry run writes
 * nothing, the run grants the two and leaves the bought package, a second run dispatches nothing, and `--revoke`
 * takes back what was granted.
 */
final class GrantPremiumCommandTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use RollsBackDatabase {
        setUp as private openTransaction;
    }

    private Venue $first;
    private Venue $second;
    private Venue $bought;
    private Venue $listing;

    protected function setUp(): void
    {
        $this->openTransaction();
        // Rows other tests' data may have left published are outside this test.
        $this->connection->executeStatement("UPDATE venues SET status = 'unpublished'");
        $this->first = $this->folderVenue('schloss-eins', VenueFactory::new());
        $this->second = $this->folderVenue('schloss-zwei', VenueFactory::new());
        $this->bought = $this->folderVenue('schloss-bezahlt', VenueFactory::new()->package(Package::Standard));
        $this->listing = $this->folderVenue('halle-el77', VenueFactory::new());
    }

    public function test_a_dry_run_names_the_venues_and_writes_nothing(): void
    {
        [$status, $output] = $this->execute(['--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertSame(\sprintf(
            "Dry run: Matched: 3. Granted: 2, skipped as paid: 1.\nGranted: %d, %d\nSkipped as paid: %d\n",
            $this->first->number(),
            $this->second->number(),
            $this->bought->number(),
        ), $output);
        self::assertSame(['free', 'free', 'standard', 'free'], $this->packages());
        self::assertSame(0, $this->audited());
        self::assertSame(0, $this->purger()->listings);
    }

    public function test_a_run_grants_premium_and_purges_the_listings_once(): void
    {
        [$status, $output] = $this->execute();

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertStringStartsWith("Matched: 3. Granted: 2, skipped as paid: 1.\n", $output);
        self::assertSame(['premium granted', 'premium granted', 'standard', 'free'], $this->packages());
        self::assertSame(2, $this->audited(GrantVenuePackage::class), 'The bought venue gets no command, so no audit row.');
        self::assertSame(2, $this->audited());
        self::assertSame([$this->first->number(), $this->second->number()], $this->purger()->venues);
        self::assertSame(1, $this->purger()->listings);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM venues WHERE cms_edited_at IS NOT NULL AND number IN (?, ?)', [$this->first->number(), $this->second->number()]));
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->execute();

        [$status, $output] = $this->execute();

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertSame(\sprintf("Matched: 3. Granted: 0, skipped as paid: 1.\nSkipped as paid: %d\n", $this->bought->number()), $output);
        self::assertSame(2, $this->audited());
        self::assertSame(1, $this->purger()->listings);
    }

    public function test_revoke_takes_back_the_granted_packages_only(): void
    {
        $this->execute();

        [, $dry] = $this->execute(['--revoke' => true, '--dry-run' => true]);
        self::assertStringStartsWith("Dry run: Matched: 3. Revoked: 2, skipped as paid: 1.\n", $dry);
        self::assertSame(['premium granted', 'premium granted', 'standard', 'free'], $this->packages());

        [$status, $output] = $this->execute(['--revoke' => true]);

        self::assertSame(Command::SUCCESS, $status, $output);
        self::assertSame(\sprintf(
            "Matched: 3. Revoked: 2, skipped as paid: 1.\nRevoked: %d, %d\nSkipped as paid: %d\n",
            $this->first->number(),
            $this->second->number(),
            $this->bought->number(),
        ), $output);
        self::assertSame(['free', 'free', 'standard', 'free'], $this->packages());
        self::assertSame(2, $this->audited(RevokeGrantedPackage::class));
        self::assertSame(2, $this->purger()->listings);

        [, $again] = $this->execute(['--revoke' => true]);
        self::assertStringStartsWith("Matched: 3. Revoked: 0, skipped as paid: 1.\n", $again);
    }

    /**
     * @param array<string, bool> $options
     *
     * @return array{int, string}
     */
    private function execute(array $options = []): array
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester((new Application($kernel))->find('app:venues:grant-premium'));
        $status = $tester->execute($options);
        $this->em->clear();

        return [$status, $tester->getDisplay()];
    }

    private function folderVenue(string $key, VenueFactory $factory): Venue
    {
        $venue = $factory->create(['contentKey' => $key]);
        VenuePhotoFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    /**
     * @return list<string> the package of the four venues, with " granted" for a granted one
     */
    private function packages(): array
    {
        $packages = [];
        foreach ([$this->first, $this->second, $this->bought, $this->listing] as $venue) {
            $row = $this->connection->fetchAssociative('SELECT package, package_granted FROM venues WHERE number = ?', [$venue->number()]);
            self::assertIsArray($row);
            $packages[] = $row['package'].(true === $row['package_granted'] ? ' granted' : '');
        }

        return $packages;
    }

    /**
     * The audit rows of the four venues, of one command or of all.
     */
    private function audited(?string $command = null): int
    {
        $count = 0;
        foreach ([$this->first, $this->second, $this->bought, $this->listing] as $venue) {
            foreach ($this->auditRows($venue->number()) as $row) {
                $count += null === $command || $command === $row['command'] ? 1 : 0;
            }
        }

        return $count;
    }
}
