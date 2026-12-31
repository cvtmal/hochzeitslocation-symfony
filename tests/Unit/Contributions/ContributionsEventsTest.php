<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contributions;

use App\Contributions\Event\ContributionsEvents;
use App\Contributions\Event\InvitationStateChanged;
use App\Contributions\ValueObject\InvitationState;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\Log\Logger;

final class ContributionsEventsTest extends TestCase
{
    public function test_a_state_change_is_dispatched_once(): void
    {
        $received = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(InvitationStateChanged::class, static function (InvitationStateChanged $event) use (&$received): void {
            $received[] = $event;
        });
        $event = new InvitationStateChanged('invitation-1', InvitationState::Opened);

        (new ContributionsEvents($dispatcher, new NullLogger()))->invitationStateChanged($event);

        self::assertSame([$event], $received);
    }

    public function test_a_throwing_subscriber_is_logged_and_stops_nothing(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(InvitationStateChanged::class, static function (): never {
            throw new \RuntimeException('Down for anna@example.ch.');
        });
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);

        (new ContributionsEvents($dispatcher, new Logger(LogLevel::ERROR, $output)))->invitationStateChanged(
            new InvitationStateChanged('invitation-1', InvitationState::Opened),
        );

        $line = (string) stream_get_contents($output, offset: 0);
        self::assertStringContainsString('[error] Invitation invitation-1: an InvitationStateChanged subscriber failed (RuntimeException at '.__FILE__.':', $line);
        self::assertStringNotContainsString('anna', $line);
    }
}
