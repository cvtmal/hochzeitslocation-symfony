<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Portal\Event\LocationManagerConfirmed;
use App\Portal\Event\PackageRequested;
use App\Portal\Event\PortalEvents;
use App\Venues\ValueObject\Package;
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

    private static function packageRequested(): PackageRequested
    {
        return new PackageRequested('request-1', 'Nora Meier', 'Schloss Seeblick', 'nora@example.ch', null, Package::Premium, 'Bitte ruft mich an.');
    }
}
