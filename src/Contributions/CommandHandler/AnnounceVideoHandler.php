<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\AnnounceVideo;
use App\Contributions\Entity\StoredFile;
use App\Contributions\Exception\InvitationNotFound;
use App\Contributions\Exception\SubmissionClosed;
use App\Contributions\Exception\UploadLimitReached;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\StoredFileRepository;
use App\Contributions\Repository\SubmissionRepository;
use App\Contributions\ValueObject\UploadProgress;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Uid\EntityId;
use Psr\Clock\ClockInterface;

final class AnnounceVideoHandler implements CommandHandlerInterface
{
    /** R-98. The total is `StoreFilesHandler::MAX_BYTES`. */
    public const int MAX_VIDEOS = 10;
    public const int MAX_VIDEO_BYTES = 2_000_000_000;

    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly SubmissionRepository $submissions,
        private readonly StoredFileRepository $files,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * A video of the same name and size continues where it stopped. A new one takes its whole size from the limits at
     * once, so the pieces need no further check of the total.
     *
     * @throws InvitationNotFound
     * @throws SubmissionClosed
     * @throws UploadLimitReached
     */
    public function __invoke(AnnounceVideo $command): UploadProgress
    {
        $invitation = $this->invitations->lock($command->invitationId);
        if (null !== $this->submissions->ofLockedInvitation($invitation->id())?->submittedAt()) {
            throw SubmissionClosed::forInvitation($invitation->id());
        }

        $video = $this->files->video($invitation->id(), StoredFile::shortName($command->name), $command->size);
        if (null === $video) {
            $this->checkLimits($command);
            $now = $this->clock->now();
            $video = StoredFile::announceVideo(EntityId::generate(), $invitation, $command->name, $command->size, $now);
            $this->files->save($video);
            $invitation->recordActivity($now);
        }

        return new UploadProgress($video->id(), $video->bytesReceived());
    }

    private function checkLimits(AnnounceVideo $command): void
    {
        if ($command->size < 1) {
            throw UploadLimitReached::videoType();
        }
        if ($command->size > self::MAX_VIDEO_BYTES) {
            throw UploadLimitReached::videoTooLarge();
        }

        $usage = $this->files->usage($command->invitationId);
        if ($usage['videos'] >= self::MAX_VIDEOS) {
            throw UploadLimitReached::tooManyVideos();
        }
        if ($usage['bytes'] + $command->size > StoreFilesHandler::MAX_BYTES) {
            throw UploadLimitReached::tooLarge();
        }
    }
}
