<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

/**
 * The address an invoice goes to, between the three fields of an order and the one text a venue stores (#131). The
 * CRM splits that text again when it drafts the invoice, and this reads it by the same rule: the last two parts count,
 * because a stored address can start with a name. So street and town hold no comma.
 */
final readonly class BillingAddress
{
    public function __construct(
        public string $street,
        public string $postcode,
        public string $town,
    ) {
    }

    /**
     * Null when the text does not end with a street and a postcode with its town.
     */
    public static function parse(string $text): ?self
    {
        $parts = array_map(mb_trim(...), preg_split('/[\r\n,]+/', $text) ?: []);
        $parts = array_values(array_filter($parts, static fn (string $part): bool => '' !== $part));
        $town = array_pop($parts);
        $street = array_pop($parts);
        if (null === $town || null === $street || 1 !== preg_match('/^(?:CH-)?(\d{4,5})\s+(.+)$/u', $town, $match)) {
            return null;
        }

        return new self($street, $match[1], $match[2]);
    }

    public function text(): string
    {
        return \sprintf('%s, %s %s', $this->street, $this->postcode, $this->town);
    }
}
