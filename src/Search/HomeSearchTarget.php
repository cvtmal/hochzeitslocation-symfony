<?php

declare(strict_types=1);

namespace App\Search;

use App\Search\ReadModel\WhereSuggestion;
use App\Search\ValueObject\GuestBand;
use App\Venues\ValueObject\VenueKind;

/**
 * Where the home search goes (#72, D1, D2): every rule in one pure function, in this order.
 *
 * 1. A region alone → its landing page.
 * 2. A region with kind Hall and no guests, when its combination page exists → that page.
 * 3. A region otherwise → `/locations?region=` plus the filters.
 * 4. A town → `/locations?place=<town id>` plus the filters (default radius, 5 km).
 * 5. Text without a choice → `/locations?q=` plus the filters.
 * 6. Nothing → `/locations` with the filters only.
 *
 * A result with a `slug` is a landing page (`LandingPageUrls::path()` builds its URL); otherwise
 * `route` and `parameters` build it.
 */
final class HomeSearchTarget
{
    public const string LISTING = 'listing';
    public const string LANDING = 'listing_landing';

    /**
     * @return array{route: string, parameters: array<string, mixed>, slug: ?string}
     */
    public static function for(?WhereSuggestion $where, string $text, ?VenueKind $kind, ?GuestBand $guests, bool $hallCombo): array
    {
        if (null !== $where && $where->isRegion()) {
            \assert(null !== $where->pageSlug && null !== $where->regionSlug);

            if (null === $kind && null === $guests) {
                return ['route' => self::LANDING, 'parameters' => [], 'slug' => $where->pageSlug];
            }

            if (VenueKind::Hall === $kind && null === $guests && $hallCombo) {
                return ['route' => self::LANDING, 'parameters' => [], 'slug' => $where->pageSlug.LandingPageUrls::COMBO_SUFFIX];
            }

            return self::listing(['region' => $where->regionSlug], $kind, $guests);
        }

        if (null !== $where) {
            \assert(null !== $where->townId);

            return self::listing(['place' => $where->townId], $kind, $guests);
        }

        $text = trim($text);

        return self::listing('' === $text ? [] : ['q' => $text], $kind, $guests);
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return array{route: string, parameters: array<string, mixed>, slug: null}
     */
    private static function listing(array $parameters, ?VenueKind $kind, ?GuestBand $guests): array
    {
        if (null !== $kind) {
            $parameters['kind'] = [$kind->value];
        }
        if (null !== $guests) {
            $parameters['guests'] = (string) $guests->value;
        }

        return ['route' => self::LISTING, 'parameters' => $parameters, 'slug' => null];
    }
}
