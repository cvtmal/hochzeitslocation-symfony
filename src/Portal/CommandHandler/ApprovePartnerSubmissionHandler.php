<?php

declare(strict_types=1);

namespace App\Portal\CommandHandler;

use App\Portal\Command\ApprovePartnerSubmission;
use App\Portal\Repository\PartnerSubmissionRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PurgeListingsCache;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Approves from any status. Only a partner that was not approved yet changes /partner, so only then the
 * cached pages are purged, after the commit (S10).
 */
final class ApprovePartnerSubmissionHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly PartnerSubmissionRepository $submissions,
        private readonly MessageBusInterface $commandBus,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(ApprovePartnerSubmission $command): void
    {
        if ($this->submissions->get($command->id)->approve($this->clock->now())) {
            $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);
        }
    }
}
