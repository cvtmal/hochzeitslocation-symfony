<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

/**
 * One author's page `/ratgeber/autor/{slug}` (#80), public from the first published guide or
 * Erfahrungsbericht on (#106).
 */
final readonly class AuthorView
{
    /**
     * @param string|null $bio       Markdown
     * @param string|null $linkUrl   an `http`/`https` URL (SaveAuthorHandler)
     * @param string|null $instagram the full address of the profile (SaveAuthorHandler)
     */
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $role,
        public ?string $bio,
        public ?string $linkUrl,
        public ?AuthorPhoto $photo,
        public \DateTimeImmutable $updatedAt,
        public ?string $instagram = null,
    ) {
    }

    public function initials(): string
    {
        return AuthorSummary::initialsOf($this->name);
    }
}
