<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\Command\DeleteExpertReport;
use App\Cms\Exception\ExpertReportNotFound;
use App\Cms\Repository\ExpertReportRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PurgeListingsCache;
use App\Venues\Command\PurgeVenueCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Component\Uid\Uuid;

/**
 * Deletes an Erfahrungsbericht (#22). Its author and venue stay, the cover's files too. After the
 * commit the listings are purged, the report pages and the sitemap with them, and the venue's page.
 */
final class DeleteExpertReportHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly ExpertReportRepository $reports,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(DeleteExpertReport $command): void
    {
        $report = (Uuid::isValid($command->id) ? $this->reports->find($command->id) : null) ?? throw ExpertReportNotFound::forId($command->id);
        $venueNumber = $report->venue()->number();

        $this->em->remove($report);
        $this->em->flush();

        $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);
        $this->commandBus->dispatch(new PurgeVenueCache($venueNumber), [new DispatchAfterCurrentBusStamp()]);
    }
}
