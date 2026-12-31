<?php

declare(strict_types=1);

namespace App\Cms\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Creates (`id` null) or revises one author of guides (#80) and answers its id. The handler
 * checks every value. A new photo replaces the old one; `removePhoto` without a new photo
 * removes it. The audit row names the author by the slug, never a text.
 */
final readonly class SaveAuthor implements AuditableCommand
{
    /**
     * @param string|null $bio           Markdown
     * @param string|null $photoPath     the uploaded file, already moved out of PHP's reach; null: keep the photo
     * @param string|null $photoMimeType the type the upload was checked as: image/jpeg, image/png or image/webp
     * @param string|null $loadedAt      `authors.updated_at` in Unix seconds when the author was read; null: no stale check
     * @param string|null $instagram     the name or the address of the profile, in any form InstagramProfile reads
     */
    public function __construct(
        public ?string $id,
        public string $slug,
        public string $name,
        public ?string $role,
        public ?string $bio,
        public ?string $linkUrl,
        public ?string $photoPath = null,
        public ?string $photoMimeType = null,
        public bool $removePhoto = false,
        public ?string $loadedAt = null,
        public ?string $instagram = null,
    ) {
    }

    /**
     * The slug, because a new author has no id yet; the handler keeps it within the 64
     * characters an audit subject holds.
     */
    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('author', $this->slug);
    }

    public function auditSummary(): array
    {
        return [
            'created' => null === $this->id,
            'photo' => null !== $this->photoPath ? 'replaced' : ($this->removePhoto ? 'removed' : 'kept'),
        ];
    }
}
