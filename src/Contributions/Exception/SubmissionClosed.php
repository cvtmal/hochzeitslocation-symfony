<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * The answers were already sent; nothing can be saved any more.
 */
final class SubmissionClosed extends DomainException
{
    private function __construct(public readonly string $invitationId)
    {
        parent::__construct(\sprintf('The answers of the invitation "%s" were already sent.', $invitationId));
    }

    public static function forInvitation(string $invitationId): self
    {
        return new self($invitationId);
    }
}
