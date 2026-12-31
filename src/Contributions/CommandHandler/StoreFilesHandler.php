<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\RemoveStoredFiles;
use App\Contributions\Command\StoreFiles;
use App\Contributions\Entity\StoredFile;
use App\Contributions\Exception\InvitationNotFound;
use App\Contributions\Exception\SubmissionClosed;
use App\Contributions\Exception\UploadLimitReached;
use App\Contributions\FileStore;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\StoredFileRepository;
use App\Contributions\Repository\SubmissionRepository;
use App\Contributions\ValueObject\FileKind;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Uid\EntityId;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

final class StoreFilesHandler implements CommandHandlerInterface
{
    /** R-98. */
    public const int MAX_PHOTOS = 30;
    public const int MAX_BYTES = 12_000_000_000;

    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly SubmissionRepository $submissions,
        private readonly StoredFileRepository $files,
        private readonly FileStore $store,
        private readonly ClockInterface $clock,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    /**
     * The lock comes first, so that two devices of one person count correctly.
     *
     * @throws InvitationNotFound
     * @throws SubmissionClosed
     * @throws UploadLimitReached before anything is written
     */
    public function __invoke(StoreFiles $command): void
    {
        $invitation = $this->invitations->lock($command->invitationId);
        if (null !== $this->submissions->ofLockedInvitation($invitation->id())?->submittedAt()) {
            throw SubmissionClosed::forInvitation($invitation->id());
        }
        $this->checkLimits($command);

        $replaced = FileKind::AuthorPhoto === $command->kind ? $this->files->ofKind($invitation->id(), $command->kind) : [];
        $now = $this->clock->now();
        $written = [];
        try {
            foreach ($command->files as $file) {
                $id = EntityId::generate();
                $written[] = $storedName = $id.'.'.FileStore::EXTENSIONS[$file->mimeType];
                $this->store->put($invitation->id(), $storedName, $file->path, $file->mimeType);
                $this->files->save(StoredFile::create($id, $invitation, $command->kind, $file->originalName, $storedName, $file->size, $file->mimeType, $now));
            }
        } catch (\Throwable $failure) {
            foreach ($written as $storedName) {
                $this->store->remove($invitation->id(), $storedName);
            }

            throw $failure;
        }

        foreach ($replaced as $old) {
            $this->files->remove($old);
            $this->commandBus->dispatch(new RemoveStoredFiles($invitation->id(), $old->storedName()), [new DispatchAfterCurrentBusStamp()]);
        }
        $invitation->recordActivity($now);
    }

    private function checkLimits(StoreFiles $command): void
    {
        $usage = $this->files->usage($command->invitationId);
        if (FileKind::Photo === $command->kind && $usage['photos'] + \count($command->files) > self::MAX_PHOTOS) {
            throw UploadLimitReached::tooManyPhotos();
        }
        if ($usage['bytes'] + array_sum(array_column($command->files, 'size')) > self::MAX_BYTES) {
            throw UploadLimitReached::tooLarge();
        }
    }
}
