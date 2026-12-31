<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use App\Media\ValueObject\ImageVariants;
use App\Media\ValueObject\Picture;
use App\Shared\Translation\EnabledLocale;
use App\Shared\Translation\TranslationJoin;
use App\Venues\ValueObject\Access;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\InstagramProfile;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartnerCategory;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\PriceUnit;
use App\Venues\ValueObject\Seating;
use App\Venues\ValueObject\Term;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenuePlace;
use App\Venues\ValueObject\VideoLink;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The venue detail page (`venue_show`, #8): which venue a slug points at, everything the page
 * renders, and — separately, for the phone reveal only — the phone number.
 *
 * The page costs four queries: resolveSlug() (1) and detail() (3: the venue with its terms,
 * documents, regions, Hochzeitspakete and partners as `jsonb_agg` sub-selects; the rooms; all photos).
 */
final class VenueDetailQuery
{
    /**
     * Published = status published and a translation in the default locale. The same
     * predicate as App\Search\ReadModel\ListingSql (Venues may not import Search, S2), so the
     * listing and the detail page agree on which venues exist.
     */
    private const PUBLISHED = "v.status = 'published' AND EXISTS (SELECT 1 FROM venue_translations dt WHERE dt.venue_id = v.id AND dt.locale = :default_locale)";

    /**
     * «Von Profis empfohlen» (#22): a report about the venue is published. The same rule as
     * App\Search\ReadModel\ExpertReportQuery::VENUE_IS_RECOMMENDED, on Cms's table by SQL.
     */
    private const EXPERT_RECOMMENDED = 'EXISTS (SELECT 1 FROM expert_reports er WHERE er.venue_id = v.id AND er.published_on <= :today)';

    /** DP-7 with S18's classification: Art, Lage, Stil │ Infrastruktur, Technik, Umgebung (#83 struck Geeignet für and Mobiliar). */
    private const FACT_GROUP_ORDER = [
        TermGroup::Kind,
        TermGroup::Setting,
        TermGroup::Style,
        TermGroup::Infrastructure,
        TermGroup::Technology,
        TermGroup::Surroundings,
    ];

    /**
     * The term fields that «Ausstattung» marks "Standard" (rows 15 and 19, research D10; #79 rows 21,
     * 36–38 and 42): the team's languages and the table shapes (whole groups), Zapfengeld, candles,
     * fireworks, confetti and the drinks flat rate. Field metadata, not a package rule: whether they
     * show is Package::showsStandardFields(). The other Standard fields (#79: the external caterer's
     * fee, the offer; #83: the Zapfengeld amount beside its tick) are columns, cut in detail().
     */
    private const STANDARD_FIELD_GROUPS = [TermGroup::Language, TermGroup::TableShape];
    private const STANDARD_FIELD_TERMS = [
        [TermGroup::Amenity, 'corkage'],
        [TermGroup::Rules, 'candles'],
        [TermGroup::Rules, 'fireworks'],
        [TermGroup::Rules, 'confetti'],
        [TermGroup::Dining, 'drinks_flat_rate'],
    ];

    /** The order of a room's capacity lines (D3, as on the original). */
    private const SEATING_ORDER = [Seating::Banquet, Seating::Apero];

    public function __construct(
        private readonly Connection $connection,
        private readonly TranslationJoin $translationJoin,
        private readonly EnabledLocale $enabledLocale,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * A current slug (`venue_translations`) wins over a history slug (`venue_slug_history`).
     * One query.
     */
    public function resolveSlug(string $slug, string $locale): ?SlugMatch
    {
        $current = $this->translationJoin->localized('venue_translations', 'venue_id', 'v.id', 'cur');
        $published = self::PUBLISHED;

        $row = $this->connection->fetchAssociative(
            <<<SQL
                SELECT m.venue_id, v.number, v.name, m.is_current, cur.slug AS current_slug, ({$published}) AS is_published
                FROM (
                    SELECT venue_id, TRUE AS is_current FROM venue_translations WHERE locale = :locale AND slug = :slug
                    UNION ALL
                    SELECT venue_id, FALSE AS is_current FROM venue_slug_history WHERE locale = :locale AND slug = :slug
                ) m
                JOIN venues v ON v.id = m.venue_id
                {$current}
                ORDER BY m.is_current DESC
                LIMIT 1
                SQL,
            ['slug' => $slug, 'locale' => $locale, 'default_locale' => $this->enabledLocale->default()]
                + $this->translationJoin->parameters($locale),
        );
        if (false === $row) {
            return null;
        }

        \assert(\is_string($row['venue_id']));
        \assert(\is_int($row['number']));
        \assert(\is_string($row['name']));
        \assert(\is_bool($row['is_current']));
        \assert(\is_bool($row['is_published']));
        \assert(null === $row['current_slug'] || \is_string($row['current_slug']));

        // A venue without any translation row has no current slug; it is unpublished anyway.
        return new SlugMatch(
            $row['venue_id'],
            $row['number'],
            $row['name'],
            $row['current_slug'] ?? $slug,
            $row['is_current'],
            $row['is_published'] && null !== $row['current_slug'],
        );
    }

    /**
     * The venue with this number (`venues.number`), or null when there is none. By default only
     * a published venue counts; `$includeUnpublished` lets the CMS preview (#24) render a draft
     * with the same page. Either way the venue needs a translation row in the requested or the
     * default locale (slug and summary are part of the page), so a venue without any of the
     * two gives null as well. Three queries (one when the venue is missing, two when the package
     * hides the rooms).
     *
     * The package (S19, R-8) cuts the data here, once, through Package's methods: rooms and their
     * photos, the gallery beyond photoLimit(), documents beyond documentLimit(), contact data
     * (phone, e-mail, website, Instagram, contact person), the Google place ID, the "Standard"
     * fields, the prices with the Preisniveau, the video, and Hochzeitspakete and partners beyond
     * weddingPackageLimit() and partnerLimit() are left out when the package does not show them (#77),
     * and so are the venue's own FAQ entries (`venue_faq_entries`) without showsFaq().
     * The three answers show for every package. The inquiry form does not depend
     * on the package: `acceptsInquiries` says only whether the venue has an inquiry address.
     */
    public function detail(int $number, string $locale, bool $includeUnpublished = false): ?VenueDetail
    {
        $translation = $this->translationJoin->localized('venue_translations', 'venue_id', 'v.id', 't');
        $documentTranslation = $this->translationJoin->localized('venue_document_translations', 'venue_document_id', 'd.id', 'dtr');
        $published = $includeUnpublished ? 'TRUE' : self::PUBLISHED;
        $expertRecommended = self::EXPERT_RECOMMENDED;
        $today = $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Zurich'))->format('Y-m-d');
        $params = ['number' => $number, 'today' => $today] + $this->translationJoin->parameters($locale);

        $row = $this->connection->fetchAssociative(
            <<<SQL
                SELECT v.id, v.number, v.name, v.package, v.award, v.main_kind, v.apero_location,
                    v.capacity_min, v.capacity_max, v.capacity_ideal_min, v.capacity_ideal_max, v.street, v.zip,
                    tw.name AS town_name, v.canton_code, v.lat, v.lng,
                    v.distance_station_km, v.station_name, v.distance_highway_km, v.highway_name,
                    v.distance_airport_km, v.airport_name,
                    v.phone IS NOT NULL AS has_phone, v.inquiry_email, v.website, v.contact_person, v.hosts_photo,
                    v.catering, v.corkage_rappen, v.overnight_rooms, v.parking_spaces, v.parking_free,
                    v.price_level, v.capacity_standing, v.party, v.has_curfew,
                    to_char(v.curfew_at, 'HH24:MI') AS curfew_at, v.instagram, v.coordinates_from_town,
                    v.google_place_id, v.google_rating_hidden,
                    v.room_rent_from_rappen, v.room_rent_to_rappen, v.menu_from_rappen, v.minimum_spend_rappen, v.video_url,
                    v.curfew_extendable, v.hotel_nearby_km, v.external_caterer_fee_rappen,
                    to_char(v.offer_from, 'YYYY-MM-DD') AS offer_from, to_char(v.offer_until, 'YYYY-MM-DD') AS offer_until,
                    (v.offer_until IS NULL OR v.offer_until >= CURRENT_DATE) AS offer_current, t.offer_text,
                    t.slug, t.summary, t.description, t.meta_description, t.parking_text,
                    t.ambience, t.party_note, t.region, t.custom_kind, t.languages_other,
                    t.answer_unique, t.answer_photo_spot, t.answer_tip,
                    (SELECT COALESCE(jsonb_agg(jsonb_build_object('group', vt.term_group, 'code', vt.term_code, 'main', vt.is_main)
                            ORDER BY tt.position), '[]'::jsonb)
                        FROM venue_terms vt
                        JOIN taxonomy_terms tt ON tt.term_group = vt.term_group AND tt.code = vt.term_code
                        WHERE vt.venue_id = v.id) AS terms,
                    (SELECT COALESCE(jsonb_agg(jsonb_build_object('id', d.id, 'title', dtr.title) ORDER BY d.position), '[]'::jsonb)
                        FROM venue_documents d
                        {$documentTranslation}
                        WHERE d.venue_id = v.id AND dtr.title IS NOT NULL) AS documents,
                    (SELECT COALESCE(jsonb_agg(jsonb_build_object('slug', r.slug, 'name', r.name, 'primary', vr.is_primary)
                            ORDER BY vr.is_primary DESC, r.name, r.slug), '[]'::jsonb)
                        FROM venue_regions vr
                        JOIN regions r ON r.id = vr.region_id
                        WHERE vr.venue_id = v.id) AS regions,
                    (SELECT COALESCE(jsonb_agg(jsonb_build_object('title', wp.title, 'price_rappen', wp.price_rappen,
                            'price_unit', wp.price_unit, 'content', wp.content, 'min_guests', wp.min_guests) ORDER BY wp.position), '[]'::jsonb)
                        FROM venue_wedding_packages wp
                        WHERE wp.venue_id = v.id) AS wedding_packages,
                    (SELECT COALESCE(jsonb_agg(jsonb_build_object('category', vp.category, 'name', vp.name, 'website', vp.website)
                            ORDER BY vp.position), '[]'::jsonb)
                        FROM venue_partners vp
                        WHERE vp.venue_id = v.id) AS partners,
                    (SELECT COALESCE(jsonb_agg(jsonb_build_object('question', fe.question, 'answer', fe.answer)
                            ORDER BY fe.position), '[]'::jsonb)
                        FROM venue_faq_entries fe
                        WHERE fe.venue_id = v.id) AS faq_entries,
                    {$expertRecommended} AS expert_recommended
                FROM venues v
                LEFT JOIN towns tw ON tw.id = v.town_id
                {$translation}
                WHERE v.number = :number AND t.slug IS NOT NULL AND {$published}
                SQL,
            $params + ($includeUnpublished ? [] : ['default_locale' => $this->enabledLocale->default()]),
        );
        if (false === $row) {
            return null;
        }

        \assert(\is_string($row['id']));
        \assert(\is_int($row['number']));
        \assert(\is_string($row['name']));
        \assert(\is_string($row['package']));
        \assert(null === $row['award'] || \is_string($row['award']));
        \assert(null === $row['main_kind'] || \is_string($row['main_kind']));
        \assert(\is_bool($row['apero_location']));
        \assert(\is_string($row['slug']));
        \assert(\is_string($row['summary']));
        \assert(null === $row['zip'] || \is_string($row['zip']));
        \assert(null === $row['town_name'] || \is_string($row['town_name']));
        \assert(null === $row['canton_code'] || \is_string($row['canton_code']));
        \assert(null === $row['region'] || \is_string($row['region']));
        \assert(\is_int($row['capacity_max']));
        \assert(null === $row['capacity_min'] || \is_int($row['capacity_min']));
        \assert(null === $row['capacity_ideal_min'] || \is_int($row['capacity_ideal_min']));
        \assert(null === $row['capacity_ideal_max'] || \is_int($row['capacity_ideal_max']));
        \assert(\is_bool($row['has_phone']));
        \assert(\is_string($row['terms']));
        \assert(\is_string($row['documents']));
        \assert(\is_string($row['regions']));
        \assert(\is_string($row['wedding_packages']));
        \assert(\is_string($row['partners']));
        \assert(\is_string($row['faq_entries']));
        \assert(\is_bool($row['expert_recommended']));

        $venueId = $row['id'];
        // The package decides what the profile shows (S19, R-8): hidden data is never loaded or passed on.
        $package = Package::from($row['package']);
        $showsContact = $package->showsContact();
        $inquiryEmail = self::nullableString($row['inquiry_email']);
        $mainKind = null === $row['main_kind'] ? null : VenueKind::from($row['main_kind']);
        $terms = self::decode($row['terms']);
        if (!$package->showsStandardFields()) {
            $terms = self::withoutStandardFields($terms);
        }
        [$mainSetting, $factGroups, $termsByGroup] = $this->terms($terms, $mainKind);
        $rooms = $package->showsRooms() ? $this->rooms($venueId, $locale) : [];
        [$venuePhotos, $roomPhotos] = $this->photos($venueId, $row['number'], $row['name'], $rooms, $locale);
        $photoLimit = $package->photoLimit();
        if (null !== $photoLimit) {
            $venuePhotos = \array_slice($venuePhotos, 0, $photoLimit);
        }
        $documents = self::documents(self::decode($row['documents']));
        $documentLimit = $package->documentLimit();
        if (null !== $documentLimit) {
            $documents = \array_slice($documents, 0, $documentLimit);
        }
        [$primaryRegion, $regionNames] = self::regions(self::decode($row['regions']));
        $showsPrices = $package->showsPrices();
        $showsStandardFields = $package->showsStandardFields();

        return new VenueDetail(
            id: $row['id'],
            number: $row['number'],
            name: $row['name'],
            package: $package,
            award: null === $row['award'] ? null : Award::from($row['award']),
            slug: $row['slug'],
            summary: $row['summary'],
            description: self::nullableString($row['description']),
            metaDescription: self::nullableString($row['meta_description']),
            street: self::nullableString($row['street']),
            zip: $row['zip'],
            place: VenuePlace::of($row['town_name'], $row['canton_code'], $row['region']),
            lat: self::nullableFloat($row['lat']),
            lng: self::nullableFloat($row['lng']),
            capacityMin: $row['capacity_min'],
            capacityMax: $row['capacity_max'],
            capacityIdealMin: $row['capacity_ideal_min'],
            capacityIdealMax: $row['capacity_ideal_max'],
            mainKind: $mainKind,
            customKind: VenueKind::Special === $mainKind ? self::nullableString($row['custom_kind']) : null,
            mainSetting: $mainSetting,
            factGroups: $factGroups,
            aperoLocation: $row['apero_location'],
            parkingText: self::nullableString($row['parking_text']),
            distances: self::distances($row),
            hasPhone: $showsContact && $row['has_phone'],
            acceptsInquiries: null !== $inquiryEmail,
            email: $showsContact ? $inquiryEmail : null,
            website: $showsContact ? self::nullableString($row['website']) : null,
            contactPerson: $showsContact ? self::nullableString($row['contact_person']) : null,
            documents: $documents,
            rooms: array_map(
                static fn (DetailRoom $room): DetailRoom => isset($roomPhotos[$room->id]) ? $room->withPhoto($roomPhotos[$room->id]) : $room,
                $rooms,
            ),
            photos: $venuePhotos,
            wedding: self::wedding($row, $termsByGroup, $showsPrices, $showsStandardFields),
            prices: $showsPrices ? self::prices($row, $showsStandardFields) : null,
            weddingPackages: self::limited(self::weddingPackages(self::decode($row['wedding_packages'])), $package->weddingPackageLimit()),
            highlightsWeddingPackages: $package->highlightsWeddingPackages(),
            partners: self::limited(self::partners(self::decode($row['partners'])), $package->partnerLimit()),
            video: $package->showsVideo() ? self::video($row['video_url']) : null,
            story: new DetailStory(
                self::nullableString($row['answer_unique']),
                self::nullableString($row['answer_photo_spot']),
                self::nullableString($row['answer_tip']),
            ),
            instagram: $showsContact ? InstagramProfile::fromInput(self::nullableString($row['instagram']))?->url() : null,
            coordinatesFromTown: (bool) $row['coordinates_from_town'],
            googlePlaceId: $package->showsGoogleRating() ? self::nullableString($row['google_place_id']) : null,
            googleRatingHidden: (bool) $row['google_rating_hidden'],
            primaryRegion: $primaryRegion,
            regionNames: $regionNames,
            offer: $showsStandardFields ? self::offer($row) : null,
            faqEntries: $package->showsFaq() ? self::faqEntries(self::decode($row['faq_entries'])) : [],
            expertRecommended: $row['expert_recommended'],
            hostsPhoto: Picture::fromStored(
                $row['number'],
                self::nullableString($row['hosts_photo']),
                $this->translator->trans('detail.contact.hosts_photo_alt', ['name' => $row['name']], 'venues', $locale),
            ),
        );
    }

    /**
     * The E.164 phone number of a published venue whose package shows contact data, for the
     * phone reveal only. One query.
     */
    public function phone(string $venueId): ?string
    {
        if (!Uuid::isValid($venueId)) {
            return null;
        }
        $published = self::PUBLISHED;

        $row = $this->connection->fetchAssociative(
            "SELECT v.phone, v.package FROM venues v WHERE v.id = :id AND {$published}",
            ['id' => $venueId, 'default_locale' => $this->enabledLocale->default()],
        );
        if (false === $row || !\is_string($row['package']) || !Package::from($row['package'])->showsContact()) {
            return null;
        }

        return \is_string($row['phone']) ? $row['phone'] : null;
    }

    /**
     * The row "Art" leads with the Haupt-Art (`venues.main_kind`), then the weitere Arten (terms of
     * the group `kind`, which never carry `is_main`); a venue with a Haupt-Art alone still has the row.
     *
     * @param list<mixed> $terms decoded `{group, code, main}` objects in taxonomy position order
     *
     * @return array{?Term, list<DetailFactGroup>, array<string, list<Term>>} the main setting, the fact groups, every group by TermGroup value
     */
    private function terms(array $terms, ?VenueKind $mainKind): array
    {
        $mainSetting = null;
        $byGroup = [];
        foreach ($terms as $item) {
            \assert(\is_array($item) && \is_string($item['group']) && \is_string($item['code']) && \is_bool($item['main']));
            $term = new Term(TermGroup::from($item['group']), $item['code']);
            $byGroup[$term->group->value][] = $term;
            if ($item['main'] && TermGroup::Setting === $term->group) {
                $mainSetting = $term;
            }
        }

        $facts = $byGroup;
        if (null !== $mainKind) {
            $facts[TermGroup::Kind->value] = [
                new Term(TermGroup::Kind, $mainKind->value),
                ...array_filter($byGroup[TermGroup::Kind->value] ?? [], static fn (Term $term): bool => $term->code !== $mainKind->value),
            ];
        }

        $groups = [];
        foreach (self::FACT_GROUP_ORDER as $group) {
            if (isset($facts[$group->value])) {
                $groups[] = new DetailFactGroup($group, $facts[$group->value]);
            }
        }

        return [$mainSetting, $groups, $byGroup];
    }

    /**
     * The decoded terms without the "Standard" fields, for a package that does not show them.
     *
     * @param list<mixed> $terms decoded `{group, code, main}` objects
     *
     * @return list<mixed>
     */
    private static function withoutStandardFields(array $terms): array
    {
        return array_values(array_filter($terms, static function (mixed $item): bool {
            \assert(\is_array($item) && \is_string($item['group']) && \is_string($item['code']));
            foreach (self::STANDARD_FIELD_GROUPS as $group) {
                if ($group->value === $item['group']) {
                    return false;
                }
            }
            foreach (self::STANDARD_FIELD_TERMS as [$group, $code]) {
                if ($group->value === $item['group'] && $code === $item['code']) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * The terms of the owner groups are never fact groups: _facts renders every group it gets.
     * The Preisniveau is a price (#77, D1): it is left out when the package does not show prices.
     * The Zapfengeld amount is a "Standard" field like its tick `amenity.corkage` (#83): left out
     * when the package does not show those, so the amount never shows without the tick.
     *
     * @param array<string, mixed>      $row
     * @param array<string, list<Term>> $byGroup
     */
    private static function wedding(array $row, array $byGroup, bool $showsPrices, bool $showsStandardFields): DetailWedding
    {
        \assert(null === $row['has_curfew'] || \is_bool($row['has_curfew']));
        \assert(null === $row['curfew_extendable'] || \is_bool($row['curfew_extendable']));
        \assert(null === $row['parking_free'] || \is_bool($row['parking_free']));
        $priceLevel = $showsPrices ? self::nullableString($row['price_level']) : null;
        $party = self::nullableString($row['party']);
        $catering = self::nullableString($row['catering']);

        return new DetailWedding(
            priceLevel: null === $priceLevel ? null : PriceLevel::from($priceLevel),
            ambience: self::nullableString($row['ambience']),
            capacityStanding: self::nullableInt($row['capacity_standing']),
            party: null === $party ? null : PartyAllowed::from($party),
            hasCurfew: $row['has_curfew'],
            curfewAt: self::nullableString($row['curfew_at']),
            partyNote: self::nullableString($row['party_note']),
            ceremony: $byGroup[TermGroup::Ceremony->value] ?? [],
            amenities: $byGroup[TermGroup::Amenity->value] ?? [],
            dining: $byGroup[TermGroup::Dining->value] ?? [],
            usage: $byGroup[TermGroup::Usage->value] ?? [],
            languages: $byGroup[TermGroup::Language->value] ?? [],
            tableShapes: $byGroup[TermGroup::TableShape->value] ?? [],
            rules: $byGroup[TermGroup::Rules->value] ?? [],
            services: $byGroup[TermGroup::Service->value] ?? [],
            // "verlängerbar" belongs to a curfew: without one it is no fact of its own.
            curfewExtendable: true === $row['has_curfew'] ? $row['curfew_extendable'] : null,
            hotelNearbyKm: self::nullableFloat($row['hotel_nearby_km']),
            catering: null === $catering ? null : Catering::from($catering),
            corkage: $showsStandardFields ? self::francs($row['corkage_rappen']) : null,
            overnightRooms: self::nullableInt($row['overnight_rooms']),
            parkingSpaces: self::nullableInt($row['parking_spaces']),
            parkingFree: $row['parking_free'],
            languagesOther: $showsStandardFields ? self::nullableString($row['languages_other']) : null,
        );
    }

    /**
     * @return list<DetailRoom> without photos; detail() adds them
     */
    private function rooms(string $venueId, string $locale): array
    {
        $translation = $this->translationJoin->localized('room_translations', 'room_id', 'r.id', 'rt');

        $rows = $this->connection->fetchAllAssociative(
            <<<SQL
                SELECT r.id, r.area_m2, r.daylight, r.capacity_banquet_min, r.capacity_banquet_max, r.capacity_apero_max,
                    rt.name, rt.description
                FROM rooms r
                {$translation}
                WHERE r.venue_id = :id AND rt.name IS NOT NULL
                ORDER BY r.position
                SQL,
            ['id' => $venueId] + $this->translationJoin->parameters($locale),
        );

        return array_map(static function (array $row): DetailRoom {
            \assert(\is_string($row['id']));
            \assert(\is_string($row['name']));
            \assert(null === $row['daylight'] || \is_bool($row['daylight']));

            $seatings = [];
            foreach (self::SEATING_ORDER as $seating) {
                $max = self::nullableInt($row['capacity_'.$seating->value.'_max']);
                if (null !== $max) {
                    // The apéro has a maximum only (#83, Seating::hasMinimum()).
                    $min = $seating->hasMinimum() ? self::nullableInt($row['capacity_'.$seating->value.'_min']) : null;
                    $seatings[] = new DetailSeating($seating, $min, $max);
                }
            }

            return new DetailRoom(
                $row['id'],
                $row['name'],
                self::nullableString($row['description']),
                self::nullableInt($row['area_m2']),
                $row['daylight'],
                $seatings,
                null,
            );
        }, $rows);
    }

    /**
     * All photos of the venue in one query: the venue-level ones in position order, and the
     * lowest-position photo of each room in `$rooms` (none when the package hides the rooms,
     * because a photo of a room not passed in is skipped).
     *
     * @param list<DetailRoom> $rooms
     *
     * @return array{list<Picture>, array<string, Picture>}
     */
    private function photos(string $venueId, int $venueNumber, string $venueName, array $rooms, string $locale): array
    {
        $translation = $this->translationJoin->localized('venue_photo_translations', 'venue_photo_id', 'p.id', 'pt');

        $rows = $this->connection->fetchAllAssociative(
            <<<SQL
                SELECT p.id, p.room_id, p.position, p.width, p.height, p.dominant_color, p.variants, pt.alt
                FROM venue_photos p
                {$translation}
                WHERE p.venue_id = :id
                ORDER BY p.room_id NULLS FIRST, p.position
                SQL,
            ['id' => $venueId] + $this->translationJoin->parameters($locale),
        );

        $roomNames = [];
        foreach ($rooms as $room) {
            $roomNames[$room->id] = $room->name;
        }

        $venuePhotos = [];
        $roomPhotos = [];
        foreach ($rows as $row) {
            \assert(\is_string($row['id']));
            \assert(null === $row['room_id'] || \is_string($row['room_id']));
            \assert(\is_int($row['position']));
            \assert(\is_int($row['width']));
            \assert(\is_int($row['height']));
            \assert(\is_string($row['dominant_color']));
            \assert(\is_string($row['variants']));
            \assert(null === $row['alt'] || \is_string($row['alt']));

            $roomId = $row['room_id'];
            if (null !== $roomId && (isset($roomPhotos[$roomId]) || !isset($roomNames[$roomId]))) {
                continue;
            }
            $alt = $row['alt'] ?? $this->translator->trans(
                'picture.alt_fallback',
                ['name' => null === $roomId ? $venueName : $roomNames[$roomId], 'position' => $row['position']],
                'media',
                $locale,
            );
            $picture = new Picture($venueNumber, $row['id'], $row['width'], $row['height'], $row['dominant_color'], ImageVariants::fromJson($row['variants']), $alt);

            if (null === $roomId) {
                $venuePhotos[] = $picture;
            } else {
                $roomPhotos[$roomId] = $picture;
            }
        }

        return [$venuePhotos, $roomPhotos];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return list<DetailDistance>
     */
    private static function distances(array $row): array
    {
        $distances = [];
        foreach (Access::cases() as $access) {
            $km = self::nullableFloat($row['distance_'.$access->value.'_km']);
            if (null !== $km) {
                $name = self::nullableString($row[$access->value.'_name']);
                if (Access::Airport === $access && null !== $name) {
                    // The sentence says «bis Flughafen {name}», and the imported airports carry the word too.
                    $name = preg_replace('/^Flughafen\s+/u', '', $name);
                }
                $distances[] = new DetailDistance($access, $km, $name);
            }
        }

        return $distances;
    }

    /**
     * @param list<mixed> $documents
     *
     * @return list<DetailDocument>
     */
    private static function documents(array $documents): array
    {
        return array_map(static function (mixed $item): DetailDocument {
            \assert(\is_array($item) && \is_string($item['id']) && \is_string($item['title']));

            return new DetailDocument($item['id'], $item['title']);
        }, $documents);
    }

    /**
     * The external caterer's fee is a "Standard" field (#79): null unless the package shows them.
     *
     * @param array<string, mixed> $row
     */
    private static function prices(array $row, bool $showsStandardFields): DetailPrices
    {
        return new DetailPrices(
            self::francs($row['room_rent_from_rappen']),
            self::francs($row['room_rent_to_rappen']),
            self::francs($row['menu_from_rappen']),
            self::francs($row['minimum_spend_rappen']),
            $showsStandardFields ? self::francs($row['external_caterer_fee_rappen']) : null,
        );
    }

    /**
     * The offer (#79, D12): a text in the page's locale (or the default's) and a period that has not
     * ended (`offer_until` NULL or today or later, decided in SQL). A period without a text is no offer.
     *
     * @param array<string, mixed> $row
     */
    private static function offer(array $row): ?DetailOffer
    {
        \assert(\is_bool($row['offer_current']));
        $text = self::nullableString($row['offer_text']);
        if (null === $text || !$row['offer_current']) {
            return null;
        }

        return new DetailOffer($text, self::day($row['offer_from']), self::day($row['offer_until']));
    }

    /**
     * A `YYYY-MM-DD` day at midnight, or null.
     */
    private static function day(mixed $value): ?\DateTimeImmutable
    {
        $value = self::nullableString($value);
        if (null === $value) {
            return null;
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        \assert(false !== $day);

        return $day;
    }

    /**
     * @param list<mixed> $packages decoded `{title, price_rappen, price_unit, content, min_guests}` objects in position order
     *
     * @return list<DetailWeddingPackage>
     */
    private static function weddingPackages(array $packages): array
    {
        return array_map(static function (mixed $item): DetailWeddingPackage {
            \assert(\is_array($item) && \is_string($item['title']) && \is_int($item['price_rappen']) && \is_string($item['price_unit']));

            return new DetailWeddingPackage(
                $item['title'],
                intdiv($item['price_rappen'], 100),
                PriceUnit::from($item['price_unit']),
                self::nullableString($item['content']),
                self::nullableInt($item['min_guests']),
            );
        }, $packages);
    }

    /**
     * @param list<mixed> $partners decoded `{category, name, website}` objects in position order
     *
     * @return list<DetailPartner>
     */
    private static function partners(array $partners): array
    {
        return array_map(static function (mixed $item): DetailPartner {
            \assert(\is_array($item) && \is_string($item['category']) && \is_string($item['name']));

            return new DetailPartner(PartnerCategory::from($item['category']), $item['name'], self::nullableString($item['website']));
        }, $partners);
    }

    /**
     * @param list<mixed> $entries decoded `{question, answer}` objects in position order
     *
     * @return list<DetailFaqEntry>
     */
    private static function faqEntries(array $entries): array
    {
        return array_map(static function (mixed $item): DetailFaqEntry {
            \assert(\is_array($item) && \is_string($item['question']) && \is_string($item['answer']));

            return new DetailFaqEntry($item['question'], $item['answer']);
        }, $entries);
    }

    /**
     * The first `$limit` items; a NULL limit keeps all (Package's "all").
     *
     * @template T
     *
     * @param list<T> $items
     *
     * @return list<T>
     */
    private static function limited(array $items, ?int $limit): array
    {
        return null === $limit ? $items : \array_slice($items, 0, $limit);
    }

    /**
     * A stored link that no longer parses is no video: one bad row never breaks the page.
     */
    private static function video(mixed $url): ?VideoLink
    {
        try {
            return VideoLink::fromInput(self::nullableString($url));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Rappen to whole francs: the CMS stores whole francs only (#70, `FrancsType`).
     */
    private static function francs(mixed $rappen): ?int
    {
        $rappen = self::nullableInt($rappen);

        return null === $rappen ? null : intdiv($rappen, 100);
    }

    /**
     * @param list<mixed> $regions decoded `{slug, name, primary}` objects, the primary first, then by name
     *
     * @return array{?DetailRegion, list<string>}
     */
    private static function regions(array $regions): array
    {
        $primary = null;
        $names = [];
        foreach ($regions as $item) {
            \assert(\is_array($item) && \is_string($item['slug']) && \is_string($item['name']) && \is_bool($item['primary']));
            if ($item['primary']) {
                $primary = new DetailRegion($item['slug'], $item['name']);
            }
            $names[] = $item['name'];
        }

        return [$primary, $names];
    }

    /**
     * @return list<mixed>
     */
    private static function decode(string $json): array
    {
        $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        \assert(\is_array($decoded) && array_is_list($decoded));

        return $decoded;
    }

    private static function float(mixed $value): float
    {
        \assert(\is_float($value) || \is_int($value) || (\is_string($value) && is_numeric($value)));

        return (float) $value;
    }

    private static function nullableFloat(mixed $value): ?float
    {
        return null === $value ? null : self::float($value);
    }

    private static function nullableInt(mixed $value): ?int
    {
        \assert(null === $value || \is_int($value));

        return $value;
    }

    private static function nullableString(mixed $value): ?string
    {
        \assert(null === $value || \is_string($value));

        return $value;
    }
}
