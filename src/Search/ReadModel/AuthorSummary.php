<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

/**
 * An author as a guide's author box and the author cards of `/ueber-uns` show them (#80).
 */
final readonly class AuthorSummary
{
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $role,
        public ?AuthorPhoto $photo,
    ) {
    }

    /**
     * The letters shown in place of a missing photo.
     */
    public function initials(): string
    {
        return self::initialsOf($this->name);
    }

    /**
     * The first letters of up to two words, upper case ("Toni Muster" → "TM", "Toni" → "T").
     */
    public static function initialsOf(string $name): string
    {
        $words = preg_split('/[\s\-]+/u', trim($name), flags: \PREG_SPLIT_NO_EMPTY) ?: [];

        return mb_strtoupper(implode('', array_map(static fn (string $word): string => mb_substr($word, 0, 1), \array_slice($words, 0, 2))));
    }
}
