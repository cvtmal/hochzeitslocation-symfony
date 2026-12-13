<?php

declare(strict_types=1);

namespace App\Story;

use App\Factory\RoomFactory;
use App\Factory\RoomTranslationFactory;
use App\Factory\VenueDocumentFactory;
use App\Factory\VenueDocumentTranslationFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenuePhotoTranslationFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Entity\Town;
use App\Geo\Repository\TownRepository;
use App\Venues\Command\AssignVenueRegions;
use App\Venues\Entity\Room;
use App\Venues\Entity\Venue;
use App\Venues\Entity\VenuePartner;
use App\Venues\Entity\VenueTranslation;
use App\Venues\Entity\VenueWeddingPackage;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartnerCategory;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\PriceUnit;
use App\Venues\ValueObject\Seating;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VideoLink;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Story;

use function Zenstruck\Foundry\Persistence\save;

/**
 * Three published showcase venues of the same shape, one per package (#71), so the profile's
 * package rules (S19) can be seen side by side: `paketprobe-gratis`, `paketprobe-standard`,
 * `paketprobe-premium`. Each has 30 gallery photos (DemoMedia's 30 originals, in order), 2 rooms
 * with one photo each, 5 PDFs, phone, inquiry e-mail, website, Instagram, a fictional Google
 * place ID (a keyless dev shows only the Maps link), the languages and `amenity.corkage` (the
 * «Ausstattung» Standard fields) and the facts the FAQ reads. Each also stores the full #77 set:
 * prices (Saalmiete 1'500–4'000, Menü ab 145, Mindestkonsumation 5'000), the three answers, a
 * YouTube video, 3 Hochzeitspakete and 5 partners, so Gratis shows what the package hides and
 * Standard shows the cut to 1 package and 3 partners. Since #83 each also has the catering «Hauseigen oder
 * eigener Caterer» with a corkage of CHF 15, 12 rooms to sleep in, 30 free parking spaces, and rooms with and
 * without daylight. They stand in the most populous
 * town of Zürich, where DemoStory has other venues, so the Gratis profile shows
 * "Ähnliche Locations".
 *
 * Loaded after RegionsStory, so no earlier demo venue changes its number; it assigns the regions
 * of its own venues. Idempotent per slug. Needs the towns of app:geo:import-towns (make seed
 * runs it first) and is not used by any test.
 */
final class ProfilePackagesStory extends Story
{
    /** slug => [name, package] */
    public const array VENUES = [
        'paketprobe-gratis' => ['Paketprobe Gratis', Package::Free],
        'paketprobe-standard' => ['Paketprobe Standard', Package::Standard],
        'paketprobe-premium' => ['Paketprobe Premium', Package::Premium],
    ];

    private const array ROOM_NAMES = ['Festsaal', 'Gewölbekeller'];
    private const array DOCUMENT_TITLES = ['Preisliste', 'Bankettmappe', 'Menüvorschläge', 'Getränkekarte', 'Hausordnung'];
    private const string VIDEO_URL = 'https://www.youtube.com/watch?v=aqz-KE-bpKQ';
    /** [title, price in francs, unit, content, min guests] */
    private const array WEDDING_PACKAGES = [
        ['Apéro-Paket', 38, PriceUnit::PerGuest, 'Prosecco, Orangensaft und drei Sorten Apéro-Häppchen.', null],
        ['Hochzeitsmenü', 125, PriceUnit::PerGuest, 'Vier-Gang-Menü mit Weinbegleitung und Kaffee.', 60],
        ['Saal exklusiv', 4500, PriceUnit::Flat, 'Der ganze Abend nur für euch, mit Aufbau und Reinigung.', null],
    ];
    /** [category, name, website] */
    private const array PARTNERS = [
        [PartnerCategory::Photography, 'Atelier Muster', 'https://atelier-muster.example.ch'],
        [PartnerCategory::FlowersDecor, 'Blumen Beispiel', 'https://blumen-beispiel.example.ch'],
        [PartnerCategory::Dj, 'DJ Fiktiv', null],
        [PartnerCategory::Officiant, 'Trauredner Demo', 'https://trauredner-demo.example.ch'],
        [PartnerCategory::Musicians, 'Trio Probe', null],
    ];
    private const array TERMS = [
        [TermGroup::Language, 'de'],
        [TermGroup::Language, 'en'],
        [TermGroup::Language, 'fr'],
        [TermGroup::Amenity, 'corkage'],
        [TermGroup::Amenity, 'overnight'],
        [TermGroup::Amenity, 'parking'],
        [TermGroup::Ceremony, 'civil_ceremony'],
        [TermGroup::Ceremony, 'free_ceremony'],
    ];

