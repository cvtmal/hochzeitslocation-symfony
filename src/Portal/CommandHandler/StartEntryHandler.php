<?php

declare(strict_types=1);

namespace App\Portal\CommandHandler;

use App\Portal\Command\CreateOwnLocation;
use App\Portal\Command\StartEntry;
use App\Portal\Entity\EntryDraft;
use App\Portal\Exception\TooManyUnfinishedLocations;
use App\Portal\Repository\EntryDraftRepository;
use App\Portal\Repository\PortalUserRepository;
use App\Portal\Repository\SubmissionRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * An empty draft is taken up again, so opening the flow and leaving it does not use up the manager's entries.
 */
final class StartEntryHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly EntryDraftRepository $drafts,
        private readonly SubmissionRepository $submissions,
        private readonly PortalUserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return string the draft's id
     */
    public function __invoke(StartEntry $command): string
    {
        $empty = $this->drafts->emptyOf($command->portalUserId);
        if (null !== $empty) {
            return $empty->id();
        }

        if ($this->submissions->countUnfinished($command->portalUserId) >= CreateOwnLocation::MAX_UNFINISHED) {
            throw TooManyUnfinishedLocations::forLimit(CreateOwnLocation::MAX_UNFINISHED);
        }

        $draft = new EntryDraft($this->users->get($command->portalUserId), $this->clock->now());
        $this->em->persist($draft);

        return $draft->id();
    }
}
