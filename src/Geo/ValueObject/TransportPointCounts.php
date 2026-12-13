<?php

declare(strict_types=1);

namespace App\Geo\ValueObject;

/**
 * The import's counts for one kind of transport point. $invalid rows were skipped.
 */
final readonly class TransportPointCounts
{
    public function __construct(
        public int $created,
        public int $updated,
        public int $unchanged,
        public int $deleted,
        public int $invalid,
    ) {
    }
}
