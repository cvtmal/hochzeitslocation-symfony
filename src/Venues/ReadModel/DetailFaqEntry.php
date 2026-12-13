<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * One of the venue's own «Häufige Fragen» (`venue_faq_entries`), plain text; the answer may hold line breaks.
 */
final readonly class DetailFaqEntry
{
    public function __construct(
        public string $question,
        public string $answer,
    ) {
    }
}
