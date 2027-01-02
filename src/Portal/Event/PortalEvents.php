<?php

declare(strict_types=1);

namespace App\Portal\Event;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Publishes Portal's events so the CRM can subscribe without Portal knowing it. As with `InquiryEvents`, a handler
 * cannot run code after its own `doctrine_transaction` commit, so the controller calls this after the dispatch. Nothing
 * a subscriber does may fail the request: everything is caught and logged, and the catch is per dispatch, so a throwing
 * subscriber does stop later subscribers of the same event.
 */
final readonly class PortalEvents
{
    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {
    }

    public function managerConfirmed(LocationManagerConfirmed $event): void
    {
        $this->publish($event, 'Venue {venue}: a LocationManagerConfirmed', ['venue' => $event->venueId]);
    }

    public function locationSubmitted(LocationSubmitted $event): void
    {
        $this->publish($event, 'Venue {venue}: a LocationSubmitted', ['venue' => $event->venueId]);
    }

    public function locationAccepted(LocationAccepted $event): void
    {
        $this->publish($event, 'Venue {venue}: a LocationAccepted', ['venue' => $event->venueId]);
    }

    public function packageRequested(PackageRequested $event): void
    {
        $this->publish($event, 'Package request {request}: a PackageRequested', ['request' => $event->requestId]);
    }

    public function packageWithdrawn(PackageWithdrawn $event): void
    {
        $this->publish($event, 'Venue {venue}: a PackageWithdrawn', ['venue' => $event->venueId]);
    }

    /**
     * @param array<string, string> $context
     */
    private function publish(object $event, string $subject, array $context): void
    {
        try {
            $this->dispatcher->dispatch($event);
        } catch (\Throwable $exception) {
            // The values go into placeholders: the default logger prints nothing else of the context.
            $this->logger->error($subject.' subscriber failed ({exception_class} at {file}:{line}).', $context + [
                'exception_class' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);
        }
    }
}
