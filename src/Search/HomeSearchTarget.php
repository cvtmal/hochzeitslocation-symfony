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
 * 2. A region with kind Hall and nothing else, when its combination page exists → that page.
 * 3. A region otherwise → `/locations?region=` plus the filters.
 * 4. A town → `/locations?place=<town id>` plus the filters (default radius, 5 km).
 * 5. Text without a choice → `/locations?q=` plus the filters.
 * 6. Nothing → `/locations` with the filters only.
 *
 * The filters are the kind, the guests and the topics (`setting`, `ceremony`, `amenity`). A topic
 * counts as a filter in rules 1 and 2 too: no landing page shows "Zürich, am See".
 *
 * A result with a `slug` is a landing page (`LandingPageUrls::path()` builds its URL); otherwise
 * `route` and `parameters` build it.
 */
final class HomeSearchTarget
{
    public const string LISTING = 'listing';
    public const string LANDING = 'listing_landing';

    /**
     * @param array<string, string|list<string>> $topics the checked topics as `/locations` parameters (SearchCriteria::toQuery())
     *
     * @return array{route: string, parameters: array<string, mixed>, slug: ?string}
     */
    public static function for(?WhereSuggestion $where, string $text, ?VenueKind $kind, ?GuestBand $guests, bool $hallCombo, array $topics = []): array
    {
        if (null !== $where && $where->isRegion()) {
            \assert(null !== $where->pageSlug && null !== $where->regionSlug);

            if (null === $kind && null === $guests && [] === $topics) {
                return ['route' => self::LANDING, 'parameters' => [], 'slug' => $where->pageSlug];
            }

            if (VenueKind::Hall === $kind && null === $guests && [] === $topics && $hallCombo) {
                return ['route' => self::LANDING, 'parameters' => [], 'slug' => $where->pageSlug.LandingPageUrls::COMBO_SUFFIX];
            }

            return self::listing(['region' => $where->regionSlug], $kind, $guests, $topics);
        }

        if (null !== $where) {
            \assert(null !== $where->townId);

            return self::listing(['place' => $where->townId], $kind, $guests, $topics);
        }

        $text = trim($text);

        return self::listing('' === $text ? [] : ['q' => $text], $kind, $guests, $topics);
    }

    /**
     * @param array<string, string>              $parameters
     * @param array<string, string|list<string>> $topics
     *
     * @return array{route: string, parameters: array<string, mixed>, slug: null}
     */
    private static function listing(array $parameters, ?VenueKind $kind, ?GuestBand $guests, array $topics): array
    {
        if (null !== $kind) {
            $parameters['kind'] = [$kind->value];
        }
        if (null !== $guests) {
            $parameters['guests'] = (string) $guests->value;
        }

        return ['route' => self::LISTING, 'parameters' => $parameters + $topics, 'slug' => null];
    }
}
