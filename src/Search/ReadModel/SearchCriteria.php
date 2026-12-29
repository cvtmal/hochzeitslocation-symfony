<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Geo\ValueObject\Canton;
use App\Search\ValueObject\GuestBand;
use App\Venues\ValueObject\Access;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\TermGroup;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Uid\Uuid;

/**
 * The listing's filter state and its URL codec (S4). This class owns the query parameter
 * names; filter UIs only render it (hotspot owned by #6).
 *
 * Grammar (anything else is dropped silently, never a 4xx/5xx):
 *
 * - `canton`: one canton code (`zh`, case-insensitive).
 * - `place` + `radius`: a town UUID or a 4-digit ZIP; radius 0–50 km, default 5, kept only
 *   with a place (0 = the town or ZIP itself).
 * - `guests`: a guest count 1–50000, bucketed into a GuestBand (≤ 50, ≤ 100, ≤ 150, more);
 *   canonical 50|100|150|151, so a legacy count keeps working.
 * - `region`: one region slug (`region=zuerich`) or several (`region[]=zuerich&region[]=luzern`),
 *   OR among them, a lake is a region too. Shape REGION_PATTERN, at most 64 characters each, at
 *   most MAX_REGIONS of them (the first in sorted order); whether a region has that slug is the
 *   SQL's question, an unknown one matches nothing (#66).
 * - `capacity_min`: 1–5000, "room for at least N guests" (capacity_max >= N), which no band of
 *   `guests` can say (#66). It has no control: a landing page's link sets it.
 * - `q`: name search, trimmed, whitespace collapsed, at most 100 characters, needs a letter
 *   or digit.
 * - `setting[]`, `kind[]`, `style[]` (OR inside the group), `surroundings[]`, `ceremony[]`,
 *   `amenity[]`, `usage[]`, `dining[]` (AND inside the group): known codes of the matching
 *   TermGroup, and only those of FILTER_CODES where it lists the group. `kind[]` matches a
 *   venue's Haupt-Art or one of its weitere Arten. `ceremony[]=free_ceremony` («freie Trauung
 *   möglich») matches drinnen or draussen (`free_ceremony_outdoor`), which matches draussen only (#79).
 *   `amenity[]=external_caterers` is an alias (ALIAS_CODES) for `venues.catering` (#83).
 * - `access[]`: the values of ACCESS (AND).
 * - `price[]`: the values of PRICES (OR, a venue has one); only venues that show prices.
 * - `curfew`: exactly `none`, the venue stated it has no curfew.
 * - `party`, `kids`: exactly `1`. Party allowed (yes or limited); a kids' room or a playground.
 * - `menu`: 1–1000, the most CHF per guest the venue's cheapest menu may cost.
 * - `page`: 1–1000, default 1.
 *
 * The filter set is column E of the workbook «Ausstattung» (#78, Search\ValueObject\FilterSet).
 * Removed parameters (`infra[]`, `furniture[]`, `tech[]`, `rooms`, `area`, `height`, the old
 * Gebäude-Art group of #59) and removed codes are dropped like any unknown parameter.
 *
 * toQuery() is canonical: fixed key order, sorted and deduplicated lists, defaults omitted
 * (page 1, radius 5), a single region as a string, so one filter state has one URL. Build URLs with
 * http_build_query($criteria->toQuery()).
 */
