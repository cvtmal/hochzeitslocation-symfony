<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Media\ValueObject\Picture;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\PartnerCategory;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\PriceUnit;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\TownText;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\Connection;

/**
 * The venue editor's data (D25): the header, then every card's values with the stale token in one
 * statement. Two queries.
 */
final class VenueEditQuery
{
    public function __construct(
        private readonly Connection $connection,
        private readonly VenueHeaderQuery $headers,
    ) {
    }

    public function find(int $number): ?VenueEdit
    {
        $header = $this->headers->find($number);
        if (null === $header) {
            return null;
        }

        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT EXTRACT(EPOCH FROM v.updated_at)::bigint::text AS loaded_at,
                       v.capacity_min, v.capacity_ideal_min, v.capacity_ideal_max, v.capacity_max, v.zip, tw.name AS town_name, v.canton_code,
                       v.lat::text AS lat, v.lng::text AS lng, v.coordinates_from_town,
                       v.distance_station_km::text AS station_km, v.station_name,
                       v.distance_highway_km::text AS highway_km, v.highway_name,
                       v.distance_airport_km::text AS airport_km, v.airport_name,
                       v.distance_station_manual, v.distance_highway_manual, v.distance_airport_manual,
                       v.phone, v.inquiry_email, v.website, v.contact_person, v.instagram, v.contact_salutation,
                       v.price_level, v.capacity_standing, v.party, v.has_curfew,
                       v.catering, v.corkage_rappen, v.overnight_rooms, v.parking_spaces, v.parking_free,
                       to_char(v.curfew_at, 'HH24:MI') AS curfew_at, v.curfew_extendable,
                       v.hotel_nearby_km::text AS hotel_nearby_km, v.external_caterer_fee_rappen,
                       v.legal_name, v.billing_address, v.team_note, v.hosts_photo,
                       to_char(v.offer_from, 'YYYY-MM-DD') AS offer_from, to_char(v.offer_until, 'YYYY-MM-DD') AS offer_until,
                       v.google_place_id, v.google_rating_hidden, v.main_kind, v.apero_location,
                       v.room_rent_from_rappen, v.room_rent_to_rappen, v.menu_from_rappen, v.minimum_spend_rappen, v.video_url,
                       (SELECT COUNT(*) FROM venue_photos p WHERE p.venue_id = v.id AND p.room_id IS NULL) AS gallery_photo_count,
                       (SELECT COALESCE(jsonb_agg(jsonb_build_object('group', vt.term_group, 'code', vt.term_code, 'main', vt.is_main)
                                                  ORDER BY vt.term_group, tt.position), '[]')
                        FROM venue_terms vt
                        JOIN taxonomy_terms tt ON tt.term_group = vt.term_group AND tt.code = vt.term_code
                        WHERE vt.venue_id = v.id) AS terms,
                       (SELECT COALESCE(jsonb_agg(jsonb_build_object(
                                   'id', r.id, 'slug', r.slug, 'name', r.name, 'type', r.type, 'source', vr.source,
                                   'primary', vr.is_primary, 'locked', vr.primary_locked) ORDER BY r.name, r.slug), '[]')
                        FROM venue_regions vr
                        JOIN regions r ON r.id = vr.region_id
                        WHERE vr.venue_id = v.id) AS regions,
                       (SELECT COALESCE(jsonb_agg(jsonb_build_object(
                                   'position', wp.position, 'title', wp.title, 'price_rappen', wp.price_rappen,
                                   'price_unit', wp.price_unit, 'content', wp.content, 'min_guests', wp.min_guests)
                                   ORDER BY wp.position), '[]')
                        FROM venue_wedding_packages wp WHERE wp.venue_id = v.id) AS wedding_packages,
                       (SELECT COALESCE(jsonb_agg(jsonb_build_object(
                                   'position', vp.position, 'category', vp.category, 'name', vp.name, 'website', vp.website)
                                   ORDER BY vp.position), '[]')
                        FROM venue_partners vp WHERE vp.venue_id = v.id) AS partners,
                       (SELECT COALESCE(jsonb_agg(jsonb_build_object(
                                   'position', fe.position, 'question', fe.question, 'answer', fe.answer)
                                   ORDER BY fe.position), '[]')
                        FROM venue_faq_entries fe WHERE fe.venue_id = v.id) AS faq_entries,
                       (SELECT COALESCE(jsonb_agg(jsonb_build_object(
                                   'locale', t.locale, 'slug', t.slug, 'summary', t.summary, 'description', t.description,
                                   'meta_description', t.meta_description, 'parking_text', t.parking_text, 'region', t.region,
                                   'ambience', t.ambience, 'party_note', t.party_note, 'answer_unique', t.answer_unique,
                                   'answer_photo_spot', t.answer_photo_spot, 'answer_tip', t.answer_tip,
                                   'offer_text', t.offer_text, 'custom_kind', t.custom_kind, 'languages_other', t.languages_other) ORDER BY t.locale), '[]')
                        FROM venue_translations t WHERE t.venue_id = v.id) AS translations
                FROM venues v
                LEFT JOIN towns tw ON tw.id = v.town_id
                WHERE v.id = :id
                SQL,
            ['id' => $header->id],
        );
        if (false === $row) {
            return null;
        }

