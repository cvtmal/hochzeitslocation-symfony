<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * One "Absage" row of the owner's customer sheet, as `EventlokaleVenueMatcher` compares it: a venue that
 * said no gets no listing.
 */
final readonly class EventlokaleRefusal
{
    public function __construct(
        public int $row,
        public string $nameKey,
        public ?string $email,
        public ?string $host,
        public SheetRegion $region,
    ) {
    }
}
