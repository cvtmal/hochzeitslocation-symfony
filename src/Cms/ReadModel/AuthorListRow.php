<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One author on the back office's author list (#80).
 */
final readonly class AuthorListRow
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
        public ?string $role,
        public int $guideCount,
        public int $reportCount,
    ) {
    }
}
