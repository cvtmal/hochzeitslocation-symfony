<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * The invitation is locked, expired or has no e-mail address.
 */
final class InvitationNotSendable extends DomainException
{
    private function __construct(public readonly string $invitationId)
    {
        parent::__construct(\sprintf('The invitation "%s" cannot be sent.', $invitationId));
    }

    public static function forId(string $invitationId): self
    {
        return new self($invitationId);
    }
}
