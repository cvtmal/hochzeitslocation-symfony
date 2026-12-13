<?php

declare(strict_types=1);

namespace App\Venues\ValueObject\Content;

/**
 * One of the venue's own «Häufige Fragen» of venue.yaml (`faq_entries`); the list order is its position.
 */
final readonly class FaqEntryContent
{
    public function __construct(
        public string $question,
        public string $answer,
    ) {
    }
}
