<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

/**
 * A town of one ZIP: its official name, that name folded by `geo_fold_de()` and its canton, lower case.
 */
final readonly class ZipTown
{
    public function __construct(
        public string $name,
        public string $nameKey,
        public string $cantonCode,
    ) {
    }
}
