<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Media\MediaPublisher;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Uid\EntityId;
use App\Venues\Command\AddVenuePhoto;
use App\Venues\Command\RemoveVenueFiles;
use App\Venues\Command\ReplaceVenueHostsPhoto;
use App\Venues\Exception\VenueNotFound;
use App\Venues\PhotoPipeline;
use App\Venues\PublishedMedia;
use App\Venues\VenueEditing;
use App\Venues\VenueRows;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * The photo of the hosts (#96), in the order of AddVenuePhotoHandler: render and store outside the row lock, then lock,
 * write, flush, publish. Every upload gets a new id, so its URLs are new. After the commit the replaced photo's
 * variants go, and its original when no row of any venue uses it.
 */
final class ReplaceVenueHostsPhotoHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
        private readonly VenueRows $rows,
        private readonly PhotoPipeline $photos,
        private readonly MediaPublisher $publisher,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    /**
     * @throws VenueNotFound
     */
    public function __invoke(ReplaceVenueHostsPhoto $command): void
    {
        if (!\in_array($command->extension, AddVenuePhoto::EXTENSIONS, true)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not an accepted photo type.', $command->extension));
        }
        $hash = hash_file('sha256', $command->sourceFile);
        if (false === $hash) {
            throw new \RuntimeException(\sprintf('Cannot read "%s".', $command->sourceFile));
        }
        $originalPath = \sprintf('cms/%d/hosts/%s.%s', $command->venueNumber, $hash, $command->extension);
        if ($this->rows->venue($command->venueNumber)->hostsPhotoOriginal() === $originalPath) {
            return;
        }

        $staging = $this->photos->openStaging();
        try {
            $staged = $this->photos->stage($command->sourceFile, $originalPath, $staging);

            $venue = $this->editing->lock($command->venueNumber);
            $oldId = $venue->hostsPhotoId();
            $oldOriginal = $venue->hostsPhotoOriginal();
            if ($oldOriginal === $originalPath) {
                return;
            }

            $photoId = EntityId::generate();
            $venue->changeHostsPhoto($photoId, $staged->image, $originalPath);
            $this->em->flush();
            $published = new PublishedMedia();
            try {
                $this->photos->publishHosts($command->venueNumber, $photoId, $staged, $published);
            } catch (\Throwable $exception) {
                $published->revert($this->publisher);

                throw $exception;
            }

            if (null !== $oldId && null !== $oldOriginal) {
                $this->commandBus->dispatch(
                    new RemoveVenueFiles($command->venueNumber, [$oldId], [], $this->rows->isOriginalUsed($oldOriginal) ? [] : [$oldOriginal]),
                    [new DispatchAfterCurrentBusStamp()],
                );
            }
            $this->editing->close($venue, purgeListings: false);
        } finally {
            $this->photos->discardStaging($staging);
        }
    }
}
