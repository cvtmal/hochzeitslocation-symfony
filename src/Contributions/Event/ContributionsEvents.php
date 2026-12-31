<?php

declare(strict_types=1);

namespace App\Contributions\Event;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Publishes `InvitationStateChanged`. As with `PortalEvents`, a controller calls it after the bus returned, so a
 * subscriber sees committed data, and nothing a subscriber does may fail the request: everything is caught and
 * logged. It also fires on creation, with `Open`, because the topic of an invitation follows it (#99).
 */
final readonly class ContributionsEvents
{
    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
    ) {
    }

    public function invitationStateChanged(InvitationStateChanged $event): void
    {
        try {
            $this->dispatcher->dispatch($event);
        } catch (\Throwable $exception) {
            // The values go into placeholders: the default logger prints nothing else of the context.
            $this->logger->error('Invitation {invitation}: an InvitationStateChanged subscriber failed ({exception_class} at {file}:{line}).', [
                'invitation' => $event->invitationId,
                'exception_class' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);
        }
    }
}
