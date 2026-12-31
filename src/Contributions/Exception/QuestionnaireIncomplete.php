<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * A required answer is missing, or the invitation has no questionnaire.
 */
final class QuestionnaireIncomplete extends DomainException
{
    private function __construct(public readonly string $invitationId)
    {
        parent::__construct(\sprintf('The questionnaire of the invitation "%s" is incomplete.', $invitationId));
    }

    public static function forInvitation(string $invitationId): self
    {
        return new self($invitationId);
    }
}
