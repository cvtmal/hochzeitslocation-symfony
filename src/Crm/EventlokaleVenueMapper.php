<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Exception\UnusableEventlokaleVenue;
use App\Crm\ReadModel\ZipTown;
use App\Crm\ValueObject\EventlokaleListing;
use App\Crm\ValueObject\SheetText;
use App\Venues\ContentFormat;
use App\Venues\SlugAllocator;
use App\Venues\ValueObject\VenueKind;
use App\Venues\VenueGeocoder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Turns one crawled eventlokale venue (list item + detail payload) into a Gratis listing. Only facts are
 * taken over: name, kind, capacity, address, coordinates, contact data and setting. eventlokale's texts,
 * photos, documents, videos, ratings, likes, awards, tier and contact person are never read here, and
 * price level and wedding facts stay unknown. The summary is our own sentence, built from the facts.
 *
 * A venue the format cannot hold is an UnusableEventlokaleVenue; a single value that cannot be used
 * (phone, website, coordinates) is dropped with a note. Nothing is guessed.
 */
final class EventlokaleVenueMapper
{
    /** The end of a key of this batch: `<name-slug>-el<eventlokale id>`. It marks the batch in `venues.content_key`. */
    public const string KEY_PATTERN = '/-el([1-9][0-9]*)$/D';

    public const string NOTE_PHONE_DROPPED = 'phone dropped: not a Swiss or Liechtenstein number';
    public const string NOTE_WEBSITE_DROPPED = 'website dropped: not a web address';
    public const string NOTE_GEO_DROPPED = 'coordinates dropped: outside Switzerland and Liechtenstein';
    public const string NOTE_TOWN_FROM_ZIP = 'town taken from the ZIP: the crawl\'s place is not an official town name';

    /** eventlokale building type → main kind, following «Kategorien-Mapping». A type not listed is `special`. */
    private const array KINDS = [
        'Restaurant' => VenueKind::Restaurant,
        'Hotel, Seminarhotel' => VenueKind::Hotel,
        'Schloss' => VenueKind::Castle,
        'Burg' => VenueKind::Castle,
        'Bauernhof, Scheune' => VenueKind::FarmBarn,
        'Brauerei, Weingut' => VenueKind::Winery,
        'Villa' => VenueKind::Villa,
        'Schiff' => VenueKind::Ship,
        'Fabrikhalle' => VenueKind::IndustrialLoft,
        'Garten, Treibhaus' => VenueKind::GardenPavilion,
        'Zelt, Zirkuszelt' => VenueKind::GardenPavilion,
        'Berghütte, Alphütte' => VenueKind::MountainLodge,
        'Waldhütte' => VenueKind::Restaurant,
        'Eventhalle' => VenueKind::Hall,
        'Kongresszentrum' => VenueKind::Hall,
        'Partyraum' => VenueKind::Hall,
    ];

    /** Types that say nothing about the building: the venue's first specific type decides, else `hall`. */
    private const array GENERIC_TYPES = ['Eventlocation', 'Hochzeitslocation'];

    /** A venue of this main type is no place a couple can visit. */
    private const array SKIPPED_TYPES = ['Fahrbare Location', 'Digitale Location'];

    private const array SETTINGS = [
        'Am See' => 'lake',
        'Am Fluss' => 'river',
        'In den Bergen' => 'mountains',
        'Auf dem Land' => 'countryside',
        'In der Stadt' => 'city',
    ];

    private const int NAME_MAX_LENGTH = 150;
    private const int STREET_MAX_LENGTH = 150;
    private const int EMAIL_MAX_LENGTH = 254;
    private const int WEBSITE_MAX_LENGTH = 500;
    private const int SUMMARY_MAX_LENGTH = 160;
    private const int CAPACITY_MAX = 50000;
    private const int FURTHER_KINDS_MAX = 3;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function isBatchKey(?string $key): bool
    {
        return null !== $key && 1 === preg_match(self::KEY_PATTERN, $key);
    }

    /** `<name-slug>-el<id>`, at most ContentFormat::KEY_MAX_LENGTH. */
    public static function key(string $name, int $id): string
    {
        $tail = '-el'.$id;
        $slug = rtrim(substr(SlugAllocator::base($name), 0, ContentFormat::KEY_MAX_LENGTH - \strlen($tail)), '-');

        return '' === $slug ? 'venue'.$tail : $slug.$tail;
    }

