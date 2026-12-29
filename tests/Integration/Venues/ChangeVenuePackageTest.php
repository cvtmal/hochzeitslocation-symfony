<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\Exception\VenueNotFound;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Zenstruck\Foundry\Test\Factories;

/**
 * Package and award on their own (#65): the ranking moves, the import is locked out, venue and listings are purged
 * after the commit, and the same pair is silent. The answer is true only for a change to a paid package (G15).
 */
final class ChangeVenuePackageTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use RollsBackDatabase;

    public function test_package_and_award_change_with_their_trail(): void
    {
        self::getContainer()->set(ClockInterface::class, new MockClock('2026-11-01 10:00:00+01:00'));
        $venue = VenueFactory::createOne();
        self::assertSame(Package::Free, $venue->package());
        self::assertNull($this->stamp($venue->number()));
        $purger = $this->purger();
        $purger->onListings = function () use ($venue): void {
            self::assertSame(1, \count($this->auditRows($venue->number())), 'The purge runs once the command is done.');
        };

        $answer = $this->dispatch(new ChangeVenuePackage($venue->number(), Package::Standard, Award::Empfehlung));

        self::assertTrue($answer);
        $saved = $this->reload($venue);
        self::assertSame(Package::Standard, $saved->package());
        self::assertSame(Award::Empfehlung, $saved->award());
        self::assertSame(2, $saved->packageRank());
        self::assertSame('2026-11-01 09:00:00+00', $this->stamp($venue->number()));
        self::assertSame(
            [['command' => ChangeVenuePackage::class, 'changes' => ['award' => 'empfehlung', 'changed' => ['package', 'award', 'granted'], 'granted' => false, 'package' => 'standard']]],
            $this->auditRows($venue->number()),
        );
        self::assertSame([$venue->number()], $purger->venues);
        self::assertSame(1, $purger->listings);
    }

    /**
     * G15, D-016: the answer asks for an invoice task, so it is true when the package changed and the new one is paid.
     */
    #[DataProvider('changes')]
    public function test_the_answer_is_true_only_for_a_change_to_a_paid_package(Package $from, ?Award $had, Package $to, ?Award $gets, bool $expected): void
    {
        $venue = VenueFactory::new()->package($from)->award($had)->create();
        $purger = $this->purger();

        $answer = $this->dispatch(new ChangeVenuePackage($venue->number(), $to, $gets));

        self::assertSame($expected, $answer);
        $saved = $this->reload($venue);
        self::assertSame($to, $saved->package());
        self::assertSame($gets, $saved->award());
        self::assertSame([$venue->number()], $purger->venues);
        self::assertSame(1, $purger->listings);
    }

    /**
     * @return iterable<string, array{Package, ?Award, Package, ?Award, bool}>
     */
    public static function changes(): iterable
    {
        yield 'free to standard' => [Package::Free, null, Package::Standard, null, true];
        yield 'free to premium' => [Package::Free, null, Package::Premium, null, true];
        yield 'standard to premium' => [Package::Standard, null, Package::Premium, null, true];
        yield 'premium to standard' => [Package::Premium, null, Package::Standard, null, true];
        yield 'a paid package with a new award' => [Package::Free, null, Package::Premium, Award::BeliebteLocation, true];
        yield 'premium to free' => [Package::Premium, null, Package::Free, null, false];
        yield 'standard to free' => [Package::Standard, Award::Empfehlung, Package::Free, Award::Empfehlung, false];
        yield 'an award only, on a paid package' => [Package::Standard, null, Package::Standard, Award::Empfehlung, false];
        yield 'an award only, on a free venue' => [Package::Free, null, Package::Free, Award::BeliebteLocation, false];
        yield 'another award' => [Package::Premium, Award::Empfehlung, Package::Premium, Award::BeliebteLocation, false];
        yield 'the award taken away' => [Package::Premium, Award::Empfehlung, Package::Premium, null, false];
    }

    /**
     * Issue #23: a granted package is no sale, so it asks for no invoice; the same package bought later does.
     */
    #[DataProvider('grants')]
    public function test_a_granted_package_asks_for_no_invoice_and_becoming_bought_does(Package $from, bool $wasGranted, Package $to, bool $granted, bool $expected, bool $storedGranted): void
    {
        $venue = (Package::Free === $from ? VenueFactory::new() : ($wasGranted ? VenueFactory::new()->grantedPackage($from) : VenueFactory::new()->package($from)))->create();
        $purger = $this->purger();

        $answer = $this->dispatch(new ChangeVenuePackage($venue->number(), $to, null, $granted));

        self::assertSame($expected, $answer);
        $saved = $this->reload($venue);
        self::assertSame([$to, $storedGranted], [$saved->package(), $saved->packageGranted()]);
        self::assertSame($to->rank(), $saved->packageRank());
        self::assertSame([$venue->number()], $purger->venues);
        self::assertSame(1, $purger->listings);
        self::assertSame($storedGranted, $this->auditRows($venue->number())[0]['changes']['granted']);
    }

    /**
     * @return iterable<string, array{Package, bool, Package, bool, bool, bool}> from, was granted, to, granted, answer, stored flag
     */
    public static function grants(): iterable
    {
        yield 'free to granted premium' => [Package::Free, false, Package::Premium, true, false, true];
        yield 'granted premium to bought premium' => [Package::Premium, true, Package::Premium, false, true, false];
        yield 'granted premium to bought standard' => [Package::Premium, true, Package::Standard, false, true, false];
        yield 'bought premium to granted premium' => [Package::Premium, false, Package::Premium, true, false, true];
        yield 'granted premium to granted standard' => [Package::Premium, true, Package::Standard, true, false, true];
        yield 'granted premium back to free' => [Package::Premium, true, Package::Free, false, false, false];
        yield 'granted premium to free with the tick left' => [Package::Premium, true, Package::Free, true, false, false];
    }

    public function test_the_same_granted_package_changes_nothing_and_purges_nothing(): void
    {
        $venue = VenueFactory::new()->grantedPackage(Package::Premium)->create();
        $purger = $this->purger();

        $answer = $this->dispatch(new ChangeVenuePackage($venue->number(), Package::Premium, null, granted: true));

        self::assertFalse($answer);
        self::assertTrue($this->reload($venue)->packageGranted());
        self::assertNull($this->stamp($venue->number()));
        self::assertSame([], $purger->venues);
        self::assertSame(0, $purger->listings);
    }

    public function test_the_same_package_and_award_change_nothing_and_purge_nothing(): void
    {
        $venue = VenueFactory::new()->package(Package::Premium)->award(Award::Empfehlung)->create();
        $purger = $this->purger();

        $answer = $this->dispatch(new ChangeVenuePackage($venue->number(), Package::Premium, Award::Empfehlung));

        self::assertFalse($answer);
        self::assertNull($this->stamp($venue->number()));
        self::assertSame([], $purger->venues);
        self::assertSame(0, $purger->listings);
    }

    public function test_an_unknown_venue_is_a_domain_error(): void
    {
        try {
            $this->dispatch(new ChangeVenuePackage(999999, Package::Premium, null));
            self::fail('The command should have failed.');
        } catch (HandlerFailedException $failure) {
            self::assertNotSame([], $failure->getWrappedExceptions(VenueNotFound::class));
        }
    }

    private function stamp(int $number): ?string
    {
        $stamp = $this->connection->fetchOne("SELECT to_char(cms_edited_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS\"+00\"') FROM venues WHERE number = ?", [$number]);

        return false === $stamp ? null : (null === $stamp ? null : (string) $stamp);
    }
}
