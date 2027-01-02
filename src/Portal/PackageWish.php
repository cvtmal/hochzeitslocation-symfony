<?php

declare(strict_types=1);

namespace App\Portal;

use App\Cms\ReadModel\VenueEdit;
use App\Portal\Command\RememberPackage;
use App\Portal\Event\PackageRequested;
use App\Portal\Event\PackageWithdrawn;
use App\Portal\Event\PortalEvents;
use App\Portal\ReadModel\PortalProfileQuery;
use App\Portal\ReadModel\SubmissionQuery;
use App\Portal\ReadModel\SubmissionState;
use App\Portal\ValueObject\EntryScreen;
use App\Portal\ValueObject\PackageOrder;
use App\Portal\ValueObject\PackageWishOutcome;
use App\Portal\ValueObject\SubmissionStatus;
use App\Shared\Uid\EntityId;
use App\Venues\ValueObject\Package;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * The package chosen in the entry flow (#104, #131). A paid one is remembered until the Übersicht orders it, and the
 * CRM hears of it at once, so that an entry that stops later is not lost; the location keeps its package until staff
 * change it. A claimed location has no submission to remember the wish in, so there the limiter alone holds repeated
 * requests back.
 */
final readonly class PackageWish
{
    public function __construct(
        private PortalProfileQuery $profiles,
        private SubmissionQuery $submissions,
        private PortalEvents $events,
        private MessageBusInterface $commandBus,
        private RateLimiterFactoryInterface $portalPackageRequestLimiter,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The package the screen opens with: the wish, or the location's own once the screen was answered or a package is
     * paid, or the one of the sign-up link. Null asks for a choice, so that nobody gets Gratis without having seen it.
     */
    public function selected(VenueEdit $edit, ?SubmissionState $state, string $portalUserId): ?Package
    {
        if (null !== $state?->requestedPackage) {
            return $state->requestedPackage;
        }

        $answered = (null !== $state && SubmissionStatus::Draft !== $state->status)
            || true === $this->submissions->currentScreen($edit->header->id)?->isAfter(EntryScreen::Package);

        return $answered || $edit->header->package->isPaid()
            ? $edit->header->package
            : $this->profiles->find($portalUserId)?->signupPackage;
    }

    public function request(VenueEdit $edit, ?SubmissionState $state, Package $chosen, string $portalUserId): PackageWishOutcome
    {
        $requested = $state?->requestedPackage;
        $wish = $chosen->isPaid() && $chosen !== $edit->header->package ? $chosen : null;
        if (\in_array($requested, [$chosen, $wish], true)) {
            return PackageWishOutcome::NothingToSend;
        }
        // Accepting takes the wish for the order, so it must not change after the order was sent.
        if (SubmissionStatus::Submitted === $state?->status) {
            return PackageWishOutcome::InReview;
        }
        if (null === $wish) {
            $this->commandBus->dispatch(new RememberPackage($edit->number(), null));
            $this->events->packageWithdrawn(new PackageWithdrawn($edit->header->id));

            return PackageWishOutcome::NothingToSend;
        }
        if (!$this->portalPackageRequestLimiter->create($portalUserId)->consume()->isAccepted()) {
            return PackageWishOutcome::RateLimited;
        }

        $profile = $this->profiles->find($portalUserId) ?? throw new \LogicException('The signed-in manager has no profile.');
        $this->commandBus->dispatch(new RememberPackage($edit->number(), $wish));
        $this->events->packageRequested(new PackageRequested(
            EntityId::generate(),
            trim($profile->firstName.' '.$profile->lastName),
            $edit->header->name,
            $profile->email,
            $profile->phone,
            $wish,
            null,
            $edit->header->id,
            PackageOrder::of($wish, $state?->firstSubmittedAt, $this->clock->now())->amountRappen,
        ));

        return PackageWishOutcome::Sent;
    }
}