final readonly class SearchCriteria
{
    /** Query parameter → term group, in toQuery() order. */
    public const PARAMS = [
        'setting' => TermGroup::Setting,
        'kind' => TermGroup::Kind,
        'style' => TermGroup::Style,
        'surroundings' => TermGroup::Surroundings,
        'ceremony' => TermGroup::Ceremony,
        'amenity' => TermGroup::Amenity,
        'usage' => TermGroup::Usage,
        'dining' => TermGroup::Dining,
    ];
    /**
     * TermGroup value → the only codes that filter (FI-7). A group that is not listed filters on
     * all its codes. Here and not in a template, because a code the URL accepts but no control
     * shows would narrow the results invisibly.
     */
    public const FILTER_CODES = [
        'surroundings' => ['garden'],
        'ceremony' => ['civil_ceremony', 'free_ceremony', 'free_ceremony_outdoor', 'registry_office', 'chapel'],
        'amenity' => ['overnight', 'dance_floor', 'lake_view', 'outdoor_dining', 'external_caterers', 'wheelchair_access', 'dogs_allowed'],
        'usage' => ['exclusive'],
        'dining' => ['vegan', 'halal', 'kosher'],
    ];
    /**
     * TermGroup value → codes of FILTER_CODES that have no `taxonomy_terms` row but stay URL values,
     * so saved links keep working: KnownTerms is not asked, ListingSql::alias() matches each and
     * FilterDataQuery counts it by the same predicate. `external_caterers` («eigener Caterer
     * erlaubt») became the column `venues.catering` in #83 and matches a catering that allows
     * one's own caterer (Catering::allowsOwnCaterer()).
     */
    public const ALIAS_CODES = [
        'amenity' => ['external_caterers'],
    ];
    /** The only Access values that filter (`access[]`). */
    public const ACCESS = [Access::Station];
    /** The PriceLevel values that filter (`price[]`), in the order the dialog shows them. */
    public const PRICES = [PriceLevel::Moderate, PriceLevel::Medium, PriceLevel::Exclusive];
    /** The steps of the `menu` select (CHF per guest); the URL takes any value 1–MAX_MENU. */
    public const MENU_STEPS = [80, 100, 120, 150, 200];
    public const MAX_MENU = 1000;
    public const DEFAULT_RADIUS = 5;
    public const MAX_RADIUS = 50;
    public const MAX_PAGE = 1000;
    public const MAX_GUESTS = 50000;
    public const MAX_CAPACITY_MIN = 5000;
    public const MAX_REGIONS = 20;
    private const REGION_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';
    private const MAX_REGION = 64;
    private const MAX_Q = 100;
    private const MAX_DIGITS = 5;

    /**
     * @param list<string>                $regions slugs, sorted, deduplicated, at most MAX_REGIONS
     * @param array<string, list<string>> $terms   TermGroup value → sorted, deduplicated codes; only non-empty groups
     * @param list<Access>                $access  sorted by value, deduplicated
     * @param list<PriceLevel>            $prices  sorted by value, deduplicated
     */
    private function __construct(
        public ?Canton $canton,
        public ?string $place,
        public ?int $radius,
        public ?GuestBand $guests,
        public array $regions,
        public ?int $capacityMin,
        public ?string $q,
        public array $terms,
        public array $access,
        public array $prices,
        public bool $noCurfew,
        public bool $party,
        public bool $kids,
        public ?int $menu,
        public int $page,
    ) {
    }

    public static function none(): self
    {
        return new self(null, null, null, null, [], null, null, [], [], [], false, false, false, null, 1);
    }

    /**
     * Whether a code of a group can be a filter value: every code, unless FILTER_CODES lists the group.
     */
    public static function offers(TermGroup $group, string $code): bool
    {
        $codes = self::FILTER_CODES[$group->value] ?? null;

        return null === $codes || \in_array($code, $codes, true);
    }

    /**
     * Whether a code of a group is an alias of ALIAS_CODES: a filter value without a vocabulary row.
     */
    public static function isAlias(TermGroup $group, string $code): bool
    {
        return \in_array($code, self::ALIAS_CODES[$group->value] ?? [], true);
    }

    /**
     * @param InputBag<string> $query
     */
    public static function fromQuery(InputBag $query, KnownTerms $known): self
    {
        // all() without a key never throws; get()/all($key) would on a scalar/array mismatch.
        $raw = $query->all();

        $place = self::place($raw['place'] ?? null);
        $radius = null;
        if (null !== $place) {
            $radius = self::int($raw['radius'] ?? null, 0, self::MAX_RADIUS) ?? self::DEFAULT_RADIUS;
        }

        $terms = [];
        foreach (self::PARAMS as $param => $group) {
            $codes = array_values(array_filter(
                self::strings($raw[$param] ?? null),
                static fn (string $code): bool => ($known->has($group, $code) || self::isAlias($group, $code)) && self::offers($group, $code),
            ));
            if ([] !== $codes) {
                $terms[$group->value] = $codes;
            }
        }

        $access = [];
        foreach (self::strings($raw['access'] ?? null) as $value) {
            $case = Access::tryFrom($value);
            if (null !== $case && \in_array($case, self::ACCESS, true)) {
                $access[$case->value] = $case;
            }
        }
        ksort($access, \SORT_STRING);

        $prices = [];
        foreach (self::strings($raw['price'] ?? null) as $value) {
            $case = PriceLevel::tryFrom($value);
            if (null !== $case && \in_array($case, self::PRICES, true)) {
                $prices[$case->value] = $case;
            }
        }
        ksort($prices, \SORT_STRING);

        $guests = self::int($raw['guests'] ?? null, 1, self::MAX_GUESTS);

        return new self(
            \is_string($raw['canton'] ?? null) ? Canton::tryFrom(strtolower($raw['canton'])) : null,
            $place,
            $radius,
            null === $guests ? null : GuestBand::fromGuests($guests),
            self::regions($raw['region'] ?? null),
            self::int($raw['capacity_min'] ?? null, 1, self::MAX_CAPACITY_MIN),
            self::q($raw['q'] ?? null),
            $terms,
            array_values($access),
            array_values($prices),
            'none' === ($raw['curfew'] ?? null),
            '1' === ($raw['party'] ?? null),
            '1' === ($raw['kids'] ?? null),
            self::int($raw['menu'] ?? null, 1, self::MAX_MENU),
            self::int($raw['page'] ?? null, 1, self::MAX_PAGE) ?? 1,
        );
    }

    public function withPage(int $page): self
    {
        return new self(
            $this->canton, $this->place, $this->radius, $this->guests, $this->regions, $this->capacityMin, $this->q,
            $this->terms, $this->access, $this->prices, $this->noCurfew, $this->party, $this->kids, $this->menu,
            max(1, min(self::MAX_PAGE, $page)),
        );
    }

    public function withCanton(?Canton $canton): self
    {
        return new self(
            $canton, $this->place, $this->radius, $this->guests, $this->regions, $this->capacityMin, $this->q,
            $this->terms, $this->access, $this->prices, $this->noCurfew, $this->party, $this->kids, $this->menu,
            $this->page,
        );
    }

    /**
     * @return list<string>
     */
    public function termCodes(TermGroup $group): array
    {
        return $this->terms[$group->value] ?? [];
    }

    public function isZipPlace(): bool
    {
        return null !== $this->place && 1 === preg_match('/^\d{4}$/', $this->place);
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function toQuery(): array
    {
        $query = [];
        if (null !== $this->canton) {
            $query['canton'] = $this->canton->value;
        }
        if (null !== $this->place) {
            $query['place'] = $this->place;
            if (null !== $this->radius && self::DEFAULT_RADIUS !== $this->radius) {
                $query['radius'] = (string) $this->radius;
            }
        }
        if (null !== $this->guests) {
            $query['guests'] = (string) $this->guests->value;
        }
        if ([] !== $this->regions) {
            $query['region'] = 1 === \count($this->regions) ? $this->regions[0] : $this->regions;
        }
        if (null !== $this->capacityMin) {
            $query['capacity_min'] = (string) $this->capacityMin;
        }
        if (null !== $this->q) {
            $query['q'] = $this->q;
        }
        foreach (self::PARAMS as $param => $group) {
            if ([] !== $codes = $this->termCodes($group)) {
                $query[$param] = $codes;
            }
            if ('setting' === $param && [] !== $this->access) {
                $query['access'] = array_map(static fn (Access $access): string => $access->value, $this->access);
            }
        }
        if ([] !== $this->prices) {
            $query['price'] = array_map(static fn (PriceLevel $price): string => $price->value, $this->prices);
        }
        if ($this->noCurfew) {
            $query['curfew'] = 'none';
        }
        if ($this->party) {
            $query['party'] = '1';
        }
        if ($this->kids) {
            $query['kids'] = '1';
        }
        if (null !== $this->menu) {
            $query['menu'] = (string) $this->menu;
        }
        if (1 !== $this->page) {
            $query['page'] = (string) $this->page;
        }

        return $query;
    }

    private static function int(mixed $value, int $min, int $max): ?int
    {
        if (!\is_string($value) || '' === $value || \strlen($value) > self::MAX_DIGITS || !ctype_digit($value)) {
            return null;
        }
        $int = (int) $value;

        return $int >= $min && $int <= $max ? $int : null;
    }

    private static function place(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        if (1 === preg_match('/^\d{4}$/', $value)) {
            return $value;
        }

        return Uuid::isValid($value) ? strtolower($value) : null;
    }

    /**
     * @return list<string>
     */
    private static function regions(mixed $value): array
    {
        $slugs = array_filter(
            self::strings($value),
            static fn (string $slug): bool => \strlen($slug) <= self::MAX_REGION && 1 === preg_match(self::REGION_PATTERN, $slug),
        );

        return \array_slice(array_values($slugs), 0, self::MAX_REGIONS);
    }

    private static function q(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        // With /u, invalid UTF-8 makes preg_replace return null.
        $q = preg_replace('/\s+/u', ' ', trim($value));
        if (null === $q) {
            return null;
        }
        $q = trim(mb_substr($q, 0, self::MAX_Q));

        return 1 === preg_match('/[\p{L}\p{N}]/u', $q) ? $q : null;
    }

    /**
     * A string is a one-element list; non-string list members (setting[][]=x) are skipped.
     *
     * @return list<string> sorted, deduplicated
     */
    private static function strings(mixed $value): array
    {
        $values = \is_string($value) ? [$value] : (\is_array($value) ? array_filter($value, \is_string(...)) : []);
        $values = array_values(array_unique($values));
        sort($values, \SORT_STRING);

        return $values;
    }
}
