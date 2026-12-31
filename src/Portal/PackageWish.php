<?php

declare(strict_types=1);

namespace App\Portal;

use App\Cms\ReadModel\VenueEdit;
use App\Portal\Command\RememberPackage;
use App\Portal\Event\PackageRequested;
use App\Portal\Event\PortalEvents;
use App\Portal\Mailer\PortalMailer;
use App\Portal\ReadModel\PortalProfileQuery;
use App\Portal\ValueObject\PackageWishOutcome;
use App\Shared\Uid\EntityId;
use App\Venues\ValueObject\Package;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The package chosen in the entry flow (#104): a paid one sends the request of the price page once, and the location
 * keeps its package until staff change it. A claimed location has no submission to remember the wish in, so there the
 * limiter alone holds repeated requests back.
 */
final readonly class PackageWish
{
    public function __construct(
        private PortalProfileQuery $profiles,
        private PortalMailer $mailer,
        private PortalEvents $events,
        private MessageBusInterface $commandBus,
        private RateLimiterFactoryInterface $portalPackageRequestLimiter,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param Package|null $requested the wish remembered so far
     */
    public function request(VenueEdit $edit, ?Package $requested, Package $chosen, string $portalUserId): PackageWishOutcome
    {
        if ($chosen === $requested) {
            return PackageWishOutcome::NothingToSend;
        }
        if (!$chosen->isPaid() || $chosen === $edit->header->package) {
            $this->commandBus->dispatch(new RememberPackage($edit->number(), null));

            return PackageWishOutcome::NothingToSend;
        }
        if (!$this->portalPackageRequestLimiter->create($portalUserId)->consume()->isAccepted()) {
            return PackageWishOutcome::RateLimited;
        }

        $profile = $this->profiles->find($portalUserId) ?? throw new \LogicException('The signed-in manager has no profile.');
        $name = trim($profile->firstName.' '.$profile->lastName);
        $location = $edit->header->name;
        if (!$this->mailer->sendPackageRequestNotice($name, $location, $profile->email, $profile->phone, $chosen->trans($this->translator), null)) {
            return PackageWishOutcome::NotSent;
        }

        $this->commandBus->dispatch(new RememberPackage($edit->number(), $chosen));
        $this->events->packageRequested(new PackageRequested(
            EntityId::generate(),
            $name,
            $location,
            $profile->email,
            $profile->phone,
            $chosen,
            null,
            $edit->header->id,
        ));

        return PackageWishOutcome::Sent;
    }
}
