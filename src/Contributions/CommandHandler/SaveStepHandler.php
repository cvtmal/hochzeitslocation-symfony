<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\SaveStep;
use App\Contributions\Entity\Submission;
use App\Contributions\Exception\InvitationNotFound;
use App\Contributions\Exception\SubmissionClosed;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\SubmissionRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Uid\EntityId;
use Psr\Clock\ClockInterface;

final class SaveStepHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly SubmissionRepository $submissions,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * The lock comes first: of two taps on the first «Weiter» the second then finds the row of the first.
     *
     * @return bool whether the invitation became `started`, so that the controller publishes it
     *
     * @throws InvitationNotFound
     * @throws SubmissionClosed
     */
    public function __invoke(SaveStep $command): bool
    {
        $now = $this->clock->now();
        $invitation = $this->invitations->lock($command->invitationId);
        $submission = $this->submissions->ofLockedInvitation($invitation->id())
            ?? Submission::create(EntityId::generate(), $invitation, $now);

        $submission->save($command->answers, $command->currentStep, $now);
        $this->submissions->save($submission);
        $invitation->recordActivity($now);

        return $invitation->start($now);
    }
}
