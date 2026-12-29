<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\GrantVenuePackage;
use App\Venues\Command\RevokeGrantedPackage;
use App\Venues\Exception\VenueNotFound;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Zenstruck\Foundry\Test\Factories;

/**
 * Issue #23: a package the owner gives. The grant never touches a bought package, writes no invoice task, leaves
 * the folder import open (no `cms_edited_at`) and purges the venue's page only; the revoke takes back granted
 * packages only. Both are audited.
 */
final class GrantVenuePackageTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use RollsBackDatabase;

    public function test_a_gratis_venue_gets_premium_as_a_granted_package(): void
    {
        $venue = VenueFactory::new()->award(Award::Empfehlung)->create();
        // A company and an active owner: a PaidPackageSet would write "Rechnung stellen" here.
        CompanyFactory::new()->withVenue($venue)->create(['owner' => AdminUserFactory::createOne()]);
        $purger = $this->purger();

        $answer = $this->dispatch(new GrantVenuePackage($venue->number(), Package::Premium));

        self::assertTrue($answer);
        self::assertSame(
            ['package' => 'premium', 'package_granted' => true, 'package_rank' => 1, 'award' => 'empfehlung', 'cms_edited_at' => null],
            $this->row($venue->number()),
        );
        self::assertSame(
            [['command' => GrantVenuePackage::class, 'changes' => ['changed' => ['package', 'granted'], 'granted' => true, 'package' => 'premium']]],
            $this->auditRows($venue->number()),
        );
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_tasks'));
        self::assertSame([$venue->number()], $purger->venues);
        self::assertSame(0, $purger->listings, 'The console command purges the listings once after its run.');
    }

    #[DataProvider('boughtPackages')]
    public function test_a_bought_package_is_never_touched(Package $bought): void
    {
        $venue = VenueFactory::new()->package($bought)->create();
        $purger = $this->purger();

        $answer = $this->dispatch(new GrantVenuePackage($venue->number(), Package::Premium));

        self::assertFalse($answer);
        self::assertSame(['package' => $bought->value, 'package_granted' => false], \array_slice($this->row($venue->number()), 0, 2));
        self::assertSame([], $purger->venues);
    }

    /**
     * @return iterable<string, array{Package}>
     */
    public static function boughtPackages(): iterable
    {
        yield 'standard' => [Package::Standard];
        yield 'premium' => [Package::Premium];
    }

    public function test_the_same_grant_again_changes_nothing(): void
    {
        $venue = VenueFactory::new()->grantedPackage(Package::Premium)->create();
        $purger = $this->purger();

        self::assertFalse($this->dispatch(new GrantVenuePackage($venue->number(), Package::Premium)));

        self::assertSame([], $purger->venues);
    }

    public function test_a_granted_package_can_be_granted_as_another_one(): void
    {
        $venue = VenueFactory::new()->grantedPackage(Package::Standard)->create();

        self::assertTrue($this->dispatch(new GrantVenuePackage($venue->number(), Package::Premium)));

        self::assertSame(['package' => 'premium', 'package_granted' => true], \array_slice($this->row($venue->number()), 0, 2));
    }

    public function test_gratis_cannot_be_granted(): void
    {
        $venue = VenueFactory::createOne();

        try {
            $this->dispatch(new GrantVenuePackage($venue->number(), Package::Free));
            self::fail('The command should have failed.');
        } catch (HandlerFailedException $failure) {
            self::assertNotSame([], $failure->getWrappedExceptions(\InvalidArgumentException::class));
        }
    }

    public function test_revoke_takes_a_granted_package_back_and_keeps_the_award(): void
    {
        $venue = VenueFactory::new()->grantedPackage(Package::Premium)->award(Award::BeliebteLocation)->create();
        $purger = $this->purger();

        $answer = $this->dispatch(new RevokeGrantedPackage($venue->number()));

        self::assertTrue($answer);
        self::assertSame(
            ['package' => 'free', 'package_granted' => false, 'package_rank' => 3, 'award' => 'beliebte_location', 'cms_edited_at' => null],
            $this->row($venue->number()),
        );
        self::assertSame(
            [['command' => RevokeGrantedPackage::class, 'changes' => ['changed' => ['package', 'granted'], 'granted' => false, 'package' => 'free']]],
            $this->auditRows($venue->number()),
        );
        self::assertSame([$venue->number()], $purger->venues);
        self::assertSame(0, $purger->listings);
    }

    #[DataProvider('notGranted')]
    public function test_revoke_leaves_a_package_that_is_not_granted(Package $package): void
    {
        $venue = VenueFactory::new()->package($package)->create();
        $purger = $this->purger();

        self::assertFalse($this->dispatch(new RevokeGrantedPackage($venue->number())));

        self::assertSame(['package' => $package->value, 'package_granted' => false], \array_slice($this->row($venue->number()), 0, 2));
        self::assertSame([], $purger->venues);
    }

    /**
     * @return iterable<string, array{Package}>
     */
    public static function notGranted(): iterable
    {
        yield 'free' => [Package::Free];
        yield 'bought standard' => [Package::Standard];
        yield 'bought premium' => [Package::Premium];
    }

    public function test_an_unknown_venue_is_a_domain_error(): void
    {
        foreach ([new GrantVenuePackage(999999, Package::Premium), new RevokeGrantedPackage(999999)] as $command) {
            try {
                $this->dispatch($command);
                self::fail('The command should have failed.');
            } catch (HandlerFailedException $failure) {
                self::assertNotSame([], $failure->getWrappedExceptions(VenueNotFound::class));
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $number): array
    {
        $row = $this->connection->fetchAssociative('SELECT package, package_granted, package_rank, award, cms_edited_at FROM venues WHERE number = ?', [$number]);
        self::assertIsArray($row);

        return $row;
    }
}
