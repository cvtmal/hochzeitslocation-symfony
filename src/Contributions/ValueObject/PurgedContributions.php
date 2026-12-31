<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * What a purge deleted, or would delete (#107).
 */
final readonly class PurgedContributions
{
    public function __construct(
        public int $invitations,
        public int $videos,
        public int $uploads,
    ) {
    }
}
