<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\SubmitQuestionnaire;
use App\Contributions\Exception\InvitationNotFound;
use App\Contributions\Exception\QuestionnaireIncomplete;
use App\Contributions\Questionnaire\Questionnaires;
use App\Contributions\Questionnaire\Step;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\SubmissionRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class SubmitQuestionnaireHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly SubmissionRepository $submissions,
        private readonly Questionnaires $questionnaires,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * The lock comes first and the submission is read after it: of two taps on «absenden» only one returns true, so the
     * mails go out once.
     *
     * @return bool whether it was sent just now, so that the controller sends the mails and publishes it
     *
     * @throws InvitationNotFound
     * @throws QuestionnaireIncomplete
     */
    public function __invoke(SubmitQuestionnaire $command): bool
    {
        $invitation = $this->invitations->lock($command->invitationId);
        $submission = $this->submissions->ofLockedInvitation($invitation->id());
        if (null !== $submission?->submittedAt()) {
            return false;
        }

        $questionnaire = $this->questionnaires->for($invitation->kind());
        if (null === $submission || null === $questionnaire) {
            throw QuestionnaireIncomplete::forInvitation($invitation->id());
        }

        $answers = $submission->answers();
        if (null !== Step::firstIncomplete($questionnaire->steps($answers), $answers)) {
            throw QuestionnaireIncomplete::forInvitation($invitation->id());
        }

        $now = $this->clock->now();
        $submission->submit($now);
        $invitation->submit($now);

        return true;
    }
}
