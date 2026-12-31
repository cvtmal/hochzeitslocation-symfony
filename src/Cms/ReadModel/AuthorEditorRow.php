<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One author as the back office's editor shows it (#80). `photoUrl` is the smallest JPEG
 * variant of the photo, null without one; `loadedAt` is the stale token, `updated_at` in Unix
 * seconds.
 */
final readonly class AuthorEditorRow
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
        public ?string $role,
        public ?string $bio,
        public ?string $linkUrl,
        public ?string $instagram,
        public ?string $photoUrl,
        public string $loadedAt,
    ) {
    }

    public function hasPhoto(): bool
    {
        return null !== $this->photoUrl;
    }
}
