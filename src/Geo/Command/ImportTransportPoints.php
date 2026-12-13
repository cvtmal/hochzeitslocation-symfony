<?php

declare(strict_types=1);

namespace App\Geo\Command;

/**
 * Import (or refresh) the transport points CSV (`kind,ref,name,lat,lng`). Idempotent; a dry
 * run counts what would change and writes nothing.
 */
final readonly class ImportTransportPoints
{
    public function __construct(
        public string $file,
        public bool $dryRun = false,
    ) {
    }
}
