<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

/**
 * One row of the home page: a landing page and the head of its venues.
 */
final readonly class HomeRow
{
    /**
     * @param non-empty-list<ListingCard> $cards
     */
    public function __construct(
        public string $slug,
        public string $name,
        public array $cards,
    ) {
    }
}
