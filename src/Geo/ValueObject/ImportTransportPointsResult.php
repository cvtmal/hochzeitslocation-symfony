<?php

declare(strict_types=1);

namespace App\Geo\ValueObject;

/**
 * What app:geo:import-transport-points changed (or, in a dry run, would change), per kind of
 * the file. A row whose kind is unknown belongs to no kind and is counted in $unknownKind.
 */
final readonly class ImportTransportPointsResult
{
    /**
     * @param array<string, TransportPointCounts> $counts keyed by TransportKind value, in enum order, only kinds of the file
     */
    public function __construct(
        public array $counts,
        public int $unknownKind,
    ) {
    }

    public function for(TransportKind $kind): ?TransportPointCounts
    {
        return $this->counts[$kind->value] ?? null;
    }
}
