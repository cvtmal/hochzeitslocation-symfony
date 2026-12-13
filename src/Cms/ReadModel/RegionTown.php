<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Venues\ValueObject\TownText;

/**
 * A town the region editor (#76) can add to a rule: its BFS number goes into the municipality
 * list, its centre into a circle. `zip` is the one a ZIP search matched, else the town's lowest.
 */
final readonly class RegionTown
{
    public function __construct(
        public string $id,
        public string $name,
        public string $zip,
        public string $cantonCode,
        public int $bfsNumber,
        public float $lat,
        public float $lng,
    ) {
    }

    /** "8706 Meilen". */
    public function label(): string
    {
        return TownText::format($this->zip, $this->name);
    }
}
