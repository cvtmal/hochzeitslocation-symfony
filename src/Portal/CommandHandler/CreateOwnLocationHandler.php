<?php

declare(strict_types=1);

namespace App\Portal\CommandHandler;

use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditQuery;
use App\Portal\Command\CreateOwnLocation;
use App\Portal\Entity\PortalVenueAccess;
use App\Portal\Entity\Submission;
use App\Portal\Exception\EntryDraftNotFound;
use App\Portal\Exception\TooManyUnfinishedLocations;
use App\Portal\Repository\EntryDraftRepository;
use App\Portal\Repository\PortalUserRepository;
use App\Portal\Repository\SubmissionRepository;
use App\Portal\ValueObject\EntryScreen;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenueCapacity;
use App\Venues\Command\ChangeVenueTerms;
use App\Venues\Command\ChangeVenueWeddingFacts;
use App\Venues\Command\CreateVenue;
use App\Venues\Command\RelocateVenue;
use App\Venues\Entity\Venue;
use App\Venues\Exception\VenueNotFound;
use App\Venues\Exception\VenueRuleViolation;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Nests `CreateVenue`, `RelocateVenue` and, for the answers given, the commands of the other cards in this command's
 * transaction, so a refused town leaves no venue behind and keeps the entry draft. The draft is locked first: the
 * second of two clicks finds none.
 *
 * A nested failure arrives as a wrapped failure inside the one this handler's own dispatch would raise, and
 * `VenueRuleViolation::unwrap()` looks one level deep. Rethrowing it here keeps the rule at depth 1, where the
 * controller finds it. The stale token is read from the database before every nested command: `updated_at` is TIMESTAMP(0), so the entity can
 * hold a second the database rounded away.
 */
final class CreateOwnLocationHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly SubmissionRepository $submissions,
        private readonly EntryDraftRepository $drafts,
        private readonly PortalUserRepository $users,
        private readonly VenueEditQuery $edits,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return int the new location's number
     */
    public function __invoke(CreateOwnLocation $command): int
    {
        $draft = null;
        if (null !== $command->draftId) {
            $draft = $this->drafts->lock($command->draftId, $command->portalUserId) ?? throw EntryDraftNotFound::forId($command->draftId);
        }

        if ($this->submissions->countUnfinished($command->portalUserId, $command->draftId) >= CreateOwnLocation::MAX_UNFINISHED) {
            throw TooManyUnfinishedLocations::forLimit(CreateOwnLocation::MAX_UNFINISHED);
        }

        try {
            $number = (int) $this->commandBus->dispatch(new CreateVenue($command->name, $command->capacityMax))->last(HandledStamp::class)?->getResult();
            $this->relocate($number, $command);
            $this->changeTerms($number, $command);
            $this->changeCapacity($number, $command);
            $this->changeUsage($number, $command);
        } catch (HandlerFailedException $failure) {
            throw VenueRuleViolation::unwrap($failure);
        }

        $now = $this->clock->now();
        $venue = $this->em->getReference(Venue::class, $this->edit($number)->header->id) ?? throw VenueNotFound::forNumber($number);
        $access = new PortalVenueAccess($this->users->get($command->portalUserId), $venue, $now);
        $access->confirm($now);
        $this->em->persist($access);
        $submission = new Submission($venue, $now);
        // Somebody who stops here is asked for the package when the entry goes on.
        $submission->rememberScreen(EntryScreen::Package);
        $this->em->persist($submission);
        if (null !== $draft) {
            $this->em->remove($draft);
        }
        $this->em->flush();

        return $number;
    }

    /**
     * With a street the geocoder is asked, and the town's centre is its fallback.
     */
    private function relocate(int $number, CreateOwnLocation $command): void
    {
        $this->commandBus->dispatch(new RelocateVenue(
            $number,
            $this->edit($number)->loadedAt,
            null === $command->street ? ['town'] : ['town', 'street'],
            $command->town,
            $command->cantonCode,
            $command->street,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            [],
            useTownCentre: null === $command->street,
        ));
    }

    private function changeTerms(int $number, CreateOwnLocation $command): void
    {
        $changed = [
            ...(null === $command->mainKind ? [] : ['mainKind']),
            ...(null === $command->setting ? [] : ['mainSetting', 'terms.setting']),
        ];
        if ([] === $changed) {
            return;
        }

        $this->commandBus->dispatch(new ChangeVenueTerms(
            $number,
            $this->edit($number)->loadedAt,
            $changed,
            null === $command->setting ? [] : ['setting' => [$command->setting]],
            ['setting' => $command->setting],
            $command->mainKind,
            false,
        ));
    }

    private function changeCapacity(int $number, CreateOwnLocation $command): void
    {
        $changed = array_keys(array_filter([
            'capacityMin' => $command->capacityMin,
            'capacityIdealMin' => $command->capacityIdealMin,
            'capacityIdealMax' => $command->capacityIdealMax,
        ], static fn (?int $guests): bool => null !== $guests));
        if ([] === $changed) {
            return;
        }

        $this->commandBus->dispatch(new ChangeVenueCapacity(
            $number,
            $this->edit($number)->loadedAt,
            $changed,
            $command->capacityMin,
            $command->capacityIdealMin,
            $command->capacityIdealMax,
            $command->capacityMax,
        ));
    }

    private function changeUsage(int $number, CreateOwnLocation $command): void
    {
        if (null === $command->usage) {
            return;
        }

        $this->commandBus->dispatch(new ChangeVenueWeddingFacts(
            $number,
            $this->edit($number)->loadedAt,
            ['usage'],
            capacityStanding: null,
            party: null,
            hasCurfew: null,
            curfewAt: null,
            texts: [],
            terms: ['usage' => [$command->usage]],
            curfewExtendable: null,
            hotelNearbyKm: null,
            catering: null,
            corkageRappen: null,
            overnightRooms: null,
            parkingSpaces: null,
            parkingFree: null,
        ));
    }

    private function edit(int $number): VenueEdit
    {
        return $this->edits->find($number) ?? throw VenueNotFound::forNumber($number);
    }
}
