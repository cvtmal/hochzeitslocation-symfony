<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

/**
 * One visible entry of the curated list (#81): the venue's number and the staff's Markdown text.
 */
final readonly class CuratedEntry
{
    public function __construct(
        public int $number,
        public string $text,
    ) {
    }
}
