<?php

declare(strict_types=1);

namespace App\Geo\ValueObject;

use App\Geo\Exception\InvalidRegionRule;

/**
 * Which places a region holds (`regions.rule`): whole cantons, single municipalities by
 * BFS number, and circles around a point. The canonical form always has the three keys;
 * cantons and municipalities are sorted and free of duplicates, circles keep their order.
 */
final readonly class RegionRule
{
    public const int MAX_MUNICIPALITIES = 300;
    public const int MAX_CIRCLES = 10;
    public const int MAX_KM = 50;

    private const int MAX_MUNICIPALITY_NUMBER = 9999;
    private const int MAX_LABEL_LENGTH = 100;
    /** The box of `chk_towns_lat` and `chk_towns_lng`. */
    private const float MIN_LAT = 45.8;
    private const float MAX_LAT = 47.9;
    private const float MIN_LNG = 5.9;
    private const float MAX_LNG = 10.6;
    private const array CIRCLE_KEYS = ['label', 'lat', 'lng', 'km'];

    /**
     * @param list<string>                                                      $cantons
     * @param list<int>                                                         $municipalities
     * @param list<array{label: string, lat: float, lng: float, km: int|float}> $circles
     */
    private function __construct(
        public array $cantons,
        public array $municipalities,
        public array $circles,
    ) {
    }

    /**
     * @param array<mixed> $rule
     */
    public static function fromArray(array $rule): self
    {
        foreach (array_keys($rule) as $key) {
            if (null === RegionRulePart::tryFrom((string) $key)) {
                throw InvalidRegionRule::unknownKey((string) $key);
            }
        }

        return new self(
            self::cantons(\array_key_exists(RegionRulePart::CantonList->value, $rule) ? $rule[RegionRulePart::CantonList->value] : []),
            self::municipalities(\array_key_exists(RegionRulePart::TownList->value, $rule) ? $rule[RegionRulePart::TownList->value] : []),
            self::circles(\array_key_exists(RegionRulePart::Circle->value, $rule) ? $rule[RegionRulePart::Circle->value] : []),
        );
    }

    public static function empty(): self
    {
        return new self([], [], []);
    }

    /**
     * @return array{cantons: list<string>, municipalities: list<int>, circles: list<array{label: string, lat: float, lng: float, km: int|float}>}
     */
    public function toArray(): array
    {
        return [
            RegionRulePart::CantonList->value => $this->cantons,
            RegionRulePart::TownList->value => $this->municipalities,
            RegionRulePart::Circle->value => $this->circles,
        ];
    }

    /**
     * @return list<string>
     */
    private static function cantons(mixed $value): array
    {
        if (!\is_array($value)) {
            throw InvalidRegionRule::unknownCanton(get_debug_type($value));
        }

        $cantons = [];
        foreach ($value as $canton) {
            if (!\is_string($canton) || null === Canton::tryFrom($canton)) {
                throw InvalidRegionRule::unknownCanton(\is_string($canton) ? $canton : get_debug_type($canton));
            }
            $cantons[] = $canton;
        }

        $cantons = array_unique($cantons);
        sort($cantons, \SORT_STRING);

        return $cantons;
    }

    /**
     * @return list<int>
     */
    private static function municipalities(mixed $value): array
    {
        if (!\is_array($value)) {
            throw InvalidRegionRule::municipality(get_debug_type($value));
        }

        $municipalities = [];
        foreach ($value as $number) {
            if (!\is_int($number) || $number < 1 || $number > self::MAX_MUNICIPALITY_NUMBER) {
                throw InvalidRegionRule::municipality(\is_scalar($number) ? (string) $number : get_debug_type($number));
            }
            $municipalities[] = $number;
        }

        $municipalities = array_unique($municipalities);
        if (\count($municipalities) > self::MAX_MUNICIPALITIES) {
            throw InvalidRegionRule::tooMany(RegionRulePart::TownList->value, self::MAX_MUNICIPALITIES);
        }
        sort($municipalities, \SORT_NUMERIC);

        return $municipalities;
    }

    /**
     * @return list<array{label: string, lat: float, lng: float, km: int|float}>
     */
    private static function circles(mixed $value): array
    {
        if (!\is_array($value)) {
            throw InvalidRegionRule::circle(1, 'the circles are not a list');
        }
        if (\count($value) > self::MAX_CIRCLES) {
            throw InvalidRegionRule::tooMany(RegionRulePart::Circle->value, self::MAX_CIRCLES);
        }

        $circles = [];
        foreach (array_values($value) as $index => $circle) {
            $circles[] = self::circle($index + 1, $circle);
        }

        return $circles;
    }

    /**
     * @return array{label: string, lat: float, lng: float, km: int|float}
     */
    private static function circle(int $position, mixed $circle): array
    {
        if (!\is_array($circle)) {
            throw InvalidRegionRule::circle($position, 'it is not an object');
        }
        foreach (array_keys($circle) as $key) {
            if (!\in_array($key, self::CIRCLE_KEYS, true)) {
                throw InvalidRegionRule::unknownKey(RegionRulePart::Circle->value.'.'.$key);
            }
        }

        $label = $circle['label'] ?? null;
        if (!\is_string($label) || '' === $label || mb_strlen($label) > self::MAX_LABEL_LENGTH) {
            throw InvalidRegionRule::circle($position, \sprintf('the label must have 1 to %d characters', self::MAX_LABEL_LENGTH));
        }

        $lat = $circle['lat'] ?? null;
        if ((!\is_int($lat) && !\is_float($lat)) || !($lat >= self::MIN_LAT && $lat <= self::MAX_LAT)) {
            throw InvalidRegionRule::circle($position, \sprintf('lat must be a number from %s to %s', self::MIN_LAT, self::MAX_LAT));
        }

        $lng = $circle['lng'] ?? null;
        if ((!\is_int($lng) && !\is_float($lng)) || !($lng >= self::MIN_LNG && $lng <= self::MAX_LNG)) {
            throw InvalidRegionRule::circle($position, \sprintf('lng must be a number from %s to %s', self::MIN_LNG, self::MAX_LNG));
        }

        $km = $circle['km'] ?? null;
        if ((!\is_int($km) && !\is_float($km)) || !($km > 0 && $km <= self::MAX_KM)) {
            throw InvalidRegionRule::circle($position, \sprintf('km must be a number above 0 and at most %d', self::MAX_KM));
        }

        return ['label' => $label, 'lat' => (float) $lat, 'lng' => (float) $lng, 'km' => $km];
    }
}
