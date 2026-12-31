<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * The venue chosen for an invitation does not exist (any more).
 */
final class InvitationVenueNotFound extends DomainException
{
    private function __construct(public readonly string $venueId)
    {
        parent::__construct(\sprintf('There is no venue "%s" for the invitation.', $venueId));
    }

    public static function forId(string $venueId): self
    {
        return new self($venueId);
    }
}
