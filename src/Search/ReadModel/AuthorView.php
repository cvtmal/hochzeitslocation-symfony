<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

/**
 * One author's page `/ratgeber/autor/{slug}` (#80). Every author has one, with or without a
 * published guide.
 */
final readonly class AuthorView
{
    /**
     * @param string|null $bio     Markdown
     * @param string|null $linkUrl an `http`/`https` URL (SaveAuthorHandler)
     */
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $role,
        public ?string $bio,
        public ?string $linkUrl,
        public ?AuthorPhoto $photo,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    public function initials(): string
    {
        return AuthorSummary::initialsOf($this->name);
    }
}
