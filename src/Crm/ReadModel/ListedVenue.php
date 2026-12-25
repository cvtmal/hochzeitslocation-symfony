<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

/**
 * A venue the site already has, in any status, as the listings export compares it with the crawl.
 * `nameKey` is `geo_fold_de(name)`; the coordinates are null when they are only the town's centre.
 */
final readonly class ListedVenue
{
    /**
     * @param list<string> $zips the venue's own ZIP and every ZIP of its town
     */
    public function __construct(
        public int $number,
        public string $nameKey,
        public array $zips,
        public ?string $email,
        public ?string $website,
        public ?float $lat,
        public ?float $lng,
        public ?string $contentKey,
    ) {
    }
}
