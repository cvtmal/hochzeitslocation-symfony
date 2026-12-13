<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues;

use App\Venues\Event\PaidPackageSet;
use App\Venues\Event\VenueEvents;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Log\Logger;

final class VenueEventsTest extends TestCase
{
    public function test_it_dispatches_the_venue_id_and_the_package(): void
    {
        $dispatcher = new EventDispatcher();
        $seen = [];
        $dispatcher->addListener(PaidPackageSet::class, static function (PaidPackageSet $event) use (&$seen): void {
            $seen[] = [$event->venueId, $event->package];
        });

        (new VenueEvents($dispatcher, new Logger(LogLevel::ERROR, 'php://memory')))->paidPackageSet('venue-1', Package::Standard);

        self::assertSame([['venue-1', Package::Standard]], $seen);
    }

    /**
     * The text the app's default logger writes, which is the message with its placeholders filled.
     */
    public function test_a_throwing_subscriber_is_logged_and_never_reaches_the_change(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(PaidPackageSet::class, static function (): never {
            throw new \RuntimeException('The CRM is down, anna@example.ch.');
        });
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);

        (new VenueEvents($dispatcher, new Logger(LogLevel::ERROR, $output)))->paidPackageSet('venue-1', Package::Premium);

        $line = (string) stream_get_contents($output, offset: 0);
        self::assertStringContainsString('[error] Venue venue-1: a PaidPackageSet subscriber failed (RuntimeException at '.__FILE__.':', $line);
        self::assertStringNotContainsString('anna', $line);
    }
}
