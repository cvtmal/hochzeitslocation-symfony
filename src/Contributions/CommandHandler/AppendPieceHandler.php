<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\AppendPiece;
use App\Contributions\Exception\InvitationNotFound;
use App\Contributions\Exception\SubmissionClosed;
use App\Contributions\Exception\UploadLimitReached;
use App\Contributions\Exception\VideoNotFound;
use App\Contributions\FileStore;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\StoredFileRepository;
use App\Contributions\Repository\SubmissionRepository;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\UploadProgress;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class AppendPieceHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly SubmissionRepository $submissions,
        private readonly StoredFileRepository $files,
        private readonly FileStore $store,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * A piece that does not start where the last one ended changes nothing: the answer says where to go on.
     *
     * @throws InvitationNotFound
     * @throws SubmissionClosed
     * @throws VideoNotFound
     * @throws UploadLimitReached when the first piece is no accepted video; the caller removes the file then, because
     *                            a removal in here would be rolled back with the exception
     */
    public function __invoke(AppendPiece $command): UploadProgress
    {
        $invitation = $this->invitations->lock($command->invitationId);
        if (null !== $this->submissions->ofLockedInvitation($invitation->id())?->submittedAt()) {
            throw SubmissionClosed::forInvitation($invitation->id());
        }

        $video = $this->files->ofInvitation($invitation->id(), $command->fileId);
        if (null === $video || FileKind::Video !== $video->kind()) {
            throw VideoNotFound::withId($command->fileId);
        }
        if ($command->offset !== $video->bytesReceived() || null !== $video->completedAt()) {
            return new UploadProgress($video->id(), $video->bytesReceived());
        }

        if (0 === $command->offset) {
            $extension = FileStore::VIDEO_EXTENSIONS[$command->mimeType] ?? throw UploadLimitReached::videoType();
            $video->identify($command->mimeType, $video->id().'.'.$extension);
        }
        $written = $this->store->append($invitation->id(), $video->storedName(), $command->offset, $command->path, $video->size() - $command->offset);
        $now = $this->clock->now();
        $video->receive($command->offset + $written, $now);
        $invitation->recordActivity($now);

        return new UploadProgress($video->id(), $video->bytesReceived());
    }
}
