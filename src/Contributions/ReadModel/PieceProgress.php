<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\NextStep;
use App\Contributions\ValueObject\PieceStage;

/**
 * Where a Hochzeitstipp or a Location-Empfehlung stands, with what the next step needs. The post is the guide or the
 * Erfahrungsbericht. `topicId` is null where nobody can be invited: for one invitation and for a post without one.
 */
final readonly class PieceProgress
{
    /**
     * @param string|null $sentInvitationId the invitation whose answers wait for a draft
     * @param string|null $linkToken        of a link that still works and whose questionnaire is not sent
     */
    public function __construct(
        public InvitationKind $kind,
        public PieceStage $stage,
        public ?string $postId = null,
        public ?string $postSlug = null,
        public ?\DateTimeImmutable $publishedOn = null,
        public ?string $topicId = null,
        public ?string $invitationId = null,
        public ?string $sentInvitationId = null,
        public ?string $linkToken = null,
    ) {
    }

    /**
     * Null when nothing is left to do here: a topic that staff set to published by hand has no page to show.
     */
    public function nextStep(): ?NextStep
    {
        return match (true) {
            PieceStage::Published === $this->stage => null === $this->postSlug ? null : NextStep::ViewPage,
            null !== $this->postId => NextStep::EditText,
            PieceStage::Submitted === $this->stage && null !== $this->sentInvitationId => NextStep::ViewAnswers,
            $this->stage->waitsForAnswers() && null !== $this->linkToken => NextStep::CopyLink,
            null !== $this->topicId => NextStep::Invite,
            null !== $this->invitationId => NextStep::OpenInvitation,
            default => null,
        };
    }
}
