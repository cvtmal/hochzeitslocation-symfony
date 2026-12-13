<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One room in the room editor (#25, CMS-5, D23): every field the drawer edits, the number of
 * photos it holds (they move to the gallery when it is deleted, D14) and its row token. #83: no room
 * min/max, height or floor; `daylight` is a `TriState` value (`yes|no|unknown`), the drawer's tri-state.
 */
final readonly class ManagedRoom
{
    /**
     * @param array<string, string>                      $names        locale → name, only the locales with a row
     * @param array<string, ?string>                     $descriptions locale → description, the same locales
     * @param string                                     $daylight     a TriState value
     * @param array<string, array{min: ?int, max: ?int}> $seating      every Seating value → its range (min always null without `hasMinimum()`)
     * @param bool                                       $fromContent  the room came from the content import (it has a content_key)
     * @param string                                     $token        the row token (`RowTokens::sql()` of `rooms.updated_at`)
     */
    public function __construct(
        public string $id,
        public int $position,
        public array $names,
        public array $descriptions,
        public ?int $areaM2,
        public string $daylight,
        public array $seating,
        public bool $fromContent,
        public int $photoCount,
        public string $token,
    ) {
    }

    /**
     * The island's props and the JSON answers of the room endpoints (PF10).
     *
     * @return array{id: string, position: int, names: array<string, string>, descriptions: array<string, ?string>, areaM2: ?int, daylight: string, seating: array<string, array{min: ?int, max: ?int}>, fromContent: bool, photoCount: int, token: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'position' => $this->position,
            'names' => $this->names,
            'descriptions' => $this->descriptions,
            'areaM2' => $this->areaM2,
            'daylight' => $this->daylight,
            'seating' => $this->seating,
            'fromContent' => $this->fromContent,
            'photoCount' => $this->photoCount,
            'token' => $this->token,
        ];
    }
}
