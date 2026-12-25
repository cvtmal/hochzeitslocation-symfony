<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geo;

/**
 * Whether this PHPUnit process has imported the towns. A static property of the trait itself
 * would exist once per class that uses it.
 */
final class TownDatasetState
{
    public static bool $imported = false;
}
