<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

/**
 * What a recomputation of every venue's regions did (#60), or in a dry run would do.
 */
final readonly class RecomputeRegionsResult
{
    /**
     * @param int       $withoutRegion     venues that are in no region afterwards
     * @param list<int> $lockedPrimaryLost numbers of the venues whose locked primary region gave way,
     *                                     because the venue is no longer in it
     * @param int       $lakeAdded         venues that got `setting.lake` from a lake region (#68)
     */
    public function __construct(
        public int $venues,
        public int $changed,
        public int $unchanged,
        public int $withoutRegion,
        public array $lockedPrimaryLost,
        public int $lakeAdded = 0,
    ) {
    }
}
