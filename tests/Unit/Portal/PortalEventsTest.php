<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Portal\Event\LocationAccepted;
use App\Portal\Event\LocationManagerConfirmed;
use App\Portal\Event\LocationSubmitted;
use App\Portal\Event\PackageRequested;
use App\Portal\Event\PackageWithdrawn;
use App\Portal\Event\PortalEvents;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Log\Logger;

final class PortalEventsTest extends TestCase
{
    /**
     * The text the app's default logger writes, which is the message with its placeholders filled.
     */
    public function test_a_throwing_subscriber_is_logged_and_stops_nothing(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(LocationManagerConfirmed::class, static function (): never {
            throw new \RuntimeException('The CRM is down, nora@example.ch.');
        });
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);

        (new PortalEvents($dispatcher, new Logger(LogLevel::ERROR, $output)))->managerConfirmed(
            new LocationManagerConfirmed('venue-1', 'Schloss Seeblick', 'nora@example.ch', 'Nora', 'Meier', null),
        );

        $line = (string) stream_get_contents($output, offset: 0);
        self::assertStringContainsString('[error] Venue venue-1: a LocationManagerConfirmed subscriber failed (RuntimeException at '.__FILE__.':', $line);
        self::assertStringNotContainsString('nora', $line);
    }

    public function test_a_package_request_is_dispatched_once(): void
    {
        $received = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(PackageRequested::class, static function (PackageRequested $event) use (&$received): void {
            $received[] = $event;
        });
        $event = self::packageRequested();

        (new PortalEvents($dispatcher, new NullLogger()))->packageRequested($event);

        self::assertSame([$event], $received);
    }

    public function test_a_throwing_package_request_subscriber_never_escapes_and_logs_no_message(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(PackageRequested::class, static function (): never {
            throw new \RuntimeException('The CRM is down, nora@example.ch.');
        });
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);

        (new PortalEvents($dispatcher, new Logger(LogLevel::ERROR, $output)))->packageRequested(self::packageRequested());

        $line = (string) stream_get_contents($output, offset: 0);
        self::assertStringContainsString('[error] Package request request-1: a PackageRequested subscriber failed (RuntimeException at '.__FILE__.':', $line);
        self::assertStringNotContainsString('nora', $line);
        self::assertStringNotContainsString('Seeblick', $line);
        self::assertStringNotContainsString('Bitte ruft', $line);
    }

    /**
     * @return iterable<string, array{object, \Closure(PortalEvents): void}>
     */
    public static function venueEvents(): iterable
    {
        $submitted = new LocationSubmitted('venue-1', 'Schloss Seeblick', 'nora@example.ch', 'Nora', 'Meier', null, Package::Premium, 32500);
        yield 'LocationSubmitted' => [$submitted, static fn (PortalEvents $events) => $events->locationSubmitted($submitted)];
        $accepted = new LocationAccepted('venue-1', 'nora@example.ch', Package::Premium, 32500);
        yield 'LocationAccepted' => [$accepted, static fn (PortalEvents $events) => $events->locationAccepted($accepted)];
        $withdrawn = new PackageWithdrawn('venue-1');
        yield 'PackageWithdrawn' => [$withdrawn, static fn (PortalEvents $events) => $events->packageWithdrawn($withdrawn)];
    }

    /**
     * @param \Closure(PortalEvents): void $publish
     */
    #[DataProvider('venueEvents')]
    public function test_an_event_of_a_venue_is_dispatched_once_and_its_failure_is_logged(object $event, \Closure $publish): void
    {
        $received = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener($event::class, static function (object $event) use (&$received): never {
            $received[] = $event;

            throw new \RuntimeException('The CRM is down, nora@example.ch.');
        });
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);

        $publish(new PortalEvents($dispatcher, new Logger(LogLevel::ERROR, $output)));

        self::assertSame([$event], $received);
        $line = (string) stream_get_contents($output, offset: 0);
        self::assertStringContainsString('[error] Venue venue-1: a '.(new \ReflectionClass($event))->getShortName().' subscriber failed (RuntimeException at '.__FILE__.':', $line);
        self::assertStringNotContainsString('nora', $line);
    }

    private static function packageRequested(): PackageRequested
    {
        return new PackageRequested('request-1', 'Nora Meier', 'Schloss Seeblick', 'nora@example.ch', null, Package::Premium, 'Bitte ruft mich an.');
    }
}
