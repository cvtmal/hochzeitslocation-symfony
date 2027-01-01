<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * Street, postcode and town read out of an address that somebody typed as free text, on one line or on several. Only
 * the last two parts count, because a billing address often starts with the company's name.
 */
final readonly class PostalAddress
{
    private const string TOWN = '/^(?:CH-)?(\d{4,5})\s+(.+)$/u';

    private function __construct(
        public string $street,
        public string $postcode,
        public string $city,
    ) {
    }

    /**
     * Null when the text does not end with a street and a postcode with its town.
     */
    public static function parse(string $text): ?self
    {
        $parts = self::parts($text);
        $town = array_pop($parts);
        $street = array_pop($parts);
        if (null === $town || null === $street || 1 !== preg_match(self::TOWN, $town, $match)) {
            return null;
        }

        return new self($street, $match[1], $match[2]);
    }

    /**
     * The text on one line, for a field that holds no line break.
     */
    public static function oneLine(string $text): string
    {
        return implode(', ', self::parts($text));
    }

    /**
     * @return list<string>
     */
    private static function parts(string $text): array
    {
        $parts = array_map(mb_trim(...), preg_split('/[\r\n,]+/', $text) ?: []);

        return array_values(array_filter($parts, static fn (string $part): bool => '' !== $part));
    }
}
