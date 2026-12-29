<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\RoomFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Entity\Venue;
use App\Venues\ReadModel\CompleteVenue;
use App\Venues\ReadModel\CompleteVenuesQuery;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * "Komplett ausgefüllt" (issue #23): published, from the owner's content folders, with a gallery photo. One venue
 * per case; the rows of other tests' data are left out by number.
 */
final class CompleteVenuesQueryTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_it_lists_the_published_folder_venues_with_a_gallery_photo(): void
    {
        $complete = $this->venue('schloss-komplett', photo: true);
        $granted = $this->venue('villa-zugeteilt', photo: true, factory: VenueFactory::new()->grantedPackage(Package::Premium));
        $bought = $this->venue('hof-bezahlt', photo: true, factory: VenueFactory::new()->package(Package::Standard));
        // "el" inside a key or a tail without a number is no eventlokale key.
        $lookalike = $this->venue('hotel-el-paradiso', photo: true);
        $others = [
            'a folder venue without a photo' => $this->venue('scheune-ohne-foto', photo: false),
            'a folder venue with a room photo only' => $this->venue('saal-nur-raumfoto', photo: false, roomPhoto: true),
            'an eventlokale listing' => $this->venue('festhalle-el4711', photo: true),
            'a venue made in the CMS' => $this->venue(null, photo: true),
            'an unpublished folder venue' => $this->venue('schloss-offline', photo: true, status: VenueStatus::Unpublished),
        ];
        $numbers = array_map(static fn (Venue $venue): int => $venue->number(), [$complete, $granted, $bought, $lookalike, ...array_values($others)]);

        $query = self::getContainer()->get(CompleteVenuesQuery::class);
        self::assertInstanceOf(CompleteVenuesQuery::class, $query);
        $found = array_values(array_filter($query->all(), static fn (CompleteVenue $venue): bool => \in_array($venue->number, $numbers, true)));

        self::assertEquals([
            new CompleteVenue($complete->number(), Package::Free, false),
            new CompleteVenue($granted->number(), Package::Premium, true),
            new CompleteVenue($bought->number(), Package::Standard, false),
            new CompleteVenue($lookalike->number(), Package::Free, false),
        ], $found);
        self::assertSame([false, false, true, false], array_map(static fn (CompleteVenue $venue): bool => $venue->hasBoughtPackage(), $found));
    }

    private function venue(?string $contentKey, bool $photo, bool $roomPhoto = false, VenueStatus $status = VenueStatus::Published, ?VenueFactory $factory = null): Venue
    {
        $venue = ($factory ?? VenueFactory::new())->create(['contentKey' => $contentKey, 'status' => $status]);
        if ($photo) {
            VenuePhotoFactory::createOne(['venue' => $venue]);
        }
        if ($roomPhoto) {
            VenuePhotoFactory::createOne(['venue' => $venue, 'room' => RoomFactory::createOne(['venue' => $venue])]);
        }

        return $venue;
    }
}
