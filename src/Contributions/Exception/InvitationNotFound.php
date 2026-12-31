<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * No invitation has this id. The back office answers 404.
 */
final class InvitationNotFound extends DomainException
{
    private function __construct(public readonly string $invitationId)
    {
        parent::__construct(\sprintf('There is no invitation "%s".', $invitationId));
    }

    public static function forId(string $invitationId): self
    {
        return new self($invitationId);
    }
}
