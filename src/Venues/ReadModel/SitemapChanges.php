<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * The newest change among the published venues of each canton, town and kind of venue (#17's
 * landing pages), keyed by canton code, town id and kind (#59: a venue counts for its Haupt-Art
 * and for each of its weitere Arten, as on the kind page).
 */
final readonly class SitemapChanges
{
    /**
     * @param array<string, \DateTimeImmutable> $cantons
     * @param array<string, \DateTimeImmutable> $towns
     * @param array<string, \DateTimeImmutable> $kinds
     */
    public function __construct(
        public array $cantons,
        public array $towns,
        public array $kinds,
    ) {
    }
}
