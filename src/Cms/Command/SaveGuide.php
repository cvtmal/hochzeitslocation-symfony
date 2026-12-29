<?php

declare(strict_types=1);

namespace App\Cms\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Creates (`id` null) or revises one guide (#80) and answers its id. The handler checks every
 * value; `criteria` and `faq` arrive as plain arrays and are refused there when their shape is
 * wrong. The audit row names the guide by its slug, never a text.
 */
final readonly class SaveGuide implements AuditableCommand
{
    /**
     * @param string|null  $intro       Markdown
     * @param string       $body        Markdown with H2/H3
     * @param array<mixed> $criteria    a query of `/locations` (StoredCriteria::fromInput()): parameter → value or list of values
     * @param array<mixed> $faq         `{"question": text, "answer": Markdown}` entries
     * @param string       $authorId    `authors.id`
     * @param string|null  $publishedOn `Y-m-d`; null: a draft
     * @param string|null  $loadedAt    `guides.updated_at` in Unix seconds when the guide was read; null: no stale check
     * @param string|null  $videoUrl    a link to a YouTube or Vimeo video in any form VideoLink::fromInput() reads; empty: none
     */
    public function __construct(
        public ?string $id,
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
        public ?string $loadedAt = null,
        public ?string $videoUrl = null,
    ) {
    }

    /**
     * The slug, because a new guide has no id yet; the handler keeps it within the 64
     * characters an audit subject holds.
     */
    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('guide', $this->slug);
    }

    public function auditSummary(): array
    {
        return ['created' => null === $this->id, 'published_on' => $this->publishedOn];
    }
}
