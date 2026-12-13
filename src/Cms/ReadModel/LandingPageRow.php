<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Shared\ValueObject\LandingPageType;

/**
 * One row of the back office's landing list (#76).
 */
final readonly class LandingPageRow
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
        public LandingPageType $type,
        public bool $indexable,
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
