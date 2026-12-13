<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

/**
 * What a recomputation of every venue's distances did (#85), or in a dry run would do.
 */
final readonly class RecomputeDistancesResult
{
    /**
     * @param int $withoutCoordinates venues without coordinates, whose pairs stay as they are
     * @param int $manualKept         venues with at least one pair set by hand, which was kept
     */
    public function __construct(
        public int $venues,
        public int $changed,
        public int $unchanged,
        public int $withoutCoordinates,
        public int $manualKept,
    ) {
    }
}
