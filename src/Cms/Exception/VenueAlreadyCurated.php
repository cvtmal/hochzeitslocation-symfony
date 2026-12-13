<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * The venue is in the curated list (#81) already; a venue has one entry
 * (uk_curated_list_entries_venue_id).
 */
final class VenueAlreadyCurated extends DomainException
{
    public static function forVenue(int $number): self
    {
        return new self(\sprintf('Venue %d is in the curated list already.', $number));
    }
}
