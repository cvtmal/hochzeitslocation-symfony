<?php

declare(strict_types=1);

namespace App\Story;

use App\Factory\RoomFactory;
use App\Factory\RoomTranslationFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Repository\TownRepository;
use App\Venues\Command\RecomputeVenueRegions;
use App\Venues\Entity\Venue;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\Seating;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Story;

/**
 * The demo venue in Kriens (#60), which lies in two regions (Luzern and the Vierwaldstättersee),
 * and the regions of every demo venue. Idempotent: the venue is created once, the regions are
 * recomputed on every load. Needs the towns of app:geo:import-towns (make seed runs it first).
 * Since #69 the Kriens venue answers all 8 FAQ questions of the detail page, so it is the FAQ showcase.
 * Since #83 its catering is «Nur eigener Caterer» (own catering allowed plus external caterers, as the migration
 * maps it), it has 8 rooms to sleep in and 40 parking spaces, and its one room «Festsaal» (banquet 120) has
 * daylight, which was a venue fact before.
 */
final class RegionsStory extends Story
{
    public const string KRIENS_SLUG = 'festsaal-sonnenberg';

    public function __construct(
        private readonly VenueRepository $venues,
        private readonly TownRepository $towns,
        private readonly DemoMedia $media,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function build(): void
    {
        if (!$this->venues->isSlugTaken('de', self::KRIENS_SLUG, null)) {
            $this->createKriensVenue();
        }

        // Last: the handler clears the entity manager, so nothing may follow it.
        $this->commandBus->dispatch(new RecomputeVenueRegions());
    }

    private function createKriensVenue(): void
    {
        $town = $this->towns->findByZipAndName('6010', 'Kriens', 'lu')[0]
            ?? throw new \LogicException('RegionsStory needs towns: run "bin/console app:geo:import-towns" first (make seed does).');

        $venue = VenueFactory::new()->withContact()->mainKind(VenueKind::Hall)
            ->afterInstantiate(static function (Venue $venue): void {
                // Every field the detail page's FAQ reads (#69, P9).
                $venue->changeStandingCapacity(140);
                $venue->changeDistances('1.2', 'Kriens', null, null, null, null);
                $venue->describePartyRules(null, true, new \DateTimeImmutable('1970-01-01 01:00:00'), null);
                $venue->changePriceLevel(PriceLevel::Medium);
                $venue->describeCatering(Catering::OwnOnly, null);
                $venue->changeOvernightRooms(8);
                $venue->describeParking(40, null);
            })
            ->create([
                'name' => 'Festsaal Sonnenberg',
                'capacityMin' => 60,
                'capacityMax' => 140,
                'town' => $town,
                'street' => 'Sonnenbergstrasse 12',
            ]);
        VenueTranslationFactory::createOne([
            'venue' => $venue,
            'locale' => 'de',
            'slug' => self::KRIENS_SLUG,
            'summary' => 'Heller Festsaal über Kriens mit Blick auf den Pilatus, für Feiern bis 140 Gäste.',
            'parkingText' => '40 Parkplätze vor dem Haus',
        ]);
        foreach ([
            [TermGroup::Ceremony, 'civil_ceremony'],
            [TermGroup::Ceremony, 'free_ceremony'],
            [TermGroup::Ceremony, 'chapel'],
            [TermGroup::Amenity, 'overnight'],
            [TermGroup::Amenity, 'parking'],
        ] as [$group, $code]) {
            VenueTermFactory::new()->term($group, $code)->create(['venue' => $venue]);
        }
        $room = RoomFactory::new()->withSeating(Seating::Banquet, 60, 120)->create(['venue' => $venue, 'position' => 1, 'areaM2' => 180, 'daylight' => true]);
        RoomTranslationFactory::createOne(['room' => $room, 'locale' => 'de', 'name' => 'Festsaal']);
        $venue->summariseRooms(1, 180);

        $number = $venue->number();
        $this->media->resetVenue($number);
        [$image, $directory] = $this->media->variants(1);
        $photo = VenuePhotoFactory::createOne([
            'venue' => $venue,
            'room' => null,
            'position' => 1,
            'originalPath' => DemoMedia::originalPath(1),
            'image' => $image,
        ]);
        $this->media->publishPhoto($image, $directory, $number, $photo->id());
    }
}
