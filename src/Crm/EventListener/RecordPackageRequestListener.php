<?php

declare(strict_types=1);

namespace App\Crm\EventListener;

use App\Crm\Command\CreateCompany;
use App\Crm\Command\CreateCompanyForVenue;
use App\Crm\Command\NoteSignupWithdrawn;
use App\Crm\Command\RecordPackageRequest;
use App\Crm\Command\RecordSelfSignup;
use App\Crm\ReadModel\PackageRequestLocationQuery;
use App\Crm\ReadModel\SignupDealQuery;
use App\Crm\SignupLocation;
use App\Crm\ValueObject\ContactEmail;
use App\Portal\Event\PackageRequested;
use App\Portal\Event\PackageWithdrawn;
use App\Shared\Uid\EntityId;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * A package request from the price page or the entry flow reaches the CRM here (#67 D10, #104), and nothing that goes
 * wrong may reach the person who sent it: the request stands, the failure is logged, with no retry. From
 * the entry flow it goes on the venue's deal (#131), which takes the place of the task. Only a venue whose deal is
 * already won with another package gets the task as well: that deal stays as it is, so nothing else would show the
 * request. Without a venue it is the one that already knows the address, else a new one from the one
 * Eintrag that answers inquiries under it, else a new one by hand with the name the person typed. The lookups come
 * first because a company command leaves an audit row even when it changes nothing (P1). The log names the class,
 * never the message: a driver message can quote an address.
 */
#[AsEventListener(event: PackageRequested::class)]
#[AsEventListener(event: PackageWithdrawn::class, method: 'onWithdrawn')]
final class RecordPackageRequestListener
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
        private readonly PackageRequestLocationQuery $locations,
        private readonly SignupLocation $signupLocations,
        private readonly SignupDealQuery $signups,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(PackageRequested $event): void
    {
        try {
            if (null !== $event->venueId) {
                $companyId = $this->signupLocations->companyIdOf($event->venueId, $event->email);
                $won = null === $this->signups->openDealId($event->venueId) ? $this->signups->wonDeal($event->venueId) : null;
                if (null !== $event->amountRappen && null === $won) {
                    $this->commandBus->dispatch(new RecordSelfSignup($companyId, $event->venueId, $event->package, $event->amountRappen, false));

                    return;
                }
                if (null !== $won && $won['package'] === $event->package) {
                    return;
                }
            } else {
                $companyId = $this->locations->companyIdByEmail($event->email);
            }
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
            $this->log('Package request', $event->requestId, $failure);
        }
    }

    public function onWithdrawn(PackageWithdrawn $event): void
    {
        try {
            $this->commandBus->dispatch(new NoteSignupWithdrawn($event->venueId));
        } catch (\Throwable $failure) {
            $this->log('Withdrawn package of venue', $event->venueId, $failure);
        }
    }

    private function log(string $what, string $id, \Throwable $failure): void
    {
        $exception = $failure instanceof HandlerFailedException ? (array_values($failure->getWrappedExceptions())[0] ?? $failure) : $failure;
        // The values go into placeholders: the default logger prints nothing else of the context.
        $this->logger->error('{what} {id}: writing it to the CRM failed ({exception_class} at {file}:{line}).', [
            'what' => $what,
            'id' => $id,
            'exception_class' => $exception::class,
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]);
    }
}
