<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\Command\DeleteGuide;
use App\Cms\Exception\GuideNotFound;
use App\Cms\Repository\GuideRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PurgeListingsCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Component\Uid\Uuid;

/**
 * Deletes a guide (#80). Its author stays. After the commit the listings are purged, the guide
 * pages and the sitemap with them.
 */
final class DeleteGuideHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly GuideRepository $guides,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(DeleteGuide $command): void
    {
        $guide = (Uuid::isValid($command->id) ? $this->guides->find($command->id) : null) ?? throw GuideNotFound::forId($command->id);

        $this->em->remove($guide);
        $this->em->flush();

        $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);
    }
}
