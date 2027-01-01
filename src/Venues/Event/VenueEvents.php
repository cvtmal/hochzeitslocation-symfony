<?php

declare(strict_types=1);

namespace App\Venues\Event;

use App\Venues\ValueObject\Package;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Publishes `PaidPackageSet` so the CRM can subscribe without Venues knowing it. As with `InquiryEvents`, a handler
 * cannot run code after its own `doctrine_transaction` commit, so whoever dispatched `ChangeVenuePackage` calls this
 * when the handler answered true, except the activation of a won deal, whose invoice task exists since the win. Nothing a subscriber does may fail the change: everything is caught and logged.
 */
final readonly class VenueEvents
{
    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {
    }

    public function paidPackageSet(string $venueId, Package $package): void
    {
        try {
            $this->dispatcher->dispatch(new PaidPackageSet($venueId, $package));
        } catch (\Throwable $exception) {
            // The values go into placeholders: the default logger prints nothing else of the context.
            $this->logger->error('Venue {venue}: a PaidPackageSet subscriber failed ({exception_class} at {file}:{line}).', [
                'venue' => $venueId,
                'exception_class' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);
        }
    }
}
