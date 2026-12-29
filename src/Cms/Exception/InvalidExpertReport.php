<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * An Erfahrungsbericht (#22) cannot be saved as given. A taken slug has its own exception,
 * ExpertReportSlugTaken, an unknown venue is Venues' VenueNotFound. `field` names the value
 * refused (`slug`, `title`, `meta description`, `h1`, `intro`, `body`, `quote`, `video`, `cover`,
 * `author`, `published on`), so the editor can show the error beside it.
 */
final class InvalidExpertReport extends DomainException
{
    private function __construct(
        string $message,
        public readonly string $field,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function slugFormat(string $slug, int $max): self
    {
        return new self(\sprintf('The slug "%s" must be lower-case letters, digits and single hyphens, with at most %d characters.', $slug, $max), 'slug');
    }

    public static function tooLong(string $field, int $max): self
    {
        return new self(\sprintf('The %s of an expert report must have at most %d characters.', $field, $max), $field);
    }

    public static function unreadable(string $field): self
    {
        return new self(\sprintf('The %s of an expert report must be valid UTF-8 without a NUL.', $field), $field);
    }

    public static function missing(string $field): self
    {
        return new self(\sprintf('An expert report needs a %s.', $field), $field);
    }

    public static function unknownAuthor(string $id): self
    {
        return new self(\sprintf('The author "%s" does not exist.', $id), 'author');
    }

    public static function publishedOn(string $value): self
    {
        return new self(\sprintf('The publication date "%s" of an expert report is not a date of the form YYYY-MM-DD.', $value), 'published on');
    }

    public static function videoUrl(): self
    {
        return new self('The video of an expert report must be a link to a YouTube or Vimeo video.', 'video');
    }

    public static function cover(?\Throwable $previous = null): self
    {
        return new self('The cover of an expert report must be a readable JPEG, PNG or WebP image.', 'cover', $previous);
    }
}
