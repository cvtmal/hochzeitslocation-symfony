<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Cms\Command\UploadArticleImage;
use App\Contributions\Command\TakeOverPhotos;
use App\Contributions\FileStore;
use App\Contributions\ReadModel\FileDetail;
use App\Contributions\ReadModel\FileQuery;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\SubmissionRepository;
use App\Contributions\ValueObject\FileKind;
use App\Shared\Messenger\CommandHandlerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Takes the photos in batches; the submission remembers which file became which image, so none is taken twice. When a
 * picture fails, the batch rolls back and the draft stays.
 */
final class TakeOverPhotosHandler implements CommandHandlerInterface
{
    /** One picture costs about 2 s of CPU, an invitation has up to 30, and a web request has 120 s. */
    private const int BATCH = 10;

    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly SubmissionRepository $submissions,
        private readonly FileQuery $files,
        private readonly FileStore $store,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    /**
     * @return int how many were taken over; 0 also without a draft
     */
    public function __invoke(TakeOverPhotos $command): int
    {
        $this->invitations->lock($command->invitationId);
        $submission = $this->submissions->ofLockedInvitation($command->invitationId);
        if (null === $submission?->guide()) {
            return 0;
        }

        $taken = $submission->articleImages();
        // A file with a preview went through the same pipeline once: gd can read it, and it does not run out of
        // memory here. HEIC has none.
        $waiting = array_filter(
            $this->files->ofInvitation($command->invitationId, FileKind::Photo),
            static fn (FileDetail $photo): bool => $photo->isAvailable() && $photo->hasPreview && !isset($taken[$photo->id]),
        );

        $basenames = [];
        foreach (\array_slice($waiting, 0, self::BATCH) as $photo) {
            $upload = UploadArticleImage::fromFile($this->store->path($photo->invitationId, $photo->storedName), $photo->mimeType);
            $this->commandBus->dispatch($upload);
            $basenames[$photo->id] = $upload->basename;
        }
        $submission->addArticleImages($basenames);

        return \count($basenames);
    }
}
