<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * A guide (#80) cannot be saved as given. A taken slug has its own exception, GuideSlugTaken.
 * `field` names the value refused (`slug`, `title`, `meta description`, `h1`, `intro`, `body`,
 * `list heading`, `criteria`, `faq`, `author`, `published on`, `video`), so the editor can show the
 * error beside it.
 */
final class InvalidGuide extends DomainException
{
    private function __construct(
        string $message,
        public readonly string $field,
    ) {
        parent::__construct($message);
    }

    public static function slugFormat(string $slug, int $max): self
    {
        return new self(\sprintf('The slug "%s" must be lower-case letters, digits and single hyphens, with at most %d characters.', $slug, $max), 'slug');
    }

    public static function slugReserved(string $slug): self
    {
        return new self(\sprintf('The slug "%s" is reserved: /ratgeber/%s/… holds the author pages.', $slug, $slug), 'slug');
    }

    public static function tooLong(string $field, int $max): self
    {
        return new self(\sprintf('The %s of a guide must have at most %d characters.', $field, $max), $field);
    }

    public static function unreadable(string $field): self
    {
        return new self(\sprintf('The %s of a guide must be valid UTF-8 without a NUL.', $field), $field);
    }

    public static function missing(string $field): self
    {
        return new self(\sprintf('A guide needs a %s.', $field), $field);
    }

    public static function criteriaShape(): self
    {
        return new self('The criteria of a guide must be a query of /locations: each parameter a text or a list of texts.', 'criteria');
    }

    public static function tooManyFaqEntries(int $max): self
    {
        return new self(\sprintf('A guide has at most %d FAQ entries, given as a list.', $max), 'faq');
    }

    public static function faqEntry(int $number): self
    {
        return new self(\sprintf('FAQ entry %d of a guide needs exactly a question and an answer, both with text and not too long.', $number), 'faq');
    }

    public static function unknownAuthor(string $id): self
    {
        return new self(\sprintf('The author "%s" does not exist.', $id), 'author');
    }

    public static function publishedOn(string $value): self
    {
        return new self(\sprintf('The publication date "%s" of a guide is not a date of the form YYYY-MM-DD.', $value), 'published on');
    }

    public static function videoUrl(): self
    {
        return new self('The video of a guide must be a link to a YouTube or Vimeo video.', 'video');
    }
}
