<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;
use App\Shared\ValueObject\LandingPageType;

/**
 * A landing page cannot be saved as given. A reserved and a taken slug have their own
 * exceptions, LandingPageSlugReserved and LandingPageSlugTaken. `slugProblem()` names a refusal
 * of the slug, so the editor (#76) can put it on the slug field.
 */
final class InvalidLandingPage extends DomainException
{
    public const string SLUG_FORMAT = 'format';
    public const string SLUG_COMBO = 'combo';

    private ?string $slugProblem = null;

    public static function slugFormat(string $slug, int $max): self
    {
        $exception = new self(\sprintf('The slug "%s" must be lower-case letters, digits and single hyphens, with one inner slash at most and at most %d characters.', $slug, $max));
        $exception->slugProblem = self::SLUG_FORMAT;

        return $exception;
    }

    public static function comboSlug(string $slug, string $segment): self
    {
        $exception = new self(\sprintf('The slug "%s" has two segments, so its second segment must be "%s".', $slug, $segment));
        $exception->slugProblem = self::SLUG_COMBO;

        return $exception;
    }

    /**
     * SLUG_FORMAT or SLUG_COMBO when the slug was refused, null for any other refusal.
     */
    public function slugProblem(): ?string
    {
        return $this->slugProblem;
    }

    public static function name(int $max): self
    {
        return new self(\sprintf('The name of a landing page must have 1 to %d characters.', $max));
    }

    public static function tooLong(string $field, int $max): self
    {
        return new self(\sprintf('The %s of a landing page must have at most %d characters.', $field, $max));
    }

    public static function unreadable(string $field): self
    {
        return new self(\sprintf('The %s of a landing page must be valid UTF-8 without a NUL.', $field));
    }

    public static function unknown(string $id): self
    {
        return new self(\sprintf('Landing page "%s" does not exist.', $id));
    }

    public static function regionRequired(LandingPageType $type): self
    {
        return new self(\sprintf('A landing page of the type "%s" needs a region.', $type->value));
    }

    public static function regionNotAllowed(LandingPageType $type): self
    {
        return new self(\sprintf('A landing page of the type "%s" cannot have a region.', $type->value));
    }

    public static function unknownRegion(string $slug): self
    {
        return new self(\sprintf('The region "%s" does not exist.', $slug));
    }

    public static function criteriaRequired(LandingPageType $type): self
    {
        return new self(\sprintf('A landing page of the type "%s" needs criteria.', $type->value));
    }

    public static function criteriaNotAllowed(LandingPageType $type): self
    {
        return new self(\sprintf('A landing page of the type "%s" cannot have criteria: its region selects the venues.', $type->value));
    }

    public static function criteriaShape(): self
    {
        return new self('The criteria of a landing page must map each parameter name to a text or to a list of texts, none of them empty.');
    }

    public static function unknownParent(string $slug): self
    {
        return new self(\sprintf('The parent page "%s" does not exist.', $slug));
    }

    public static function parentLoop(): self
    {
        return new self('The parent page is the page itself or lies below it, or its chain of parents is too long.');
    }

    public static function tooManySections(int $max): self
    {
        return new self(\sprintf('A landing page has at most %d sections, given as a list.', $max));
    }

    public static function section(int $number): self
    {
        return new self(\sprintf('Section %d of a landing page needs exactly a heading and a body, both with text and not too long.', $number));
    }

    public static function tooManyFaqEntries(int $max): self
    {
        return new self(\sprintf('A landing page has at most %d FAQ entries, given as a list.', $max));
    }

    public static function faqEntry(int $number): self
    {
        return new self(\sprintf('FAQ entry %d of a landing page needs exactly a question and an answer, both with text and not too long.', $number));
    }
}
