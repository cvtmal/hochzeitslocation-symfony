<?php

declare(strict_types=1);

namespace App\Cms\ValueObject;

/**
 * The location form by the 15 areas of the workbook «Ausstattung» (#79, R-14): for every field of the tab, the
 * editor card (a `VenueCard` value) or page (`page:<route>`) that holds it, and the form child that edits it.
 * A copy of the tab lives in tests/Fixtures/Cms/ausstattung.csv; FormAreasTest holds this table to it area by
 * area, builds each card's form and checks every path, and compares the value lists with the choice labels.
 * The editor's index "Felder nach Bereich" is rendered from it (`index()`).
 *
 * Field names are column B («Feld») without the trailing "*" of a required field; area names are column A
 * without the number. A path is a form child path, dots for nested children (`texts.de.ambience`, the `de`
 * row), `<group>` for a whole chip group or `<group>:<code>` for one term of it. A field edited by several
 * children has one entry per child, the first one being where its index link points.
 */
final readonly class FormAreas
{
    public const PAGE = 'page:';

    /** Area number → the name of column A. */
    public const AREAS = [
        1 => 'Grunddaten',
        2 => 'Kapazität und Räume',
        3 => 'Trauung',
        4 => 'Feier und Regeln',
        5 => 'Essen und Getränke',
        6 => 'Preise',
        7 => 'Übernachtung',
        8 => 'Paar und Service',
        9 => 'Umgebung',
        10 => 'Technik und Ausstattung',
        11 => 'Kinder',
        12 => 'Anreise und Zugang',
        13 => 'Dienstleister',
        14 => 'Fragen an die Location',
        15 => 'Medien und Kontakt',
    ];

    /** Area number → the tab's fields in tab order, each `[field, card value or page:<route>, path]`. */
    public const FIELDS = [
        1 => [
            ['Name', 'basics', 'name'],
            ['Firmenname (rechtlich)', 'billing', 'legalName'],
            ['Rechnungsadresse', 'billing', 'billingAddress'],
            ['Adresse (Strasse, PLZ, Ort)', 'address', 'town'],
            ['Adresse (Strasse, PLZ, Ort)', 'address', 'street'],
            ['Adresse (Strasse, PLZ, Ort)', 'address', 'canton'],
            ['Adresse (Strasse, PLZ, Ort)', 'address', 'lat'],
            ['Adresse (Strasse, PLZ, Ort)', 'address', 'lng'],
            ['Haupt-Art', 'terms', 'mainKind'],
            ['Haupt-Art', 'terms', 'texts.de.customKind'],
            ['Weitere Arten', 'terms', 'kind'],
            ['Lage', 'terms', 'setting'],
            ['Lage', 'terms', 'mainSetting'],
            ['See / Gegend', 'regions', 'stated'],
            ['Stil', 'terms', 'style'],
            ['Ambiente in einem Satz', 'wedding', 'texts.de.ambience'],
            ['Kurztext (Karte)', 'texts', 'texts.de.summary'],
            ['Beschreibung', 'texts', 'texts.de.description'],
            ['Sprachen des Teams', 'wedding', 'language'],
            ['Sprachen des Teams', 'wedding', 'texts.de.languagesOther'],
        ],
        2 => [
            ['Gäste Bankett max.', 'basics', 'capacityMax'],
            ['Gäste Bankett min.', 'basics', 'capacityMin'],
            ['Ideal für', 'basics', 'capacityIdealMin'],
            ['Ideal für', 'basics', 'capacityIdealMax'],
            ['Gäste Apéro max.', 'wedding', 'capacityStanding'],
            // Name, Beschreibung, Fläche, Bankett min./max., Apéro max., Tageslicht: the rooms island (#25, #83).
            ['Räume', self::PAGE.'admin_locations_rooms', ''],
            ['Tischformen', 'wedding', 'table_shape'],
            ['Tanzfläche', 'wedding', 'amenity:dance_floor'],
        ],
        3 => [
            ['Zivile Trauung vor Ort möglich', 'wedding', 'ceremony:civil_ceremony'],
            ['Offizielles Trauungslokal (Zivilstandsamt)', 'wedding', 'ceremony:registry_office'],
            ['Freie Trauung drinnen', 'wedding', 'ceremony:free_ceremony'],
            ['Freie Trauung draussen', 'wedding', 'ceremony:free_ceremony_outdoor'],
            ['Kapelle / Kirche vor Ort', 'wedding', 'ceremony:chapel'],
            ['Kirche in Gehdistanz', 'wedding', 'ceremony:church_nearby'],
            ['Schlechtwetter-Alternative', 'wedding', 'ceremony:rain_alternative'],
        ],
        4 => [
            ['Party möglich', 'wedding', 'party'],
            // «keine Sperrstunde» is the answer «Nein» of hasCurfew, «verlängerbar» its own yes/no.
            ['Sperrstunde', 'wedding', 'curfewAt'],
            ['Sperrstunde', 'wedding', 'hasCurfew'],
            ['Sperrstunde', 'wedding', 'curfewExtendable'],
            ['Hinweis zur Party', 'wedding', 'texts.de.partyNote'],
            ['Nutzung', 'wedding', 'usage'],
            ['Live-Band möglich (Starkstrom)', 'wedding', 'rules:live_band'],
            ['Hund erlaubt', 'wedding', 'amenity:dogs_allowed'],
            ['Kerzen erlaubt', 'wedding', 'rules:candles'],
            ['Feuerwerk / Wunderkerzen erlaubt', 'wedding', 'rules:fireworks'],
            ['Konfetti / Reis werfen erlaubt', 'wedding', 'rules:confetti'],
        ],
        5 => [
            ['Catering', 'wedding', 'catering'],
            ['Gebühr für eigenen Caterer', 'prices', 'externalCatererFee'],
            // The number carries the detail, the tick the yes/no fact the filters read (#83 G2).
            ['Zapfengeld', 'wedding', 'corkageChf'],
            ['Zapfengeld', 'wedding', 'amenity:corkage'],
            ['Getränkepauschale möglich', 'wedding', 'dining:drinks_flat_rate'],
            ['Eigene Hochzeitstorte erlaubt', 'wedding', 'dining:wedding_cake'],
            ['Buffet möglich', 'wedding', 'dining:buffet'],
            ['Grill / BBQ', 'wedding', 'dining:grill'],
            ['Regional und saisonal', 'wedding', 'dining:regional_seasonal'],
            ['Flying Dinner / Fingerfood', 'wedding', 'dining:flying_dinner'],
            ['Mitternachtssnack', 'wedding', 'dining:midnight_snack'],
            ['Brunch am Tag danach', 'wedding', 'dining:next_day_brunch'],
            ['Ernährung', 'wedding', 'dining:vegetarian'],
            ['Ernährung', 'wedding', 'dining:vegan'],
            ['Ernährung', 'wedding', 'dining:gluten_free'],
            ['Ernährung', 'wedding', 'dining:allergy_friendly'],
            ['Ernährung', 'wedding', 'dining:halal'],
            ['Ernährung', 'wedding', 'dining:kosher'],
            ['Ernährung', 'wedding', 'dining:lactose_free'],
            ['Ernährung', 'wedding', 'dining:organic'],
            ['Ernährung', 'wedding', 'dining:diabetic'],
            ['Ernährung', 'wedding', 'dining:no_pork'],
            ['Kindermenü', 'wedding', 'dining:kids_menu'],
        ],
        6 => [
            ['Saalmiete von–bis', 'prices', 'roomRentFrom'],
            ['Saalmiete von–bis', 'prices', 'roomRentTo'],
            ['Menü ab pro Gast', 'prices', 'menuFrom'],
            ['Mindestumsatz', 'prices', 'minimumSpend'],
            ['Preisniveau', 'prices', 'priceLevel'],
            ['Hochzeitspakete', 'wedding_packages', 'rows'],
            ['Angebot Nebensaison / Freitag', 'offer', 'offerTexts.de'],
            ['Angebot Nebensaison / Freitag', 'offer', 'offerFrom'],
            ['Angebot Nebensaison / Freitag', 'offer', 'offerUntil'],
        ],
        7 => [
            ['Zimmer vor Ort', 'wedding', 'overnightRooms'],
            ['Zimmer vor Ort', 'wedding', 'amenity:overnight'],
            ['Hochzeitssuite', 'wedding', 'amenity:wedding_suite'],
            ['Hotel in der Nähe', 'wedding', 'hotelNearbyKm'],
        ],
        8 => [
            ['Raum zum Umziehen für das Paar', 'wedding', 'service:changing_room'],
            ['Hochzeitskoordinator vor Ort', 'wedding', 'service:coordinator'],
            ['Deko inklusive', 'wedding', 'service:decoration_included'],
            ['Tische und Stühle inklusive', 'wedding', 'service:furniture_included'],
        ],
        9 => [
            ['Garten', 'terms', 'surroundings:garden'],
            ['Terrasse', 'terms', 'surroundings:terrace'],
            ['Seeblick', 'wedding', 'amenity:lake_view'],
            ['Panoramablick', 'wedding', 'amenity:panorama'],
            ['Essen im Freien möglich', 'wedding', 'amenity:outdoor_dining'],
            ['Platz für Apéro draussen', 'terms', 'surroundings:outdoor_apero'],
            ['Platz für ein Zelt', 'wedding', 'amenity:tent'],
        ],
        10 => [
            ['Musik- und Tonanlage', 'terms', 'technology:sound_system'],
            ['Lichtanlage', 'terms', 'technology:lighting_system'],
            ['Beamer / Leinwand', 'terms', 'technology:projector_screen'],
            ['Mikrofon', 'terms', 'technology:microphone'],
            ['Bühne', 'terms', 'infrastructure:stage'],
            ['WLAN', 'terms', 'infrastructure:wifi'],
            ['Klimaanlage', 'terms', 'infrastructure:air_conditioning'],
            ['Garderobe', 'terms', 'infrastructure:cloakroom'],
            ['Eigene Küche', 'terms', 'infrastructure:own_kitchen'],
        ],
        11 => [
            ['Kinderraum / Spielecke', 'wedding', 'amenity:kids_room'],
            ['Spielplatz', 'terms', 'surroundings:playground'],
            ['Kinderbetreuung möglich', 'wedding', 'amenity:childcare'],
        ],
        12 => [
            ['Rollstuhlgängig', 'wedding', 'amenity:wheelchair_access'],
            ['Parkplätze', 'wedding', 'parkingSpaces'],
            ['Parkplätze', 'wedding', 'parkingFree'],
            ['Parkplätze', 'wedding', 'amenity:parking'],
            ['Hinweis Parkieren / Anfahrt', 'texts', 'texts.de.parkingText'],
            ['Shuttle möglich', 'wedding', 'amenity:shuttle'],
            ['Distanzen Bahnhof, Autobahn, Flughafen', 'address', 'stationKm'],
            ['Distanzen Bahnhof, Autobahn, Flughafen', 'address', 'stationName'],
            ['Distanzen Bahnhof, Autobahn, Flughafen', 'address', 'highwayKm'],
            ['Distanzen Bahnhof, Autobahn, Flughafen', 'address', 'highwayName'],
            ['Distanzen Bahnhof, Autobahn, Flughafen', 'address', 'airportKm'],
            ['Distanzen Bahnhof, Autobahn, Flughafen', 'address', 'airportName'],
            ['ÖV-Anbindung', 'address', 'stationKm'],
        ],
        13 => [
            ['Partner-Dienstleister', 'partners', 'rows'],
        ],
        14 => [
            ['Was ist bei euch einzigartig?', 'story', 'answers.de.answerUnique'],
            ['Wo ist der schönste Fotospot?', 'story', 'answers.de.answerPhotoSpot'],
            ['Euer Tipp für Paare', 'story', 'answers.de.answerTip'],
        ],
        15 => [
            ['Fotos', self::PAGE.'admin_locations_photos', ''],
            ['Video', 'story', 'videoUrl'],
            ['PDFs (Menüs, Grundriss, Broschüre)', self::PAGE.'admin_locations_documents', ''],
            ['Google Place ID', 'google', 'placeId'],
            ['Telefon, Website, Instagram', 'contact', 'phone'],
            ['Telefon, Website, Instagram', 'contact', 'website'],
            ['Telefon, Website, Instagram', 'contact', 'instagram'],
            ['Anfrage-E-Mail', 'contact', 'inquiryEmail'],
            ['Kontaktperson', 'contact', 'contactPerson'],
            ['Kontaktperson', 'contact', 'salutation'],
            ['Häufige Fragen', 'faq', 'rows'],
        ],
    ];

    /**
     * Fields of the tab whose type or values the editor does not have yet → [cycle that brings them, reason].
     * Empty since #85 (geo-auto) registered the address, the distances and «ÖV-Anbindung» (the station distance);
     * #83 (form-cleanup, R-15) gave its rows their shape, «Häufige Fragen» the card `faq`.
     *
     * @var array<string, array{int, string}>
     */
    public const PENDING = [];

    /**
     * The index "Felder nach Bereich": the areas in tab order, each with its fields (once each) and the link
     * `$href` makes of the field's first target, null for plain text.
     *
     * @param callable(string): ?string $href a card value or `page:<route>` → URL, or null
     *
     * @return list<array{name: string, fields: list<array{name: string, href: ?string}>}>
     */
    public static function index(callable $href): array
    {
        $index = [];
        foreach (self::AREAS as $area => $name) {
            $fields = [];
            foreach (self::FIELDS[$area] as [$field, $target]) {
                $fields[$field] ??= ['name' => $field, 'href' => $href($target)];
            }
            $index[] = ['name' => $name, 'fields' => array_values($fields)];
        }

        return $index;
    }
}
