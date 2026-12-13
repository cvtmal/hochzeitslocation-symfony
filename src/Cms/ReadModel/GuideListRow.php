<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Cms\ValueObject\GuideStatus;

/**
 * One guide on the back office's guide list (#80). `publishedOn` is null for a draft.
 */
final readonly class GuideListRow
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $h1,
        public string $authorName,
        public ?\DateTimeImmutable $publishedOn,
        public \DateTimeImmutable $updatedAt,
        public GuideStatus $status,
    ) {
    }
}
