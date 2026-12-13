<?php

declare(strict_types=1);

namespace App\Cms\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Shared\ValueObject\LandingPageType;

/**
 * Creates (`id` null) or revises one landing page (#66) and answers its id. The handler
 * checks every value; `criteria`, `sections` and `faq` arrive as plain arrays and are refused
 * there when their shape is wrong. The audit row names the page by its slug, never a text.
 */
final readonly class SaveLandingPage implements AuditableCommand
{
    /**
     * @param string|null  $regionSlug `regions.slug`; a region and a combination page have one
     * @param array<mixed> $criteria   a query of `/locations`: parameter → value or list of values; none for a region page
     * @param string|null  $parentSlug the slug of the page above it in the breadcrumb
     * @param string|null  $intro      Markdown
     * @param array<mixed> $sections   at most three `{"heading": text, "body": Markdown}`
     * @param array<mixed> $faq        `{"question": text, "answer": Markdown}` entries
     * @param string|null  $loadedAt   `landing_pages.updated_at` in Unix seconds when the texts were read; null: no stale check
     */
    public function __construct(
        public ?string $id,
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
        public ?string $loadedAt = null,
    ) {
    }

    /**
     * The slug, because a new page has no id yet; the handler keeps it within the 64
     * characters an audit subject holds.
     */
    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('landing_page', $this->slug);
    }

    public function auditSummary(): array
    {
        return ['created' => null === $this->id, 'type' => $this->type->value, 'indexable' => $this->indexable];
    }
}
