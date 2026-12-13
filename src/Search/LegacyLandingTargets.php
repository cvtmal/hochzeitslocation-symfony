<?php

declare(strict_types=1);

namespace App\Search;

/**
 * Where the landing pages of the v1 list went (#66, research D15, G5, D-008, D-017). v1 answered
 * a canton, a kind or a retired building slug under the same segment of the old list path, and a
 * town one segment deeper; each now answers one 301 (LegacyListingPathController).
 *
 * A canton goes to its region page by the workbook's canton table, or, for the four cantons of
 * the Romandie that no region holds, to the full list with the canton filter. A kind goes to its
 * page, or to the full list with the kind filter when it has none (G5).
 */
final class LegacyLandingTargets
{
    /** `cantons.slug` => `landing_pages.slug` of a region (workbook :425-494, :542-580). */
    public const array CANTON_REGION = [
        'aargau' => 'aargau',
        'appenzell-ausserrhoden' => 'appenzell',
        'appenzell-innerrhoden' => 'appenzell',
        'basel-landschaft' => 'basel',
        'basel-stadt' => 'basel',
        'bern' => 'bern',
        'freiburg' => 'bern',
        'glarus' => 'ostschweiz',
        'graubuenden' => 'graubuenden',
        'liechtenstein' => 'liechtenstein',
        'luzern' => 'luzern',
        'nidwalden' => 'vierwaldstaettersee',
        'obwalden' => 'vierwaldstaettersee',
        'schaffhausen' => 'schaffhausen',
        'schwyz' => 'schwyz',
        'solothurn' => 'solothurn',
        'st-gallen' => 'ostschweiz',
        'tessin' => 'tessin',
        'thurgau' => 'thurgau',
        'uri' => 'vierwaldstaettersee',
        'wallis' => 'wallis',
        'zuerich' => 'zuerich',
        'zug' => 'vierwaldstaettersee',
    ];

    /** `cantons.slug` => the `canton` filter of the full list, for the cantons no region holds. */
    public const array CANTON_FILTER = [
        'genf' => 'ge',
        'jura' => 'ju',
        'neuenburg' => 'ne',
        'waadt' => 'vd',
    ];

    /**
     * Old kind slug => VenueKind value: the 13 slugs of the kind catalogue (#59) and the 39 building
     * slugs before it (workbook :286-343), six of which are the same slug.
     */
    public const array KIND_SLUGS = [
        'bar-club' => 'special',
        'bauernhof-scheune' => 'farm_barn',
        'berghaus-alp' => 'mountain_lodge',
        'berghuette-alphuette' => 'mountain_lodge',
        'besondere' => 'special',
        'brauerei-weingut' => 'winery',
        'burg' => 'castle',
        'cafe' => 'special',
        'casino' => 'special',
        'digitale-location' => 'special',
        'erlebnis-kreativ' => 'special',
        'eventhalle' => 'hall',
        'eventlocation' => 'special',
        'fabrikhalle' => 'industrial_loft',
        'fahrbare-location' => 'special',
        'freizeitanlage' => 'special',
        'galerie-atelier' => 'special',
        'garten-pavillon' => 'garden_pavilion',
        'garten-treibhaus' => 'garden_pavilion',
        'hangar-werft' => 'special',
        'historische-staette' => 'special',
        'hochzeitslocation' => 'special',
        'hochzeitssaal' => 'hall',
        'hoehle-festung' => 'special',
        'hotel' => 'hotel',
        'industrie-loft' => 'industrial_loft',
        'kino' => 'special',
        'kloster-kapelle' => 'monastery_chapel',
        'kongresszentrum' => 'special',
        'kulturzentrum' => 'villa',
        'messehalle' => 'special',
        'museum' => 'special',
        'openair-outdoor' => 'special',
        'partyraum' => 'special',
        'restaurant' => 'restaurant',
        'schiff' => 'ship',
        'schloss' => 'castle',
        'seminarraum' => 'special',
        'sitzungszimmer' => 'special',
        'theater' => 'special',
        'tram-bahn-bus' => 'special',
        'villa' => 'villa',
        'waldhuette' => 'restaurant',
        'weingut' => 'winery',
        'zelt-zirkuszelt' => 'garden_pavilion',
        'zunfthaus' => 'special',
    ];

    /** VenueKind value => `landing_pages.slug` of its page; a kind without a page is absent (G5). */
    public const array KIND_PAGE = [
        'castle' => 'schloss',
        'farm_barn' => 'bauernhof-scheune',
        'hall' => 'hochzeitssaal',
        'hotel' => 'mit-uebernachtung',
        'restaurant' => 'restaurant',
        'ship' => 'schiff',
        'special' => 'besondere-locations',
        'villa' => 'villa',
        'winery' => 'weingut',
    ];
}
