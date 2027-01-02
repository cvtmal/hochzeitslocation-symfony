<?php

declare(strict_types=1);

namespace App\Portal\CommandHandler;

use App\Admin\Repository\AdminUserRepository;
use App\Portal\Command\AcceptSubmission;
use App\Portal\Exception\SubmissionNotOpen;
use App\Portal\Repository\SubmissionRepository;
use App\Portal\ValueObject\PackageOrder;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PublishVenue;
use App\Venues\Exception\VenueNotFound;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\Repository\VenueRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Editing stays open during the review, so a location can lose its last photo. `PublishVenue` then refuses with the
 * named gaps, the whole command rolls back, and the location stays in the queue. The answer is what the manager
 * ordered (#131), read before the accept clears the wish.
 */
final class AcceptSubmissionHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueRepository $venues,
        private readonly SubmissionRepository $submissions,
        private readonly AdminUserRepository $staff,
        private readonly MessageBusInterface $commandBus,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(AcceptSubmission $command): PackageOrder
    {
        $venueId = $this->venues->idByNumber($command->venueNumber) ?? throw VenueNotFound::forNumber($command->venueNumber);
        $submission = $this->submissions->ofVenue($venueId);
        if (null === $submission || !$submission->isSubmitted()) {
            throw SubmissionNotOpen::forNumber($command->venueNumber);
        }

        try {
            $this->commandBus->dispatch(new PublishVenue($command->venueNumber));
        } catch (HandlerFailedException $failure) {
            throw VenueRuleViolation::unwrap($failure);
        }

        $now = $this->clock->now();
        $order = PackageOrder::of($submission->requestedPackage(), $submission->firstSubmittedAt(), $now);
        $submission->accept($this->staff->get($command->staffUserId), $now);

        return $order;
    }
}
