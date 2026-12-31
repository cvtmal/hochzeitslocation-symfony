<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Portal\Command\RememberPackage;
use App\Portal\ReadModel\SubmissionQuery;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The package a manager asked for in the entry flow (#104, D-059), stored on the submission of a location that has one.
 */
final class RememberPackageTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_the_package_is_stored_and_cleared(): void
    {
        $venue = VenueFactory::createOne(['status' => VenueStatus::Unpublished]);
        SubmissionFactory::createOne(['venue' => $venue]);
        $submissions = new SubmissionQuery($this->connection);

        $this->bus()->dispatch(new RememberPackage($venue->number(), Package::Premium));
        self::assertSame(Package::Premium, $submissions->find($venue->id())?->requestedPackage);
        self::assertSame('free', $this->connection->fetchOne('SELECT package FROM venues WHERE id = ?', [$venue->id()]));

        $this->bus()->dispatch(new RememberPackage($venue->number(), null));
        self::assertNull($this->connection->fetchOne('SELECT requested_package FROM portal_submissions WHERE venue_id = ?', [$venue->id()]));
    }

    public function test_a_claimed_location_gets_no_row(): void
    {
        $venue = VenueFactory::createOne();

        $this->bus()->dispatch(new RememberPackage($venue->number(), Package::Premium));

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM portal_submissions'));
    }

    #[TestWith(['free'])]
    #[TestWith(['gold'])]
    public function test_the_database_refuses_free_and_unknown_packages(string $package): void
    {
        $venue = VenueFactory::createOne();
        SubmissionFactory::createOne(['venue' => $venue]);

        try {
            $this->connection->executeStatement('UPDATE portal_submissions SET requested_package = ? WHERE venue_id = ?', [$package, $venue->id()]);
            self::fail('The statement should violate chk_portal_submissions_requested_package.');
        } catch (DriverException $exception) {
            self::assertStringContainsString('"chk_portal_submissions_requested_package"', $exception->getMessage());
        }
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