    /**
     * @param array<mixed>                     $item      one item of the crawl's list
     * @param array<mixed>                     $detail    its detail payload
     * @param array<int, string>               $buildings eventlokale building type id → German name
     * @param array<int, string>               $locations eventlokale setting id → German name
     * @param array{0: string, 1: string}|null $place     the crawl's place and that text folded by `geo_fold_de()`
     * @param list<ZipTown>                    $zipTowns  the towns of the venue's ZIP
     *
     * @throws UnusableEventlokaleVenue
     */
    public function map(int $id, array $item, array $detail, array $buildings, array $locations, ?array $place, array $zipTowns): EventlokaleListing
    {
        $notes = [];

        $name = self::text(self::at($detail, 'general_data.full_name')) ?? self::text($item['name'] ?? null);
        if (null === $name || mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw UnusableEventlokaleVenue::noName();
        }

        [$mainKind, $furtherKinds] = self::kinds($item, $buildings);

        $max = self::int($item['max_capacity'] ?? null) ?? self::int($detail['max_capacity'] ?? null) ?? 0;
        if ($max < 1 || $max > self::CAPACITY_MAX) {
            throw UnusableEventlokaleVenue::noCapacity();
        }
        $min = self::int($item['min_capacity'] ?? null);
        if (null !== $min && ($min < 1 || $min > $max)) {
            $min = null;
        }

        $zip = self::zip($item, $detail);
        if (null === $zip) {
            throw UnusableEventlokaleVenue::noZip();
        }
        $town = self::town($place, $zipTowns, $notes);

        $email = self::text(self::at($detail, 'owner.email'));
        if (null === $email || mb_strlen($email) > self::EMAIL_MAX_LENGTH || false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw UnusableEventlokaleVenue::noEmail();
        }

        [$lat, $lng] = self::geo($item, $detail, $notes);
        [$settings, $mainSetting] = self::settings($item, $locations);

        return new EventlokaleListing(
            id: $id,
            key: self::key($name, $id),
            name: $name,
            mainKind: $mainKind->value,
            furtherKinds: $furtherKinds,
            capacityMin: $min,
            capacityMax: $max,
            street: self::street($detail),
            zip: $zip,
            town: $town->name,
            cantonCode: $town->cantonCode,
            lat: $lat,
            lng: $lng,
            phone: self::phone(self::text(self::at($detail, 'owner.phone')) ?? self::text(self::at($detail, 'owner.mobile')), $notes),
            inquiryEmail: $email,
            website: self::website(self::text(self::at($detail, 'owner.website')) ?? self::text(self::at($detail, 'general_data.website')), $notes),
            settings: $settings,
            mainSetting: $mainSetting,
            summary: $this->summary($mainKind, $town->name, $max),
            notes: $notes,
        );
    }

    /**
     * The ZIP as the crawl holds it: the list item's, else the detail's.
     *
     * @param array<mixed> $item
     * @param array<mixed> $detail
     */
    public static function zip(array $item, array $detail): ?string
    {
        foreach ([$item['zip'] ?? null, self::at($detail, 'address.zip')] as $value) {
            $zip = self::text($value);
            if (null !== $zip && 1 === preg_match('/^[0-9]{4}$/D', $zip)) {
                return $zip;
            }
        }

        return null;
    }

    /**
     * The place name as the crawl holds it: the list item's, else the detail's.
     *
     * @param array<mixed> $item
     * @param array<mixed> $detail
     */
    public static function place(array $item, array $detail): ?string
    {
        return self::text($item['place'] ?? null) ?? self::text(self::at($detail, 'address.place'));
    }

    /**
     * A phone cell as E.164, for Switzerland (+41 and nine digits) and Liechtenstein (+423 and seven); of
     * two numbers in one cell the first. Null with a note when it is neither.
     *
     * @param list<string> $notes
     */
    public static function phone(?string $value, array &$notes): ?string
    {
        if (null === $value) {
            return null;
        }
        // The whole cell first ("044 / 123 45 67"); then the first of two numbers ("… / …", "… oder …").
        $phone = self::e164($value) ?? self::e164(preg_split('~/|,|;|\boder\b|(?<=\d)\s+(?=\+)~u', $value)[0] ?? '');
        if (null === $phone) {
            $notes[] = self::NOTE_PHONE_DROPPED;
        }

        return $phone;
    }

