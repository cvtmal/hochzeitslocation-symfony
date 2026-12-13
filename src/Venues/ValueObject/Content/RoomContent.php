<?php

declare(strict_types=1);

namespace App\Venues\ValueObject\Content;

/**
 * One room of venue.yaml; the list order is its position.
 */
final readonly class RoomContent
{
    /**
     * @param array<string, array{name: string, description: ?string}> $translations by locale
     * @param array<string, array{min: ?int, max: ?int}>               $seating      by Seating value; apéro has no min
     * @param list<PhotoContent>                                       $photos
     */
    public function __construct(
        public string $key,
        public array $translations,
        public ?int $areaM2,
        public ?bool $daylight,
        public array $seating,
        public array $photos,
    ) {
    }
}
