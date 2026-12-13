<?php

declare(strict_types=1);

namespace App\Portal\CommandHandler;

use App\Portal\Command\RejectPartnerSubmission;
use App\Portal\Repository\PartnerSubmissionRepository;
use App\Portal\ValueObject\PartnerStatus;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PurgeListingsCache;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Rejects from any status. Only an approved partner was on /partner, so only its rejection purges the
 * cached pages, after the commit (S10).
 */
final class RejectPartnerSubmissionHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly PartnerSubmissionRepository $submissions,
        private readonly MessageBusInterface $commandBus,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(RejectPartnerSubmission $command): void
    {
        $submission = $this->submissions->get($command->id);
        $wasPublic = PartnerStatus::Approved === $submission->status();

        if ($submission->reject($this->clock->now()) && $wasPublic) {
            $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);
        }
    }
}
