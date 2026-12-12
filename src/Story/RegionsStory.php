<?php

declare(strict_types=1);

namespace App\Story;

use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Repository\TownRepository;
use App\Venues\Command\RecomputeVenueRegions;
use App\Venues\Repository\TaxonomyTermRepository;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\TermGroup;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Story;

/**
 * The demo venue in Kriens (#60), which lies in two regions (Luzern and the Vierwaldstättersee),
 * and the regions of every demo venue. Idempotent: the venue is created once, the regions are
 * recomputed on every load. Needs the towns of app:geo:import-towns (make seed runs it first).
 */
final class RegionsStory extends Story
{
    public const string KRIENS_SLUG = 'festsaal-sonnenberg';

    public function __construct(
        private readonly VenueRepository $venues,
        private readonly TownRepository $towns,
        private readonly TaxonomyTermRepository $terms,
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
        $building = $this->terms->byGroup(TermGroup::Building)[0]
            ?? throw new \LogicException('RegionsStory needs the building terms the migrations seed.');

        $venue = VenueFactory::new()->withContact()->create([
            'name' => 'Festsaal Sonnenberg',
            'capacityMax' => 140,
            'town' => $town,
            'street' => 'Sonnenbergstrasse 12',
        ]);
        VenueTranslationFactory::createOne([
            'venue' => $venue,
            'locale' => 'de',
            'slug' => self::KRIENS_SLUG,
            'summary' => 'Heller Festsaal über Kriens mit Blick auf den Pilatus, für Feiern bis 140 Gäste.',
        ]);
        VenueTermFactory::createOne(['venue' => $venue, 'term' => $building, 'isMain' => true]);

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
