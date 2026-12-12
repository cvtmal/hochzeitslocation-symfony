<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * A published venue the place report (#60, `app:venues:report-place-gaps`) names: its public number and name.
 */
final readonly class VenuePlaceGap
{
    public function __construct(
        public int $number,
        public string $name,
    ) {
    }
}
