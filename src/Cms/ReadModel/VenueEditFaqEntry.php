<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One `venue_faq_entries` row as the card «Häufige Fragen» (#83) loads it, verbatim.
 */
final readonly class VenueEditFaqEntry
{
    public function __construct(
        public int $position,
        public string $question,
        public string $answer,
    ) {
    }
}
