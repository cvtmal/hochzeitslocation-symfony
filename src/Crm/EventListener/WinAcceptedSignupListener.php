<?php

declare(strict_types=1);

namespace App\Crm\EventListener;

use App\Crm\Command\DraftSignupInvoice;
use App\Crm\Command\WinSelfSignup;
use App\Crm\SignupLocation;
use App\Portal\Event\LocationAccepted;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * An accepted entry with an order wins its deal and gets its invoice as a draft (#131), and nothing that goes wrong may
 * reach the accept: the Eintrag is online, the failure is logged. Two commands with a commit each, so that a draft that
 * fails leaves the won deal and its task «Rechnung stellen». The log names the class, never the message: a driver
 * message can quote an address.
 */
#[AsEventListener(event: LocationAccepted::class)]
final class WinAcceptedSignupListener
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
        private readonly SignupLocation $locations,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(LocationAccepted $event): void
    {
        if (null === $event->package || null === $event->amountRappen) {
            return;
        }

        try {
            $companyId = $this->locations->companyIdOf($event->venueId, $event->email);
            $dealId = $this->commandBus->dispatch(new WinSelfSignup($companyId, $event->venueId, $event->package, $event->amountRappen))->last(HandledStamp::class)?->getResult();
        } catch (\Throwable $failure) {
            $this->log($event->venueId, 'winning the deal', $failure);

            return;
        }
        if (!\is_string($dealId)) {
            return;
        }

        try {
            $this->commandBus->dispatch(new DraftSignupInvoice($dealId));
        } catch (\Throwable $failure) {
            $this->log($event->venueId, 'writing the draft invoice', $failure);
        }
    }

    private function log(string $venueId, string $step, \Throwable $failure): void
    {
        $exception = $failure instanceof HandlerFailedException ? (array_values($failure->getWrappedExceptions())[0] ?? $failure) : $failure;
        // The values go into placeholders: the default logger prints nothing else of the context.
        $this->logger->error('Venue {venue}: {step} failed ({exception_class} at {file}:{line}).', [
            'venue' => $venueId,
            'step' => $step,
            'exception_class' => $exception::class,
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]);
    }
}
