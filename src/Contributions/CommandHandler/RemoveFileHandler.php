<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\RemoveFile;
use App\Contributions\Command\RemoveStoredFiles;
use App\Contributions\Exception\InvitationNotFound;
use App\Contributions\Exception\SubmissionClosed;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\StoredFileRepository;
use App\Contributions\Repository\SubmissionRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

final class RemoveFileHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly SubmissionRepository $submissions,
        private readonly StoredFileRepository $files,
        private readonly ClockInterface $clock,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    /**
     * @throws InvitationNotFound
     * @throws SubmissionClosed
     */
    public function __invoke(RemoveFile $command): void
    {
        $invitation = $this->invitations->lock($command->invitationId);
        if (null !== $this->submissions->ofLockedInvitation($invitation->id())?->submittedAt()) {
            throw SubmissionClosed::forInvitation($invitation->id());
        }

        $file = $this->files->ofInvitation($invitation->id(), $command->fileId);
        if (null === $file) {
            // A second tap on «Entfernen»: the file is gone, which is what the person wants.
            return;
        }

        $this->files->remove($file);
        $invitation->recordActivity($this->clock->now());
        $this->commandBus->dispatch(new RemoveStoredFiles($invitation->id(), $file->storedName()), [new DispatchAfterCurrentBusStamp()]);
    }
}
