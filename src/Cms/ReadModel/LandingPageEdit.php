<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Shared\ValueObject\LandingPageType;

/**
 * One landing page as the back office's editor (#76) loads it: every field as
 * `SaveLandingPage` takes it, so type, region, criteria and parent go back unchanged, and
 * `loadedAt`, the stale token (`updated_at` in Unix seconds, #75).
 */
final readonly class LandingPageEdit
{
    /**
     * @param array<mixed>                                  $criteria as stored; none for a region page
     * @param list<array{heading: string, body: string}>    $sections
     * @param list<array{question: string, answer: string}> $faq
     */
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
        public LandingPageType $type,
        public ?string $regionSlug,
        public array $criteria,
        public ?string $parentSlug,
        public ?string $mainKeyword,
        public bool $indexable,
        public ?string $title,
        public ?string $metaDescription,
        public ?string $h1,
        public ?string $intro,
        public array $sections,
        public array $faq,
        public string $loadedAt,
    ) {
    }
}
