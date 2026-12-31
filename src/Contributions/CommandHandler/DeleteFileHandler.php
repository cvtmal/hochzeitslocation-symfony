<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\DeleteFile;
use App\Contributions\Command\RemoveStoredFiles;
use App\Contributions\Exception\FileNotDeletable;
use App\Contributions\Exception\InvitationNotFound;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\StoredFileRepository;
use App\Contributions\Repository\SubmissionRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * The bytes go after the commit, so a rollback loses none.
 */
final class DeleteFileHandler implements CommandHandlerInterface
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
     * @throws FileNotDeletable
     */
    public function __invoke(DeleteFile $command): void
    {
        $invitation = $this->invitations->lock($command->invitationId);
        $file = $this->files->ofInvitation($invitation->id(), $command->fileId);
        if (null === $file?->completedAt() || null !== $file->deletedAt() || null === $this->submissions->ofLockedInvitation($invitation->id())?->submittedAt()) {
            throw FileNotDeletable::withId($command->fileId);
        }

        $file->markDeleted($this->clock->now());
        $this->commandBus->dispatch(new RemoveStoredFiles($invitation->id(), $file->storedName()), [new DispatchAfterCurrentBusStamp()]);
    }
}
