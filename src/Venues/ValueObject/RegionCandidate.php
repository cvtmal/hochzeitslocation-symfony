<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

use App\Geo\ValueObject\RegionRulePart;
use App\Geo\ValueObject\RegionType;

/**
 * One of a venue's regions as a candidate for its primary region (#60). `part` and
 * `distanceKm` come from the rule's match; a region that was only stated by hand has neither.
 * `isLake` is the region's `is_lake` (#68), whichever way the venue is in it.
 */
final readonly class RegionCandidate
{
    /** The rank of a region no part of the rule matched: after every part. */
    private const int STATED_ONLY_RANK = 3;

    public function __construct(
        public string $regionId,
        public RegionType $type,
        public ?RegionRulePart $part,
        public ?float $distanceKm,
        public string $name,
        public string $slug,
        public bool $isLake = false,
    ) {
    }

    /**
     * The region to propose as primary: an area before a hub, then the closest part of the
     * rule (town list, circle, canton list, stated only), then the nearest circle centre (none
     * last), then the name, then the slug. The order of the input does not matter.
     *
     * @param array<self> $candidates
     */
    public static function propose(array $candidates): ?string
    {
        $candidates = array_values($candidates);
        if ([] === $candidates) {
            return null;
        }
        usort($candidates, self::compare(...));

        return $candidates[0]->regionId;
    }

    private static function compare(self $a, self $b): int
    {
        return [$a->typeRank(), $a->partRank(), null === $a->distanceKm ? 1 : 0, $a->distanceKm ?? 0.0]
            <=> [$b->typeRank(), $b->partRank(), null === $b->distanceKm ? 1 : 0, $b->distanceKm ?? 0.0]
            ?: strcmp($a->name, $b->name)
            ?: strcmp($a->slug, $b->slug);
    }

    private function typeRank(): int
    {
        return RegionType::Area === $this->type ? 0 : 1;
    }

    private function partRank(): int
    {
        return $this->part?->rank() ?? self::STATED_ONLY_RANK;
    }
}
