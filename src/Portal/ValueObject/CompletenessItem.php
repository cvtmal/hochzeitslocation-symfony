<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

/**
 * One line of «Profil zu X % vollständig» (#86, R-48): its code, the `portal` key of its label, the card that holds
 * it (null: the photos page `portal_location_photos`), and whether the venue has it.
 */
final readonly class CompletenessItem
{
    public function __construct(
        public string $code,
        public string $labelKey,
        public ?LocationCard $card,
        public bool $done,
    ) {
    }
}
