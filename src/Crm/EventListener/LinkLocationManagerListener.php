<?php

declare(strict_types=1);

namespace App\Crm\EventListener;

use App\Crm\Command\LinkLocationManager;
use App\Crm\Command\RecordSelfSignup;
use App\Crm\SignupLocation;
use App\Portal\Event\LocationManagerConfirmed;
use App\Portal\Event\LocationSubmitted;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * A confirmed manager, or one who submitted a new location, reaches the CRM here, and nothing that goes wrong may reach
 * the approve or the submit (POR-7): what they did stands, the failure is logged. An order that came with the submit
 * (#131) is written even if linking the person failed. The log names the class, never the
 * message: a driver message can quote an address.
 */
#[AsEventListener(event: LocationManagerConfirmed::class)]
#[AsEventListener(event: LocationSubmitted::class, method: 'onLocationSubmitted')]
final class LinkLocationManagerListener
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
        private readonly SignupLocation $locations,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(LocationManagerConfirmed $event): void
    {
        $this->link($event->venueId, $event->venueName, $event->email, $event->firstName, $event->lastName, $event->phone, 'activity.location_manager');
    }

    public function onLocationSubmitted(LocationSubmitted $event): void
    {
        $this->link($event->venueId, $event->venueName, $event->email, $event->firstName, $event->lastName, $event->phone, 'activity.location_submitted');

        if (null === $event->package || null === $event->amountRappen) {
            return;
        }
        try {
            $companyId = $this->locations->companyIdOf($event->venueId, $event->email);
            $this->commandBus->dispatch(new RecordSelfSignup($companyId, $event->venueId, $event->package, $event->amountRappen, true));
        } catch (\Throwable $failure) {
            $this->log($event->venueId, 'writing the order to the CRM', $failure);
        }
    }

    private function link(string $venueId, string $venueName, string $email, string $firstName, string $lastName, ?string $phone, string $activityKey): void
    {
        try {
            $this->locations->companyIdOf($venueId, $email);
            $this->commandBus->dispatch(new LinkLocationManager($venueId, $venueName, $email, $firstName, $lastName, $phone, $activityKey));
        } catch (\Throwable $failure) {
            $this->log($venueId, 'linking the location manager to the CRM', $failure);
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