    private static function e164(string $text): ?string
    {
        $digits = (string) preg_replace('/[^0-9+]/', '', str_replace('(0)', '0', $text));
        $digits = (string) preg_replace('/^00/', '+', $digits);

        return match (1) {
            preg_match('/^0([1-9][0-9]{8})$/D', $digits, $match) => '+41'.$match[1],
            preg_match('/^\+?410?([1-9][0-9]{8})$/D', $digits, $match) => '+41'.$match[1],
            preg_match('/^\+?423([0-9]{7})$/D', $digits, $match) => '+423'.$match[1],
            default => null,
        };
    }

    /**
     * A website cell with a scheme, or null with a note when it is no web address.
     *
     * @param list<string> $notes
     */
    public static function website(?string $value, array &$notes): ?string
    {
        if (null === $value) {
            return null;
        }
        $url = (string) preg_replace('/\s+/u', '', $value);
        if (1 !== preg_match('~^https?://~i', $url)) {
            $url = 'https://'.ltrim($url, '/');
        }
        $host = parse_url($url, \PHP_URL_HOST);
        // An umlaut domain: the format's URL check and the browser both take its ASCII form.
        if (\is_string($host) && 1 === preg_match('/[^\x00-\x7F]/', $host)) {
            $ascii = idn_to_ascii($host);
            $url = false === $ascii ? $url : str_replace($host, $ascii, $url);
        }
        if (!\is_string($host) || !str_contains($host, '.') || mb_strlen($url) > self::WEBSITE_MAX_LENGTH || false === filter_var($url, \FILTER_VALIDATE_URL)) {
            $notes[] = self::NOTE_WEBSITE_DROPPED;

            return null;
        }

        return $url;
    }

    /**
     * The main kind and the further kinds. The main type decides; a generic one hands over to the venue's
     * first type that names a kind. Further kinds come from the other types, in the crawl's order.
     *
     * @param array<mixed>       $item
     * @param array<int, string> $buildings
     *
     * @return array{0: VenueKind, 1: list<string>}
     *
     * @throws UnusableEventlokaleVenue for a mobile or digital location
     */
    private static function kinds(array $item, array $buildings): array
    {
        $mainId = self::int($item['main_building_type_id'] ?? null);
        $mainType = self::text($item['main_building_type_name'] ?? null) ?? (null === $mainId ? null : $buildings[$mainId] ?? null);
        if (null !== $mainType && \in_array($mainType, self::SKIPPED_TYPES, true)) {
            throw UnusableEventlokaleVenue::skippedKind();
        }

        $others = [];
        foreach (self::ids($item['all_taxonomies_ids'] ?? null) as $id) {
            $type = $buildings[$id] ?? null;
            if (null !== $type && $type !== $mainType && isset(self::KINDS[$type])) {
                $others[] = self::KINDS[$type];
            }
        }

        if (null === $mainType || \in_array($mainType, self::GENERIC_TYPES, true)) {
            $main = $others[0] ?? VenueKind::Hall;
        } else {
            $main = self::KINDS[$mainType] ?? VenueKind::Special;
        }

        $further = [];
        foreach ($others as $kind) {
            if ($kind !== $main && !\in_array($kind->value, $further, true) && \count($further) < self::FURTHER_KINDS_MAX) {
                $further[] = $kind->value;
            }
        }

        return [$main, $further];
    }

    /**
     * The venue's settings with the main one first, and the main one.
     *
     * @param array<mixed>       $item
     * @param array<int, string> $locations
     *
     * @return array{0: list<string>, 1: ?string}
     */
    private static function settings(array $item, array $locations): array
    {
        $mainId = self::int($item['main_location_id'] ?? null);
        $mainName = self::text($item['main_location_name'] ?? null) ?? (null === $mainId ? null : $locations[$mainId] ?? null);
        $main = null === $mainName ? null : self::SETTINGS[$mainName] ?? null;

        $settings = null === $main ? [] : [$main];
        foreach (self::ids($item['all_taxonomies_ids'] ?? null) as $id) {
            $code = self::SETTINGS[$locations[$id] ?? ''] ?? null;
            if (null !== $code && !\in_array($code, $settings, true)) {
                $settings[] = $code;
            }
        }

        return [$settings, $main];
    }

