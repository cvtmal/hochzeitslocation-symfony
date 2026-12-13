<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues\Entity;

use App\Venues\Entity\Room;
use App\Venues\Entity\RoomTranslation;
use App\Venues\ValueObject\Seating;
use PHPUnit\Framework\TestCase;

final class RoomTest extends TestCase
{
    public function test_each_seating_type_has_its_own_range(): void
    {
        $room = new Room(VenueObjects::venue(), 1, 180, true);

        foreach (Seating::cases() as $seating) {
            self::assertNull($room->seatingMin($seating));
            self::assertNull($room->seatingMax($seating));
        }

        $room->offerSeating(Seating::Banquet, 40, 120);
        $room->offerSeating(Seating::Apero, null, 200);

        self::assertSame([40, 120], [$room->seatingMin(Seating::Banquet), $room->seatingMax(Seating::Banquet)]);
        self::assertSame([null, 200], [$room->seatingMin(Seating::Apero), $room->seatingMax(Seating::Apero)]);

        $room->offerSeating(Seating::Apero, null, null);
        self::assertNull($room->seatingMax(Seating::Apero));
        self::assertSame(120, $room->seatingMax(Seating::Banquet));
    }

    public function test_apero_has_no_minimum(): void
    {
        $room = new Room(VenueObjects::venue(), 1);

        $this->expectException(\InvalidArgumentException::class);

        $room->offerSeating(Seating::Apero, 10, 200);
    }

    public function test_content_key_move_and_reshape(): void
    {
        self::assertNull((new Room(VenueObjects::venue(), 1))->contentKey());

        $room = new Room(VenueObjects::venue(), 1, contentKey: 'rittersaal');
        self::assertSame('rittersaal', $room->contentKey());
        self::assertNull($room->daylight());
        $before = $room->updatedAt();
        usleep(1);

        $room->moveTo(3);
        $room->reshape(180, true);

        self::assertSame(3, $room->position());
        self::assertSame([180, true], [$room->areaM2(), $room->daylight()]);
        self::assertGreaterThan($before, $room->updatedAt());

        $room->reshape(null, false);
        self::assertSame([null, false], [$room->areaM2(), $room->daylight()]);
    }

    public function test_translation_revise_replaces_name_and_description(): void
    {
        $translation = new RoomTranslation(new Room(VenueObjects::venue(), 1), 'de', 'Rittersaal', 'Alt.');
        $before = $translation->updatedAt();
        usleep(1);

        $translation->revise('Grosser Saal', null);

        self::assertSame(['Grosser Saal', null, 'de'], [$translation->name(), $translation->description(), $translation->locale()]);
        self::assertGreaterThan($before, $translation->updatedAt());
    }
}
