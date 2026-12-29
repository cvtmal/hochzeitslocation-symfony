<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One guide as the back office's editor shows it (#80). `criteria` is the stored query of
 * `/locations`, `faq` the entries in their order, `publishedOn` `Y-m-d` (null: a draft);
 * `loadedAt` is the stale token, `updated_at` in Unix seconds.
 */
final readonly class GuideEditorRow
{
    /**
     * @param array<string, string|list<string>>            $criteria
     * @param list<array{question: string, answer: string}> $faq
     */
    public function __construct(
        public string $id,
        public string $slug,
        public ?string $title,
        public ?string $metaDescription,
        public string $h1,
        public ?string $intro,
        public string $body,
        public array $criteria,
        public ?string $listHeading,
        public array $faq,
        public string $authorId,
        public ?string $publishedOn,
        public string $loadedAt,
        public ?string $videoUrl = null,
    ) {
    }

    public function isPublished(): bool
    {
        return null !== $this->publishedOn;
    }
}
