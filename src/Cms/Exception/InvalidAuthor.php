<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * An author (#80) cannot be saved as given. A taken slug has its own exception, AuthorSlugTaken.
 * `field` names the value refused (`slug`, `name`, `role`, `bio`, `link`, `instagram`, `photo`), so the editor
 * can show the error beside it.
 */
final class InvalidAuthor extends DomainException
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
        return self::on('slug', \sprintf('The slug "%s" must be lower-case letters, digits and single hyphens, with at most %d characters.', $slug, $max));
    }

    public static function tooLong(string $field, int $max): self
    {
        return self::on($field, \sprintf('The %s of an author must have at most %d characters.', $field, $max));
    }

    public static function unreadable(string $field): self
    {
        return self::on($field, \sprintf('The %s of an author must be valid UTF-8 without a NUL.', $field));
    }

    public static function missing(string $field): self
    {
        return self::on($field, \sprintf('An author needs a %s.', $field));
    }

    public static function linkUrl(int $max): self
    {
        return self::on('link', \sprintf('The link of an author must be an http or https address with at most %d characters.', $max));
    }

    public static function instagram(): self
    {
        return self::on('instagram', 'The Instagram address of an author must name a profile.');
    }

    public static function photo(?\Throwable $previous = null): self
    {
        return self::on('photo', 'The photo of an author must be a readable JPEG, PNG or WebP image.', $previous);
    }

    private static function on(string $field, string $message, ?\Throwable $previous = null): self
    {
        return new self($message, $field, $previous);
    }
}