    /**
     * The town with the crawl's ZIP and place name; else the ZIP's only town.
     *
     * @param array{0: string, 1: string}|null $place
     * @param list<ZipTown>                    $zipTowns
     * @param list<string>                     $notes
     *
     * @throws UnusableEventlokaleVenue
     */
    private static function town(?array $place, array $zipTowns, array &$notes): ZipTown
    {
        if ([] === $zipTowns) {
            throw UnusableEventlokaleVenue::unknownZip();
        }
        $exact = null === $place ? [] : array_values(array_filter($zipTowns, static fn (ZipTown $town): bool => $town->nameKey === $place[1]));
        if (1 === \count($exact)) {
            return $exact[0];
        }
        if ([] === $exact && 1 === \count($zipTowns)) {
            $notes[] = self::NOTE_TOWN_FROM_ZIP;

            return $zipTowns[0];
        }

        throw UnusableEventlokaleVenue::ambiguousTown();
    }

    /**
     * @param array<mixed> $item
     * @param array<mixed> $detail
     * @param list<string> $notes
     *
     * @return array{0: ?float, 1: ?float}
     */
    private static function geo(array $item, array $detail, array &$notes): array
    {
        $lat = $item['lat'] ?? self::at($detail, 'address.lat');
        $lng = $item['lng'] ?? self::at($detail, 'address.lng');
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return [null, null];
        }
        $lat = round((float) $lat, 6);
        $lng = round((float) $lng, 6);
        if ($lat < VenueGeocoder::LAT_MIN || $lat > VenueGeocoder::LAT_MAX || $lng < VenueGeocoder::LNG_MIN || $lng > VenueGeocoder::LNG_MAX) {
            $notes[] = self::NOTE_GEO_DROPPED;

            return [null, null];
        }

        return [$lat, $lng];
    }

    /**
     * @param array<mixed> $detail
     */
    private static function street(array $detail): ?string
    {
        $street = self::text(trim((self::text(self::at($detail, 'address.street')) ?? '').' '.(self::text(self::at($detail, 'address.street_number')) ?? '')));

        return null === $street || mb_strlen($street) > self::STREET_MAX_LENGTH ? null : $street;
    }

    /** Our own sentence: "<Kind> in <Town> für Hochzeiten bis <N> Gäste." */
    private function summary(VenueKind $kind, string $town, int $max): string
    {
        $guests = 1 === $max ? 'einen Gast' : $max.' Gäste';
        $summary = \sprintf('%s in %s für Hochzeiten bis %s.', $kind->trans($this->translator, 'de'), $town, $guests);

        return mb_strlen($summary) <= self::SUMMARY_MAX_LENGTH ? $summary : \sprintf('%s für Hochzeiten bis %s.', $kind->trans($this->translator, 'de'), $guests);
    }

    /** Entities decoded, tags stripped, invisible characters dropped, whitespace collapsed; empty is null. */
    private static function text(mixed $value): ?string
    {
        if (\is_int($value)) {
            return (string) $value;
        }
        if (!\is_string($value)) {
            return null;
        }
        $text = SheetText::clean(strip_tags(html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));

        return '' === $text ? null : $text;
    }

    private static function int(mixed $value): ?int
    {
        if (\is_int($value)) {
            return $value;
        }

        return \is_string($value) && ctype_digit($value) ? (int) $value : null;
    }

    /**
     * Term ids as the list item holds them, a comma-separated string ("1,11,21"), or as an array.
     *
     * @return list<int>
     */
    private static function ids(mixed $value): array
    {
        $ids = \is_string($value) ? explode(',', $value) : (\is_array($value) ? array_values($value) : []);

        return array_values(array_map(intval(...), array_filter($ids, static fn (mixed $id): bool => \is_int($id) || (\is_string($id) && ctype_digit(trim($id))))));
    }

    /** A dotted path into nested arrays; null when any step is missing. */
    private static function at(mixed $data, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            if (!\is_array($data) || !\array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }
}
