<?php

declare(strict_types=1);

namespace App\Cms\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Creates (`id` null) or revises one Erfahrungsbericht (#22) and answers its id. The handler
 * checks every value. A new cover replaces the old one; `removeCover` without a new cover removes
 * it. The audit row names the report by its slug, never a text.
 */
final readonly class SaveExpertReport implements AuditableCommand
{
    /**
     * @param string|null $intro         Markdown
     * @param string      $body          Markdown with H2/H3 and `bild:` images
     * @param string|null $quote         plain text
     * @param string|null $videoUrl      a link to a YouTube or Vimeo video in any form VideoLink::fromInput() reads; empty: none
     * @param int         $venueNumber   `venues.number` of the one venue the report is about
     * @param string      $authorId      `authors.id`
     * @param string|null $publishedOn   `Y-m-d`; null: a draft
     * @param string|null $coverPath     the uploaded file, already moved out of PHP's reach; null: keep the cover
     * @param string|null $coverMimeType the type the upload was checked as: image/jpeg, image/png or image/webp
     * @param string|null $loadedAt      `expert_reports.updated_at` in Unix seconds when the report was read; null: no stale check
     */
    public function __construct(
        public ?string $id,
        public string $slug,
        public ?string $title,
        public ?string $metaDescription,
        public string $h1,
        public ?string $intro,
        public string $body,
        public ?string $quote,
        public ?string $videoUrl,
        public int $venueNumber,
        public string $authorId,
        public ?string $publishedOn,
        public ?string $coverPath = null,
        public ?string $coverMimeType = null,
        public bool $removeCover = false,
        public ?string $loadedAt = null,
    ) {
    }

    /**
     * The slug, because a new report has no id yet; the handler keeps it within the 64
     * characters an audit subject holds.
     */
    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('expert_report', $this->slug);
    }

    public function auditSummary(): array
    {
        return [
            'created' => null === $this->id,
            'venue' => $this->venueNumber,
            'published_on' => $this->publishedOn,
            'cover' => null !== $this->coverPath ? 'replaced' : ($this->removeCover ? 'removed' : 'kept'),
        ];
    }
}
