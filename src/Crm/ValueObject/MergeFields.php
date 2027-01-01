<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * The fixed merge fields of a CRM mail (CRM-10). One `strtr` pass, never Twig and never `trans()`:
 * template text comes from staff, so it must not reach an engine, and `strtr` does not scan what
 * it has just written, so a value holding braces is not expanded again. An unknown token stays
 * visible, so a typo is seen in the composer rather than sent as a gap. `{company.name}`, the token's
 * name before #54, still merges as an alias of `{location.name}`, but the help no longer lists it.
 */
final readonly class MergeFields
{
    public const array TOKENS = ['{contact.first_name}', '{location.name}', '{venue.name}'];

    /** An offer's own fields (S38), listed only in the help of the template `offer`; anywhere else they stay visible. */
    public const array OFFER_TOKENS = ['{offer.package}', '{offer.price}', '{offer.term}', self::OFFER_LINK];

    /** A renewal notice's own fields (S41), listed only in the help of the template `renewal_notice`. */
    public const array RENEWAL_TOKENS = ['{contract.end}', '{contract.cancel_until}', '{contract.next_term}', self::CONTRACT_PRICE];

    public const string FIRST_NAME = '{contact.first_name}';

    public const string OFFER_LINK = '{offer.link}';

    public const string CONTRACT_PRICE = '{contract.price}';

    /** Templates stored before #54 renamed the token keep merging. */
    private const string LEGACY_COMPANY_TOKEN = '{company.name}';

    /**
     * A value may be its own token: the placeholder then stays for `atSending()` or `renewalAtSending()`.
     *
     * @param array<string, string> $flow value by token, of the flow that sends the mail (`OFFER_TOKENS`, `RENEWAL_TOKENS`)
     */
    public function __construct(
        private ?string $contactFirstName,
        private ?string $companyName,
        private ?string $venueName,
        private array $flow = [],
    ) {
    }

    public function apply(string $text): string
    {
        $map = array_combine(self::TOKENS, [
            (string) $this->contactFirstName,
            (string) $this->companyName,
            (string) $this->venueName,
        ]);
        $map[self::LEGACY_COMPANY_TOKEN] = (string) $this->companyName;

        return strtr($text, [...$map, ...$this->flow]);
    }

    /**
     * Fills what is known only when an offer goes. The link is written `<url>`, which Markdown reads both bare and inside
     * `[Text]({offer.link})`, and which keeps a `_` of the token from becoming emphasis.
     */
    public static function atSending(string $text, ?string $firstName, string $link): string
    {
        return strtr($text, [self::FIRST_NAME => (string) $firstName, self::OFFER_LINK => '<'.$link.'>']);
    }

    /**
     * Fills what a renewal notice leaves open until it goes: the form's price can change after the text was filled.
     */
    public static function renewalAtSending(string $text, ?string $firstName, string $price): string
    {
        return strtr($text, [self::FIRST_NAME => (string) $firstName, self::CONTRACT_PRICE => $price]);
    }
}
