<?php

declare(strict_types=1);

namespace App\Search\ValueObject;

/**
 * The listing's filter set (#78, R-16): every field of the workbook «Ausstattung» with "ja" in
 * column E «Suchfilter», and the SearchCriteria parameter (`param`) or term code (`param=code`)
 * that filters on it. A copy of column E lives in tests/Fixtures/Search/ausstattung-suchfilter.csv;
 * FilterSetTest holds the codec and this table to it, so a filter the sheet does not ask for
 * cannot come back unnoticed.
 *
 * Field names are column B («Feld») without the trailing "*" of a required field.
 */
final readonly class FilterSet
{
    /** Field → the filter keys that filter on it. */
    public const FIELDS = [
        'Adresse (Strasse, PLZ, Ort)' => ['canton', 'place', 'radius', 'region'],
        'Haupt-Art' => ['kind'],
        'Weitere Arten' => ['kind'],
        'Lage' => ['setting'],
        'See / Gegend' => ['region'],
        'Stil' => ['style'],
        // capacity_min is the landing pages' "room for at least N" on the same field (#66).
        'Gäste Bankett max.' => ['guests', 'capacity_min'],
        'Tanzfläche' => ['amenity=dance_floor'],
        'Zivile Trauung vor Ort möglich' => ['ceremony=civil_ceremony'],
        'Offizielles Trauungslokal (Zivilstandsamt)' => ['ceremony=registry_office'],
        // The chip «freie Trauung möglich»: drinnen or draussen (#79, ListingSql::FREE_CEREMONY).
        'Freie Trauung drinnen' => ['ceremony=free_ceremony'],
        'Freie Trauung draussen' => ['ceremony=free_ceremony_outdoor'],
        // The term chapel stands for a chapel or a church on site.
        'Kapelle / Kirche vor Ort' => ['ceremony=chapel'],
        'Party möglich' => ['party'],
        'Sperrstunde' => ['curfew'],
        'Nutzung' => ['usage=exclusive'],
        // Since #83 an alias on venues.catering (SearchCriteria::ALIAS_CODES): own caterer allowed.
        'Catering' => ['amenity=external_caterers'],
        'Ernährung' => ['dining=vegan', 'dining=halal', 'dining=kosher'],
        'Menü ab pro Gast' => ['menu'],
        // The sheet asks for «günstig» only; medium and exclusive come from issue #24, not from the workbook.
        'Preisniveau' => ['price=moderate', 'price=medium', 'price=exclusive'],
        // The tick, which a number of rooms sets too (#83, venues.overnight_rooms).
        'Zimmer vor Ort' => ['amenity=overnight'],
        'Garten' => ['surroundings=garden'],
        'Seeblick' => ['amenity=lake_view'],
        'Essen im Freien möglich' => ['amenity=outdoor_dining'],
        'Kinderraum / Spielecke' => ['kids'],
        'Spielplatz' => ['kids'],
        'Rollstuhlgängig' => ['amenity=wheelchair_access'],
        'Hund erlaubt' => ['amenity=dogs_allowed'],
        'ÖV-Anbindung' => ['access=station'],
    ];

    /** "ja" fields that are no list filter: the off-season offer is a page (a non-goal of the scope). */
    public const MISSING = [
        'Angebot Nebensaison / Freitag',
    ];

    /** Parameters that filter on no field: the name search (D-034) and the page. */
    public const NON_FIELD = ['q', 'page'];
}
