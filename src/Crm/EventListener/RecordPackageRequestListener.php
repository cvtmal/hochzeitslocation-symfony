<?php

declare(strict_types=1);

namespace App\Crm\EventListener;

use App\Crm\Command\CreateCompany;
use App\Crm\Command\CreateCompanyForVenue;
use App\Crm\Command\RecordPackageRequest;
use App\Crm\ReadModel\PackageRequestLocationQuery;
use App\Crm\ValueObject\ContactEmail;
use App\Portal\Event\PackageRequested;
use App\Shared\Uid\EntityId;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * A package request from the price page reaches the CRM here (#67 D10), and nothing that goes wrong may reach the
 * person who sent it: the request stands, the failure is logged, with no retry. The Location is the one that already
 * knows the address, else a new one from the one Eintrag that answers inquiries under it, else a new one by hand with
 * the name the person typed. The lookups come first because a company command leaves an audit row even when it changes
 * nothing (P1). The log names the class, never the message: a driver message can quote an address.
 */
#[AsEventListener(event: PackageRequested::class)]
final class RecordPackageRequestListener
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
        private readonly PackageRequestLocationQuery $locations,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(PackageRequested $event): void
    {
        try {
            $companyId = $this->locations->companyIdByEmail($event->email);
            if (null === $companyId) {
                $companyId = EntityId::generate();
                $venueId = $this->locations->unlinkedVenueIdByInquiryEmail($event->email);
                $this->commandBus->dispatch(null === $venueId
                    ? new CreateCompany($companyId, $event->location, phone: $event->phone, email: ContactEmail::normalise($event->email))
                    : new CreateCompanyForVenue($venueId, $companyId));
            }

            // The request id is the entry's id (P3), so a request has at most one entry.
            $this->commandBus->dispatch(new RecordPackageRequest(
                $event->requestId,
                EntityId::generate(),
                $companyId,
                $event->package,
                $event->name,
                $event->location,
                $event->email,
                $event->phone,
                $event->message,
            ));
        } catch (\Throwable $failure) {
            $exception = $failure instanceof HandlerFailedException ? (array_values($failure->getWrappedExceptions())[0] ?? $failure) : $failure;
            // The values go into placeholders: the default logger prints nothing else of the context.
            $this->logger->error('Package request {request}: writing it to the CRM failed ({exception_class} at {file}:{line}).', [
                'request' => $event->requestId,
                'exception_class' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);
        }
    }
}
