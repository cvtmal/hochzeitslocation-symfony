<?php

declare(strict_types=1);

namespace App\Venues\ValueObject\Content;

use App\Venues\ValueObject\PartnerCategory;

/**
 * One Partner-Dienstleister of venue.yaml (#70); the list order is its position.
 */
final readonly class PartnerContent
{
    public function __construct(
        public PartnerCategory $category,
        public string $name,
        public ?string $website,
    ) {
    }
}