        [$terms, $mainTerms] = self::terms((string) $row['terms']);

        return new VenueEdit(
            header: $header,
            loadedAt: (string) $row['loaded_at'],
            capacityMin: self::int($row['capacity_min']),
            capacityIdealMin: self::int($row['capacity_ideal_min']),
            capacityIdealMax: self::int($row['capacity_ideal_max']),
            capacityMax: (int) $row['capacity_max'],
            town: null === $row['zip'] || null === $row['town_name'] ? null : TownText::format((string) $row['zip'], (string) $row['town_name']),
            cantonCode: self::string($row['canton_code']),
            lat: self::string($row['lat']),
            lng: self::string($row['lng']),
            coordinatesFromTown: (bool) $row['coordinates_from_town'],
            stationKm: self::string($row['station_km']),
            stationName: self::string($row['station_name']),
            highwayKm: self::string($row['highway_km']),
            highwayName: self::string($row['highway_name']),
            airportKm: self::string($row['airport_km']),
            airportName: self::string($row['airport_name']),
            stationManual: (bool) $row['distance_station_manual'],
            highwayManual: (bool) $row['distance_highway_manual'],
            airportManual: (bool) $row['distance_airport_manual'],
            phone: self::string($row['phone']),
            inquiryEmail: self::string($row['inquiry_email']),
            website: self::string($row['website']),
            contactPerson: self::string($row['contact_person']),
            instagram: self::string($row['instagram']),
            contactSalutation: ContactSalutation::tryFrom((string) $row['contact_salutation']),
            priceLevel: null === $row['price_level'] ? null : PriceLevel::from((string) $row['price_level']),
            capacityStanding: self::int($row['capacity_standing']),
            party: null === $row['party'] ? null : PartyAllowed::from((string) $row['party']),
            hasCurfew: self::bool($row['has_curfew']),
            curfewAt: self::string($row['curfew_at']),
            curfewExtendable: self::bool($row['curfew_extendable']),
            hotelNearbyKm: self::string($row['hotel_nearby_km']),
            catering: null === $row['catering'] ? null : Catering::from((string) $row['catering']),
            corkageRappen: self::int($row['corkage_rappen']),
            overnightRooms: self::int($row['overnight_rooms']),
            parkingSpaces: self::int($row['parking_spaces']),
            parkingFree: self::bool($row['parking_free']),
            translations: self::translations((string) $row['translations']),
            terms: $terms,
            mainTerms: $mainTerms,
            mainKind: null === $row['main_kind'] ? null : VenueKind::from((string) $row['main_kind']),
            aperoLocation: (bool) $row['apero_location'],
            galleryPhotoCount: (int) $row['gallery_photo_count'],
            googlePlaceId: self::string($row['google_place_id']),
            googleRatingHidden: (bool) $row['google_rating_hidden'],
            regions: self::regions((string) $row['regions']),
            roomRentFromRappen: self::int($row['room_rent_from_rappen']),
            roomRentToRappen: self::int($row['room_rent_to_rappen']),
            menuFromRappen: self::int($row['menu_from_rappen']),
            minimumSpendRappen: self::int($row['minimum_spend_rappen']),
            externalCatererFeeRappen: self::int($row['external_caterer_fee_rappen']),
            legalName: self::string($row['legal_name']),
            billingAddress: self::string($row['billing_address']),
            teamNote: self::string($row['team_note']),
            hostsPhoto: Picture::fromStored($header->number, self::string($row['hosts_photo']), ''),
            offerFrom: self::string($row['offer_from']),
            offerUntil: self::string($row['offer_until']),
            videoUrl: self::string($row['video_url']),
            weddingPackages: self::weddingPackages((string) $row['wedding_packages']),
            partners: self::partners((string) $row['partners']),
            faqEntries: self::faqEntries((string) $row['faq_entries']),
        );
    }

    /**
     * @return array{array<string, list<string>>, array<string, string>}
     */
    private static function terms(string $json): array
    {
        $terms = array_fill_keys(array_map(static fn (TermGroup $group): string => $group->value, TermGroup::cases()), []);
        $main = [];
        foreach (self::decode($json) as $term) {
            \assert(\is_array($term) && \is_string($term['group']) && \is_string($term['code']) && \is_bool($term['main']));
            $terms[$term['group']][] = $term['code'];
            if ($term['main']) {
                $main[$term['group']] = $term['code'];
            }
        }

        return [$terms, $main];
    }

    /**
     * @return list<VenueEditRegion>
     */
    private static function regions(string $json): array
    {
        $regions = [];
        foreach (self::decode($json) as $row) {
            \assert(\is_array($row) && \is_bool($row['primary']) && \is_bool($row['locked']));
            $regions[] = new VenueEditRegion(
                id: (string) $row['id'],
                slug: (string) $row['slug'],
                name: (string) $row['name'],
                type: (string) $row['type'],
                source: (string) $row['source'],
                isPrimary: $row['primary'],
                primaryLocked: $row['locked'],
            );
        }

        return $regions;
    }

    /**
     * `price_rappen` is BIGINT; `jsonb` keeps it a JSON number, which PHP decodes as int up to PHP_INT_MAX.
     *
     * @return list<VenueEditWeddingPackage>
     */
    private static function weddingPackages(string $json): array
    {
        $packages = [];
        foreach (self::decode($json) as $row) {
            \assert(\is_array($row));
            $packages[] = new VenueEditWeddingPackage(
                position: (int) $row['position'],
                title: (string) $row['title'],
                priceRappen: (int) $row['price_rappen'],
                priceUnit: PriceUnit::from((string) $row['price_unit']),
                content: self::string($row['content']),
                minGuests: self::int($row['min_guests']),
            );
        }

        return $packages;
    }

    /**
     * @return list<VenueEditPartner>
     */
    private static function partners(string $json): array
    {
        $partners = [];
        foreach (self::decode($json) as $row) {
            \assert(\is_array($row));
            $partners[] = new VenueEditPartner(
                position: (int) $row['position'],
                category: PartnerCategory::from((string) $row['category']),
                name: (string) $row['name'],
                website: self::string($row['website']),
            );
        }

        return $partners;
    }

    /**
     * @return list<VenueEditFaqEntry>
     */
    private static function faqEntries(string $json): array
    {
        $entries = [];
        foreach (self::decode($json) as $row) {
            \assert(\is_array($row));
            $entries[] = new VenueEditFaqEntry(
                position: (int) $row['position'],
                question: (string) $row['question'],
                answer: (string) $row['answer'],
            );
        }

        return $entries;
    }

    /**
     * @return array<string, VenueEditTranslation>
     */
    private static function translations(string $json): array
    {
        $translations = [];
        foreach (self::decode($json) as $row) {
            \assert(\is_array($row));
            $locale = (string) $row['locale'];
            $translations[$locale] = new VenueEditTranslation(
                locale: $locale,
                slug: (string) $row['slug'],
                summary: (string) $row['summary'],
                description: self::string($row['description']),
                metaDescription: self::string($row['meta_description']),
                parkingText: self::string($row['parking_text']),
                region: self::string($row['region']),
                ambience: self::string($row['ambience']),
                partyNote: self::string($row['party_note']),
                answerUnique: self::string($row['answer_unique']),
                answerPhotoSpot: self::string($row['answer_photo_spot']),
                answerTip: self::string($row['answer_tip']),
                offerText: self::string($row['offer_text']),
                customKind: self::string($row['custom_kind']),
                languagesOther: self::string($row['languages_other']),
            );
        }

        return $translations;
    }

    /**
     * @return list<mixed>
     */
    private static function decode(string $json): array
    {
        $decoded = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($decoded) && array_is_list($decoded));

        return $decoded;
    }

    private static function string(mixed $value): ?string
    {
        return null === $value ? null : (string) $value;
    }

    private static function int(mixed $value): ?int
    {
        return null === $value ? null : (int) $value;
    }

    private static function bool(mixed $value): ?bool
    {
        return null === $value ? null : (bool) $value;
    }
}