    public function __construct(
        private readonly VenueRepository $venues,
        private readonly TownRepository $towns,
        private readonly DemoMedia $media,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function build(): void
    {
        $town = $this->towns->findBy(['canton' => 'zh'], ['population' => 'DESC', 'name' => 'ASC'], 1)[0]
            ?? throw new \LogicException('ProfilePackagesStory needs towns: run "bin/console app:geo:import-towns" first (make seed does).');

        $index = 0;
        foreach (self::VENUES as $slug => [$name, $package]) {
            ++$index;
            if ($this->venues->isSlugTaken('de', $slug, null)) {
                continue;
            }
            $number = $this->createVenue($slug, $name, $package, $index, $town);
            $this->commandBus->dispatch(new AssignVenueRegions($number));
        }
    }

    private function createVenue(string $slug, string $name, Package $package, int $index, Town $town): int
    {
        $handle = str_replace('-', '_', $slug);
        $venue = VenueFactory::new()->mainKind(VenueKind::Hall)->package($package)
            ->afterInstantiate(static function (Venue $venue) use ($slug, $handle, $index): void {
                $venue->changeContact('+4144123456'.$index, 'info@'.$slug.'.example.ch', 'https://'.$slug.'.example.ch', 'Andrea Muster');
                $venue->changeInstagram('https://www.instagram.com/'.$handle);
                $venue->changeGooglePlace('ChIJ_'.$handle.'_demo', false);
                $venue->changeStandingCapacity(220);
                $venue->changeDistances('0.8', 'Zürich HB', null, null, null, null);
                $venue->changePriceLevel(PriceLevel::Medium);
                $venue->describeCatering(Catering::InHouseOrOwn, 1_500);
                $venue->changeOvernightRooms(12);
                $venue->describeParking(30, true);
                $venue->changePrices(150_000, 400_000, 14_500, 500_000, PriceLevel::Medium, null);
                $venue->changeVideo(VideoLink::fromInput(self::VIDEO_URL));
            })
            ->create([
                'name' => $name,
                'capacityMin' => 40,
                'capacityMax' => 220,
                'town' => $town,
                'street' => 'Musterstrasse '.$index,
            ]);
        VenueTranslationFactory::new()->afterInstantiate(static function (VenueTranslation $translation): void {
            $translation->answerQuestions(
                'Du feierst im Festsaal und im Gewölbekeller, ohne das Haus zu wechseln.',
                'Für Fotos gehst du mit deinem Schatz in den Innenhof unter die alte Linde.',
                'Reserviere früh: die Samstage im Sommer sind schnell vergeben.',
            );
        })->create([
            'venue' => $venue,
            'locale' => 'de',
            'slug' => $slug,
            'summary' => 'Probeprofil mit allem, was ein Profil zeigen kann, damit die Regeln des Pakets zu sehen sind.',
            'description' => 'Diese Location gibt es nicht. Sie trägt Fotos, Räume, Dokumente, Kontakt und Fakten, damit man sieht, was das Paket davon zeigt.',
            'parkingText' => '30 Parkplätze vor dem Haus',
        ]);
        foreach (self::TERMS as [$group, $code]) {
            VenueTermFactory::new()->term($group, $code)->create(['venue' => $venue]);
        }

        $rooms = [];
        foreach (self::ROOM_NAMES as $position => $roomName) {
            $room = RoomFactory::new()->withSeating(Seating::Banquet, null, 0 === $position ? 160 : 80)->withSeating(Seating::Apero, null, 0 === $position ? 220 : 100)->create([
                'venue' => $venue,
                'position' => $position + 1,
                'areaM2' => 0 === $position ? 260 : 120,
                'daylight' => 0 === $position,
            ]);
            RoomTranslationFactory::createOne(['room' => $room, 'locale' => 'de', 'name' => $roomName]);
            $rooms[] = $room;
        }
        $venue->summariseRooms(\count($rooms), 260);

        foreach (self::WEDDING_PACKAGES as $position => [$title, $francs, $unit, $content, $minGuests]) {
            save(new VenueWeddingPackage($venue, $position + 1, $title, $francs * 100, $unit, $content, $minGuests));
        }
        foreach (self::PARTNERS as $position => [$category, $partnerName, $website]) {
            save(new VenuePartner($venue, $position + 1, $category, $partnerName, $website));
        }

        $number = $venue->number();
        $this->media->resetVenue($number);
        foreach (self::DOCUMENT_TITLES as $position => $title) {
            $path = \sprintf('demo/%s/%d.pdf', $slug, $position + 1);
            $document = VenueDocumentTranslationFactory::createOne([
                'document' => VenueDocumentFactory::new([
                    'venue' => $venue,
                    'position' => $position + 1,
                    'path' => $path,
                    'sizeBytes' => $this->media->writePdf($path, $title.' '.$name),
                ]),
                'locale' => 'de',
                'title' => $title,
            ])->document();
            $this->media->publishDocument($path, $number, $document->id());
        }

        for ($position = 1; $position <= DemoMedia::ORIGINALS; ++$position) {
            $this->createPhoto($name, $venue, null, $position, $position, $number);
        }
        foreach ($rooms as $roomIndex => $room) {
            $this->createPhoto($name, $venue, $room, 1, $roomIndex + 1, $number);
        }

        return $number;
    }

    /**
     * DemoStory's photo helper (copied, #71 may not edit DemoStory), with an alt text on every photo.
     */
    private function createPhoto(string $name, Venue $venue, ?Room $room, int $position, int $original, int $number): void
    {
        \assert($original >= 1 && $original <= DemoMedia::ORIGINALS);
        [$image, $directory] = $this->media->variants($original);
        $photo = VenuePhotoFactory::createOne([
            'venue' => $venue,
            'room' => $room,
            'position' => $position,
            'originalPath' => DemoMedia::originalPath($original),
            'image' => $image,
        ]);
        $this->media->publishPhoto($image, $directory, $number, $photo->id());
        VenuePhotoTranslationFactory::createOne([
            'photo' => $photo,
            'locale' => 'de',
            'alt' => \sprintf('%s, Bild %d', $name, $position),
        ]);
    }
}
