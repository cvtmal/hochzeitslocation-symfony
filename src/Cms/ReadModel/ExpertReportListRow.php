<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Cms\ValueObject\GuideStatus;

/**
 * One Erfahrungsbericht on the back office's list (#22). `publishedOn` is null for a draft.
 */
final readonly class ExpertReportListRow
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $h1,
        public string $venueName,
        public string $authorName,
        public ?\DateTimeImmutable $publishedOn,
        public GuideStatus $status,
    ) {
    }
}
