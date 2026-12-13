<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * The venue's three answers (#70, #77) in the page's locale: what makes it unique, the best photo spot
 * and a tip. Every package shows them; NULL means not answered.
 */
final readonly class DetailStory
{
    public function __construct(
        public ?string $unique,
        public ?string $photoSpot,
        public ?string $tip,
    ) {
    }

    public function hasAny(): bool
    {
        return null !== $this->unique || null !== $this->photoSpot || null !== $this->tip;
    }
}
