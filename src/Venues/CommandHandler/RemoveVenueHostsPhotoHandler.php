<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\RemoveVenueFiles;
use App\Venues\Command\RemoveVenueHostsPhoto;
use App\Venues\VenueEditing;
use App\Venues\VenueRows;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * #96: the photo of the hosts goes, after the commit its variants too, and its original when no row of any venue uses it.
 */
final class RemoveVenueHostsPhotoHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
        private readonly VenueRows $rows,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(RemoveVenueHostsPhoto $command): void
    {
        $venue = $this->editing->lock($command->venueNumber);
        $photoId = $venue->hostsPhotoId();
        $originalPath = $venue->hostsPhotoOriginal();
        if (null === $photoId || null === $originalPath) {
            return;
        }

        $venue->removeHostsPhoto();
        $this->em->flush();

        $this->commandBus->dispatch(
            new RemoveVenueFiles($command->venueNumber, [$photoId], [], $this->rows->isOriginalUsed($originalPath) ? [] : [$originalPath]),
            [new DispatchAfterCurrentBusStamp()],
        );
        $this->editing->close($venue, purgeListings: false);
    }
}
