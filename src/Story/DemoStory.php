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
use App\Geo\ValueObject\Canton;
use App\Shared\Uid\EntityId;
use App\Venues\Entity\Room;
use App\Venues\Entity\TaxonomyTerm;
use App\Venues\Entity\Venue;
use App\Venues\Entity\VenueDocument;
use App\Venues\Entity\VenueFaqEntry;
use App\Venues\Entity\VenuePartner;
use App\Venues\Entity\VenueTranslation;
use App\Venues\Entity\VenueWeddingPackage;
use App\Venues\Repository\TaxonomyTermRepository;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartnerCategory;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\PriceUnit;
use App\Venues\ValueObject\Seating;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VideoLink;
use Faker\Generator;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Zenstruck\Foundry\Story;

use function Zenstruck\Foundry\faker;
use function Zenstruck\Foundry\Persistence\flush_after;
use function Zenstruck\Foundry\Persistence\save;

/**
 * 60 fictional demo venues (S8), loaded by `make seed` through AppStory.
 *
 * - Every canton (venue i is in canton i % 26, in its 1st–3rd most populous town), plus one
 *   Liechtenstein venue (#46), and every package (#65: 9 Premium, 21 Standard, 30 Gratis,
 *   spread over the cantons), each with an award on its first three venues and none on the rest.
 * - 1–5 rooms, 0–2 documents, terms of every group (one main setting each). No own rating or
 *   reviews: #53 retired them.
 * - Art and Stil (#59): every venue has a Haupt-Art, 0–3 weitere Arten (never the Haupt-Art),
 *   0–2 Stile, and about one in four is an Apéro-Location. They come from a seeded RNG of
 *   their own per venue, so faker's sequence carries none of them.
 * - Deterministic: faker is seeded and the distribution is index-based.
 * - Idempotent: it does nothing when venues exist, because `make seed` appends.
 * - Needs the towns of app:geo:import-towns (make seed runs it first).
 * - Photos (#5): 3–8 gallery photos per venue (8 for every tenth), 1–2 in the first room of
 *   every third venue, from DemoMedia's 30 drawn originals; odd positions get a German alt
 *   row, even ones exercise the fallback alt. Every document gets a real one-page PDF, so
 *   size_bytes is its size. Media is created after all venues and uses its own seeded RNG,
 *   so the venue data stays exactly #4's (factory defaults draw from the shared faker).
 * - Variants are cached in var/demo-media/ per original: the first, cold `make seed` renders
 *   them (10–15 s once), later loads only copy files into public/media/<number>/. Before
 *   publishing, a venue's public/media/<number>/ is emptied (numbers restart after db-fresh).
 * - Wedding facts (#31): every second venue (even index) has the owner facts of S14, the
 *   others none, so both states of the detail page stay visible. Their share of each fact is
 *   index-based, all four curfew states occur, and the terms come from a seeded RNG of their
 *   own, after the media step, so nothing before it shifts.
 * - Prices (#70): two of every three of those venues have prices, their menu price cycling
 *   through CHF 85, 135 and 220, so all three Preisniveaus are computed; the third keeps the
 *   hand-set level. Each venue with prices has 0–3 Hochzeitspakete and 0–4 partners, every
 *   second wedding-facts venue answers the three questions, and the Premium ones among them
 *   have a video. All of it draws from a seeded RNG of its own (PRICE_SEED), so the terms
 *   above keep their draws.
 * - Ausstattung (#79): the older draws run on the vocabulary without the #79 and #90 codes
 *   (AUSSTATTUNG_CODES), so no venue moved. Then, from a seeded RNG of its own
 *   (AUSSTATTUNG_SEED), the wedding-facts venues get picks of the groups table_shape, rules and
 *   service, and index-based shares get the #79 codes of the older groups (Hund erlaubt on a
 *   third, Freie Trauung draussen on a quarter), billing details, an external caterer fee
 *   (some venues with prices), a hotel distance, a curfew extension (some venues with a curfew)
 *   and, on paid venues, an offer (some of them long expired). Mikrofon and Platz für Apéro draussen
 *   go to every fifth and seventh venue of all 60.
 * - Ideal guest range, food options and «Eigene Küche» (#90): index-based, no draw. Every third venue with a
 *   minimum has an ideal range inside its capacity.
 * - Form cleanup (#83): no struck field, group or code is written; the summary is at most 160
 *   characters; a room has a banquet range (the first room's maximum is the venue's), sometimes an
 *   apéro maximum and daylight. Index-based shares of the wedding-facts venues get each catering
 *   value, a corkage (with the tick amenity.corkage), overnight rooms (with amenity.overnight) and
 *   parking spaces, free or not (with amenity.parking), as the wedding card's tick rule does. Each
 *   wedding-facts venue has exactly one usage.
 * - Own FAQ entries (#83 follow-up): the first Standard venue among the wedding-facts venues has the two
 *   questions of FAQ_ENTRIES, shown after its generated questions. No draw.
 * - Contact extras (#96): index-based, no draw. A salutation on some venues with a contact person, a note to
 *   the team, a free kind on some of the `special` venues, further languages on some wedding-facts venues, and
 *   the hosts' photo on every fifth venue, in every package. Venue 35 (alpstube-buchenrain) has all five.
 *
 * Names come from the word lists below and texts from faker; nothing is taken from
 * eventlokale.
 */
final class DemoStory extends Story
{
    public const VENUES = 60;

    /** Venue i is named PREFIXES[i % 12] + SUFFIXES[i % 15]: 60 distinct pairs (lcm 12, 15). */
    private const PREFIXES = [
        'Landgut', 'Seehaus', 'Gasthof', 'Schlossgut', 'Waldhaus', 'Villa',
        'Remise', 'Gutshof', 'Kulturscheune', 'Zunftsaal', 'Alpstube', 'Rebhaus',
    ];
    private const SUFFIXES = [
        'Erlenhof', 'Mittelwil', 'Sonnmatt', 'Lindenegg', 'Buchenrain', 'Ahornbühl', 'Talwiese',
        'Seeblick', 'Felsenau', 'Eichholz', 'Tannenberg', 'Wiesental', 'Rebhalde', 'Mühlerain', 'Kirschgarten',
    ];

    /** 9 + 21 + 30 = 60 (#65). */
    private const PACKAGE_COUNTS = ['premium' => 9, 'standard' => 21, 'free' => 30];

    /**
     * The awards of the first venues of each package (#65); the package's other venues have
     * none. The same three for every package, because an award says nothing about the package.
     */
    private const AWARDS = [Award::BeliebteLocation, Award::Empfehlung, Award::Empfehlung];

    /** Venue i gets place (i * 13) % 60 of the 60 package places; 13 is coprime to 60, so the packages spread over the cantons. */
    private const PACKAGE_STRIDE = 13;
    /** Base seed of a venue's Art, Stil and Apéro RNG (#59); the venue's index is added. */
    private const KIND_SEED = 20261212;
    /** The RNG of the prices, packages and partners (#70), apart from the wedding terms' RNG. */
    private const PRICE_SEED = 20261213;
    /** The RNG of the #79 term groups, apart from every earlier RNG. */
    private const AUSSTATTUNG_SEED = 20261214;
    /**
     * The codes #79 and #90 added to older groups. The draws of #4–#70 skip them, so the demo venues keep
     * their terms; createAusstattung() hands them out.
     */
    private const AUSSTATTUNG_CODES = [
        'technology' => ['microphone'],
        'surroundings' => ['outdoor_apero'],
        'ceremony' => ['free_ceremony_outdoor'],
        'amenity' => ['dogs_allowed', 'wedding_suite', 'childcare', 'shuttle'],
        'dining' => ['drinks_flat_rate', 'lactose_free', 'organic', 'diabetic', 'no_pork', 'regional_seasonal', 'flying_dinner', 'midnight_snack', 'next_day_brunch'],
        'infrastructure' => ['own_kitchen'],
    ];
    /** The #79 groups the wedding-facts venues pick from, with the most picks of each. */
    private const AUSSTATTUNG_GROUPS = ['table_shape' => 2, 'rules' => 3, 'service' => 2];
    private const OFFER_TEXT = 'Im Winter 10 % Rabatt auf die Saalmiete.';
    /** CHF; one per Preisniveau (< 120, 120–200, > 200), cycled over the venues with prices. */
    private const MENU_PRICES = [85, 135, 220];
    /** A fictional, well-formed YouTube id (11 characters). */
    private const VIDEO_URL = 'https://www.youtube.com/watch?v=DemoVideo01';
    private const WEDDING_PACKAGES = [
        ['Apéro-Paket', PriceUnit::PerGuest, 'Prosecco, Orangensaft und drei Sorten Apéro-Häppchen.'],
        ['Hochzeitsmenü', PriceUnit::PerGuest, 'Vier-Gang-Menü mit Weinbegleitung und Kaffee.'],
        ['Saal exklusiv', PriceUnit::Flat, null],
    ];
    private const PARTNER_NAMES = ['Atelier Muster', 'Studio Beispiel', 'Werkstatt Demo', 'Team Fiktiv'];
    /** The own «Häufige Fragen» of one Standard venue, in position order. */
    public const array FAQ_ENTRIES = [
        ['Dürfen wir unseren Hund mitbringen?', 'Ja, Hunde sind im Garten und auf der Terrasse willkommen.'],
        ['Gibt es einen Raum für die Kinder?', "Ja, das Spielzimmer im ersten Stock.\nBetreuung vermitteln wir auf Anfrage."],
    ];

    private const CAPACITIES = [40, 60, 80, 100, 120, 150, 180, 200, 250, 300, 400, 500, 600, 800, 1000, 1200];
    private const ROOM_NAMES = ['Saal', 'Foyer', 'Gewölbekeller', 'Salon', 'Wintergarten'];
    private const DOCUMENT_TITLES = ['Preisliste', 'Bankettmappe'];
    private const ALT_PHRASES = [
        'Aussenansicht', 'Festsaal mit gedeckten Tischen', 'Garten im Sommer', 'Apéro auf der Terrasse',
        'Eingangsbereich', 'Blick in den Saal', 'Bankett bei Kerzenlicht', 'Lounge am Abend',
    ];
    private const AMBIENCES = [
        'Romantisch mit Seesicht', 'Rustikal im Grünen', 'Elegant und hell', 'Historisch mit Charme',
        'Ländlich mit Weitblick', 'Alpin und gemütlich', 'Urban und unkompliziert',
    ];

    /**
     * Venues in the owner's shape (#21): no address, a canton, a region text, or nothing. Each
     * is the third of its canton, so every canton keeps its two venues with a town. 52 is
     * Zürich's third; 53 is the Liechtenstein venue (#46), so Bern keeps its two venues with a
     * town.
     */
    private const CANTON_ONLY = [52, self::LIECHTENSTEIN];
    /** Canton only, no town, like the Liechtenstein venues of the owner's export (#46). */
    private const LIECHTENSTEIN = 53;
    /** Its phone, so the reveal shows the `+423` format in dev. */
    private const LIECHTENSTEIN_PHONE = '+4232345678';
    private const REGION_ONLY = 54;
    private const NO_PLACE = 55;
    private const REGION_TEXT = 'Schweizweit';

    private const CUSTOM_KINDS = ['Alphütte mit Melkstube', 'Ehemalige Seilbahnstation'];
    private const LANGUAGES_OTHER = 'Spanisch und Portugiesisch';
    private const TEAM_NOTE = "Bitte ruft vor 10 Uhr an, danach sind wir in der Küche.\nDie neuen Fotos vom Saal folgen im Frühling.";

    public function __construct(
        private readonly VenueRepository $venues,
        private readonly TaxonomyTermRepository $terms,
        private readonly TownRepository $towns,
        private readonly DemoMedia $media,
    ) {
    }

    public function build(): void
    {
        if ($this->venues->count([]) > 0) {
            return;
        }
        if (0 === $this->towns->count([])) {
            throw new \LogicException('DemoStory needs towns: run "bin/console app:geo:import-towns" first (make seed does).');
        }

        $faker = faker();
        $faker->seed(20261030);
        $slugger = new AsciiSlugger('de');
        $terms = [];
        foreach (TermGroup::cases() as $group) {
            $terms[$group->value] = $this->terms->byGroup($group);
        }
        $olderTerms = [];
        foreach ($terms as $group => $groupTerms) {
            $added = self::AUSSTATTUNG_CODES[$group] ?? [];
            $olderTerms[$group] = array_values(array_filter($groupTerms, static fn (TaxonomyTerm $term): bool => !\in_array($term->code(), $added, true)));
        }
        $created = [];
        $packages = [];
        foreach (self::PACKAGE_COUNTS as $package => $count) {
            for ($slot = 0; $slot < $count; ++$slot) {
                $packages[] = [Package::from($package), self::AWARDS[$slot] ?? null];
            }
        }

        for ($i = 0; $i < self::VENUES; ++$i) {
            // The rotation covers the 26 cantons only; Liechtenstein gets venue 53 alone.
            $canton = self::LIECHTENSTEIN === $i ? Canton::LI : Canton::cases()[$i % 26];
            $towns = $this->towns->findBy(['canton' => $canton->value], ['population' => 'DESC', 'name' => 'ASC'], 3);
            $town = $towns[intdiv($i, 26)] ?? $towns[0] ?? throw new \LogicException(\sprintf('No town in canton %s.', $canton->value));
            $name = self::PREFIXES[$i % 12].' '.self::SUFFIXES[$i % 15];
            [$package, $award] = $packages[($i * self::PACKAGE_STRIDE) % self::VENUES];

            $created[$i] = [$name, ...flush_after(fn (): array => $this->createVenue($faker, $i, $name, $slugger->slug($name)->lower()->toString(), $package, $award, $town, $olderTerms))];
        }

        // After the loop: the photo factories' defaults draw from the shared faker, which must
        // not shift the venue data. The venue numbers exist now (identity, set on flush).
        foreach ($created as $i => [$name, $venue, $rooms, $documents]) {
            flush_after(fn () => $this->createMedia($i, $name, $venue, $rooms, $documents));
        }

        $amenities = flush_after(fn (): array => $this->createWeddingFacts($created, $olderTerms));
        flush_after(fn () => $this->createAusstattung($created, $terms));
        flush_after(fn () => $this->createFormCleanup($created, $terms['amenity'], $amenities));
        flush_after(fn () => $this->createFaqEntries($created));
        flush_after(fn () => $this->createContactExtras($created));
    }

    /**
     * The #96 fields (see the class docblock). After createMedia(), whose resetVenue() would delete the files of
     * the hosts' photo.
     *
     * @param array<int, array{string, Venue, list<Room>, list<VenueDocument>, VenueTranslation}> $created by index
     */
    private function createContactExtras(array $created): void
    {
        foreach ($created as $i => [, $venue, , , $translation]) {
            if (null !== $venue->contactPerson()) {
                $venue->changeContactSalutation(match ($i % 4) {
                    1 => ContactSalutation::Mr,
                    2 => ContactSalutation::Ms,
                    default => null,
                });
            }
            if (4 === $i % 6) {
                $venue->changeTeamNote(self::TEAM_NOTE);
            }
            if (VenueKind::Special === $venue->mainKind() && 2 === $i % 4) {
                $translation->changeCustomKind(self::CUSTOM_KINDS[intdiv($i, 4) % \count(self::CUSTOM_KINDS)]);
            }
            if (2 === $i % 8) {
                $translation->changeLanguagesOther(self::LANGUAGES_OTHER);
            }
            if (4 === $i % 5) {
                [$image, $directory] = $this->media->hosts();
                $photoId = EntityId::generate();
                $venue->changeHostsPhoto($photoId, $image, DemoMedia::HOSTS_ORIGINAL);
                $this->media->publishPhoto($image, $directory, $venue->number(), $photoId);
            }
        }
    }

    /**
     * The two FAQ_ENTRIES on the first Standard venue with wedding facts (even index), so its page shows
     * them after the generated questions (see the class docblock).
     *
     * @param array<int, array{string, Venue, list<Room>, list<VenueDocument>, VenueTranslation}> $created
     */
    private function createFaqEntries(array $created): void
    {
        foreach ($created as $i => [, $venue]) {
            if (0 === $i % 2 && Package::Standard === $venue->package()) {
                foreach (self::FAQ_ENTRIES as $index => [$question, $answer]) {
                    save(new VenueFaqEntry($venue, $index + 1, $question, $answer));
                }

                return;
            }
        }
    }

    /**
     * @param array<string, list<TaxonomyTerm>> $terms
     *
     * @return array{Venue, list<Room>, list<VenueDocument>, VenueTranslation}
     */
    private function createVenue(Generator $faker, int $i, string $name, string $slug, Package $package, ?Award $award, Town $town, array $terms): array
    {
        $capacityMax = (int) $faker->randomElement(self::CAPACITIES);
        // Art, Stil and Apéro draw from this RNG alone, never from faker (see the class docblock).
        $random = new Randomizer(new Mt19937(self::KIND_SEED + $i));
        $mainKind = VenueKind::cases()[$random->getInt(0, \count(VenueKind::cases()) - 1)];
        $factory = VenueFactory::new()->mainKind($mainKind)->package($package)->award($award);
        if (0 !== $i % 4) {
            $factory = $factory->withContact();
        }
        if (self::LIECHTENSTEIN === $i) {
            // After withContact(), whose faker draws stay, so every other venue keeps its data.
            $factory = $factory->afterInstantiate(static fn (Venue $venue) => $venue->changeContact(
                self::LIECHTENSTEIN_PHONE,
                $venue->inquiryEmail(),
                null === $venue->website() ? null : str_replace('.example.ch', '.example.li', $venue->website()),
                $venue->contactPerson(),
            ));
        }
        if (0 !== $i % 3) {
            $factory = $factory->withDistances();
        }
        $hasAddress = !\in_array($i, [...self::CANTON_ONLY, self::REGION_ONLY, self::NO_PLACE], true);
        if (!$hasAddress) {
            $factory = $factory->withoutLocation(\in_array($i, self::CANTON_ONLY, true) ? $town->canton() : null);
        }
        $attributes = [
            'name' => $name,
            'capacityMax' => $capacityMax,
            'capacityMin' => $faker->boolean(35) ? null : $faker->numberBetween(10, intdiv($capacityMax, 2)),
            'town' => $town,
            // Drawn for every venue, so faker's sequence and the other venues stay as they were.
            'street' => $faker->streetAddress(),
        ];
        $venue = $factory->create($hasAddress ? $attributes : array_diff_key($attributes, ['town' => true, 'street' => true]));

        $translation = VenueTranslationFactory::createOne([
            'venue' => $venue,
            'locale' => 'de',
            'slug' => $slug,
            'summary' => self::text($faker, 150),
            'description' => 0 === $i % 2 ? self::text($faker, 900) : null,
            'metaDescription' => self::text($faker, 150),
            'parkingText' => $faker->boolean() ? self::text($faker, 200) : null,
        ]);
        if (self::REGION_ONLY === $i) {
            $translation->changeRegion(self::REGION_TEXT);
        }

        $rooms = $this->createRooms($faker, $venue, $capacityMax);
        $this->assignTerms($faker, $random, $venue, $mainKind, $terms);

        $documents = [];
        for ($position = 1, $count = $faker->numberBetween(0, 2); $position <= $count; ++$position) {
            // The fictional size of #4 is still drawn (and discarded), so faker's sequence stays #4's.
            $faker->numberBetween(40_000, 2_500_000);
            $path = \sprintf('demo/%s/%d.pdf', $slug, $position);
            $documents[] = VenueDocumentTranslationFactory::createOne([
                'document' => VenueDocumentFactory::new([
                    'venue' => $venue,
                    'position' => $position,
                    'path' => $path,
                    'sizeBytes' => $this->media->writePdf($path, self::DOCUMENT_TITLES[$position - 1].' '.$name),
                ]),
                'locale' => 'de',
                'title' => self::DOCUMENT_TITLES[$position - 1],
            ])->document();
        }

        return [$venue, $rooms, $documents, $translation];
    }

    /**
     * The owner facts of the even-index venues (see the class docblock). All fictional.
     *
     * @param array<int, array{string, Venue, list<Room>, list<VenueDocument>, VenueTranslation}> $created by index
     * @param array<string, list<TaxonomyTerm>>                                                   $terms
     *
     * @return array<int, list<string>> the amenity codes each venue got, by index
     */
    private function createWeddingFacts(array $created, array $terms): array
    {
        $amenities = [];
        foreach ($created as $i => [, $venue, , , $translation]) {
            if (0 !== $i % 2) {
                continue;
            }
            $random = new Randomizer(new Mt19937(20261030 + $i));
            $step = intdiv($i, 2);

            $venue->changePriceLevel(PriceLevel::cases()[$step % 3]);
            $this->createPrices(new Randomizer(new Mt19937(self::PRICE_SEED + $i)), $i, $step, $venue, $translation);
            if (0 !== $step % 5) {
                $venue->changeStandingCapacity($venue->capacityMax());
            }
            match ($step % 4) {
                1 => $venue->describePartyRules(PartyAllowed::Yes, false, null, null),
                2 => $venue->describePartyRules(PartyAllowed::Limited, true, new \DateTimeImmutable('1970-01-01 02:00:00'), 0 === $step % 3),
                3 => $venue->describePartyRules(PartyAllowed::No, true, null, 3 === $step % 8 ? true : null),
                default => null,
            };
            if (0 === $step % 3) {
                $venue->changeInstagram('https://www.instagram.com/demo_location_'.$i);
            }
            $translation->describeWedding(
                self::AMBIENCES[$step % \count(self::AMBIENCES)],
                2 === $step % 4 ? 'Ab Mitternacht nur noch Musik in Zimmerlautstärke.' : null,
            );

            $amenities[$i] = [];
            // Usage is a single choice (#83): exactly one per venue.
            foreach ([TermGroup::Ceremony, TermGroup::Amenity, TermGroup::Dining, TermGroup::Usage, TermGroup::Language] as $group) {
                $count = TermGroup::Usage === $group ? 1 : $random->getInt(0, 3);
                if (0 === $count) {
                    continue;
                }
                $groupTerms = $terms[$group->value];
                \assert([] !== $groupTerms);
                foreach ($random->pickArrayKeys($groupTerms, $count) as $key) {
                    VenueTermFactory::createOne(['venue' => $venue, 'term' => $groupTerms[$key], 'isMain' => false]);
                    if (TermGroup::Amenity === $group) {
                        $amenities[$i][] = $groupTerms[$key]->code();
                    }
                }
            }
        }

        return $amenities;
    }

    /**
     * The #83 fields of the wedding-facts venues (see the class docblock), index-based, no draw. A number adds its
     * tick when the venue lacks it, as ChangeVenueWeddingFactsHandler does.
     *
     * @param array<int, array{string, Venue, list<Room>, list<VenueDocument>, VenueTranslation}> $created   by index
     * @param list<TaxonomyTerm>                                                                  $amenity   the amenity vocabulary
     * @param array<int, list<string>>                                                            $amenities the amenity codes each venue got
     */
    private function createFormCleanup(array $created, array $amenity, array $amenities): void
    {
        $byCode = [];
        foreach ($amenity as $term) {
            $byCode[$term->code()] = $term;
        }
        foreach ($amenities as $i => $codes) {
            $venue = $created[$i][1];
            $step = intdiv($i, 2);
            $ticks = [];

            // Every catering value on six venues, unknown on the other six.
            $catering = $step % 5 < 4 ? Catering::cases()[$step % 5] : null;
            $corkage = null;
            if (null !== $catering && $catering->allowsOwnCaterer() && 0 === $step % 2) {
                $corkage = (10 + $step) * 100;
                $ticks[] = 'corkage';
            }
            $venue->describeCatering($catering, $corkage);
            if (1 === $step % 6) {
                $venue->changeOvernightRooms(4 + $step);
                $ticks[] = 'overnight';
            }
            if (3 === $step % 4) {
                $venue->describeParking(20 + 5 * $step, 3 === $step % 8);
                $ticks[] = 'parking';
            }

            foreach (array_diff($ticks, $codes) as $code) {
                VenueTermFactory::createOne(['venue' => $venue, 'term' => $byCode[$code] ?? throw new \LogicException(\sprintf('No term amenity.%s: run the migrations.', $code)), 'isMain' => false]);
            }
        }
    }

    /**
     * The #79 fields (see the class docblock). The curfew extension and the external caterer fee are set where the
     * curfew and the prices are, in createWeddingFacts() and createPrices().
     *
     * @param array<int, array{string, Venue, list<Room>, list<VenueDocument>, VenueTranslation}> $created by index
     * @param array<string, list<TaxonomyTerm>>                                                   $terms   the whole vocabulary
     */
    private function createAusstattung(array $created, array $terms): void
    {
        $byCode = [];
        foreach (self::AUSSTATTUNG_CODES as $group => $codes) {
            foreach ($terms[$group] as $term) {
                if (\in_array($term->code(), $codes, true)) {
                    $byCode[$group.'.'.$term->code()] = $term;
                }
            }
        }
        $add = static fn (Venue $venue, string $key) => VenueTermFactory::createOne(['venue' => $venue, 'term' => $byCode[$key] ?? throw new \LogicException(\sprintf('No term %s: run the migrations.', $key)), 'isMain' => false]);

        foreach ($created as $i => [$name, $venue, , , $translation]) {
            if (0 === $i % 5) {
                $add($venue, 'technology.microphone');
            }
            if (3 === $i % 7) {
                $add($venue, 'surroundings.outdoor_apero');
            }
            $min = $venue->capacityMin();
            if (0 === $i % 3 && null !== $min) {
                $max = $venue->capacityMax();
                $quarter = intdiv($max - $min, 4);
                $venue->changeCapacity($max, $min, $min + $quarter, $max - $quarter);
            }
            if (0 !== $i % 2) {
                continue;
            }
            $random = new Randomizer(new Mt19937(self::AUSSTATTUNG_SEED + $i));
            $step = intdiv($i, 2);

            foreach (self::AUSSTATTUNG_GROUPS as $group => $most) {
                foreach (self::pick($random, $terms[$group], $random->getInt(0, $most)) as $term) {
                    VenueTermFactory::createOne(['venue' => $venue, 'term' => $term, 'isMain' => false]);
                }
            }
            foreach ([
                'amenity.dogs_allowed' => 0 === $step % 3,
                'ceremony.free_ceremony_outdoor' => 1 === $step % 4,
                'amenity.wedding_suite' => 2 === $step % 5,
                'amenity.childcare' => 3 === $step % 6,
                'amenity.shuttle' => 4 === $step % 7,
                'dining.drinks_flat_rate' => 1 === $step % 3,
                'dining.lactose_free' => 0 === $step % 4,
                'dining.organic' => 1 === $step % 5,
                'dining.diabetic' => 0 === $step % 8,
                'dining.no_pork' => 4 === $step % 8,
                'dining.regional_seasonal' => 0 === $step % 3,
                'dining.flying_dinner' => 1 === $step % 6,
                'dining.midnight_snack' => 0 === $step % 5,
                'dining.next_day_brunch' => 1 === $step % 7,
                'infrastructure.own_kitchen' => 0 === $step % 3,
            ] as $key => $has) {
                if ($has) {
                    $add($venue, $key);
                }
            }

            if (0 === $step % 3) {
                $place = trim(($venue->zip() ?? '').' '.($venue->town()?->name() ?? ''));
                $venue->changeBilling($name.' AG', implode("\n", array_filter([$name.' AG', 'Postfach '.(1000 + $i), $place], static fn (string $line): bool => '' !== $line)));
            }
            if (2 === $step % 4) {
                $venue->describeOvernight(\sprintf('%.1f', 0.5 + $step / 10));
            }
            // Paid venues only, as a package would show it (D12): open-ended, a fixed end, and one long over.
            if ($venue->package()->isPaid() && 0 === $step % 2) {
                [$from, $until] = match ($step % 6) {
                    0 => ['2026-11-01', null],
                    2 => [null, '2030-03-31'],
                    default => ['2026-01-01', '2026-02-28'],
                };
                $venue->changeOfferPeriod(
                    null === $from ? null : new \DateTimeImmutable($from),
                    null === $until ? null : new \DateTimeImmutable($until),
                );
                $translation->describeOffer(self::OFFER_TEXT);
            }
        }
    }

    /**
     * Prices, Hochzeitspakete, partners, answers and the video of one wedding-facts venue (#70, see the class
     * docblock). The menu price of the n-th venue with prices is MENU_PRICES[n % 3].
     */
    private function createPrices(Randomizer $random, int $i, int $step, Venue $venue, VenueTranslation $translation): void
    {
        if (0 === $step % 2) {
            $translation->answerQuestions(
                'Der Blick über das Tal, vom Apéro bis zum letzten Tanz.',
                0 === $step % 4 ? 'Die Allee im Park, kurz vor Sonnenuntergang.' : null,
                'Früh reservieren: die Sommersamstage sind schnell vergeben.',
            );
        }
        if (Package::Premium === $venue->package()) {
            $venue->changeVideo(VideoLink::fromInput(self::VIDEO_URL));
        }
        if (2 === $step % 3) {
            return; // keeps the hand-set level
        }

        $menu = self::MENU_PRICES[($step - intdiv($step, 3)) % 3];
        $rentFrom = $random->getInt(8, 30) * 100;
        $venue->changePrices(
            $rentFrom * 100,
            0 === $step % 4 ? null : ($rentFrom + $random->getInt(5, 40) * 100) * 100,
            $menu * 100,
            1 === $step % 3 ? $random->getInt(5, 20) * 1000 * 100 : null,
            PriceLevel::cases()[$step % 3],
            0 === $step % 2 ? (3 + $step % 5) * 100 * 100 : null, // #79, no draw
        );

        for ($position = 1, $count = $random->getInt(0, 3); $position <= $count; ++$position) {
            [$title, $unit, $content] = self::WEDDING_PACKAGES[$position - 1];
            $francs = PriceUnit::PerGuest === $unit ? $random->getInt(9, 36) * 5 : $random->getInt(15, 90) * 100;
            save(new VenueWeddingPackage($venue, $position, $title, $francs * 100, $unit, $content, PriceUnit::PerGuest === $unit ? $random->getInt(2, 8) * 10 : null));
        }
        $categories = $random->shuffleArray(PartnerCategory::cases());
        for ($position = 1, $count = $random->getInt(0, 4); $position <= $count; ++$position) {
            save(new VenuePartner(
                $venue,
                $position,
                $categories[$position - 1],
                self::PARTNER_NAMES[$position - 1],
                0 === $position % 2 ? null : \sprintf('https://partner-%d-%d.example.ch', $i, $position),
            ));
        }
    }

    /**
     * Publishes the venue's PDFs and gives it its photos (see the class docblock).
     *
     * @param list<Room>          $rooms
     * @param list<VenueDocument> $documents
     */
    private function createMedia(int $i, string $name, Venue $venue, array $rooms, array $documents): void
    {
        $number = $venue->number();
        $this->media->resetVenue($number);
        foreach ($documents as $document) {
            $this->media->publishDocument($document->path(), $number, $document->id());
        }

        $random = new Randomizer(new Mt19937(20261030 + $i));
        $originals = array_fill(1, DemoMedia::ORIGINALS, true);
        $gallery = $random->shuffleArray($random->pickArrayKeys($originals, 0 === $i % 10 ? 8 : $random->getInt(3, 8)));
        foreach ($gallery as $index => $original) {
            $this->createPhoto($random, $name, $venue, null, $index + 1, (int) $original, $number);
        }
        if (0 === $i % 3) {
            foreach ($random->pickArrayKeys($originals, $random->getInt(1, 2)) as $index => $original) {
                $this->createPhoto($random, $name, $venue, $rooms[0], $index + 1, (int) $original, $number);
            }
        }
    }

    private function createPhoto(Randomizer $random, string $name, Venue $venue, ?Room $room, int $position, int $original, int $number): void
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

        if (1 === $position % 2) {
            VenuePhotoTranslationFactory::createOne([
                'photo' => $photo,
                'locale' => 'de',
                'alt' => self::ALT_PHRASES[$random->getInt(0, \count(self::ALT_PHRASES) - 1)].', '.$name,
            ]);
        }
    }

    /**
     * 1–5 rooms, each with a banquet range; the first one's maximum is the venue's full capacity.
     * Some have an apéro maximum (never a minimum, #83) and daylight. The room facts on the venue
     * are computed from them.
     *
     * @return list<Room>
     */
    private function createRooms(Generator $faker, Venue $venue, int $capacityMax): array
    {
        $rooms = [];
        $count = $faker->numberBetween(1, 5);
        $largest = 0;
        for ($position = 1; $position <= $count; ++$position) {
            $roomMax = 1 === $position ? $capacityMax : $faker->numberBetween(max(10, intdiv($capacityMax, 5)), $capacityMax);
            $factory = RoomFactory::new()->withSeating(Seating::Banquet, $faker->boolean() ? null : $faker->numberBetween(1, intdiv($roomMax, 2)), $roomMax);
            if ($faker->boolean(60)) {
                $factory = $factory->withSeating(Seating::Apero, null, $faker->numberBetween($roomMax, intdiv($roomMax * 3, 2)));
            }

            $room = $factory->create([
                'venue' => $venue,
                'position' => $position,
                'areaM2' => $faker->numberBetween($roomMax, $roomMax * 2),
                'daylight' => $faker->randomElement([true, true, false, null]),
            ]);
            $rooms[] = $room;
            RoomTranslationFactory::createOne(['room' => $room, 'locale' => 'de', 'name' => self::ROOM_NAMES[$position - 1], 'description' => $faker->boolean() ? self::text($faker, 300) : null]);
            $largest = max($largest, (int) $room->areaM2());
        }

        $venue->summariseRooms($count, $largest);

        return $rooms;
    }

    /**
     * 1–2 settings (the first is the main one) and 0–4 terms (at most the group's) of
     * infrastructure, technology and surroundings, from faker. 0–3 weitere Arten without the Haupt-Art, 0–2 Stile
     * and the Apéro-Location flag (one in four), from the venue's own RNG.
     *
     * @param array<string, list<TaxonomyTerm>> $terms
     */
    private function assignTerms(Generator $faker, Randomizer $random, Venue $venue, VenueKind $mainKind, array $terms): void
    {
        $picks = [
            'setting' => $faker->randomElements($terms['setting'], $faker->numberBetween(1, 2)),
        ];
        foreach (['infrastructure', 'technology', 'surroundings'] as $group) {
            // #83 left some groups with fewer than four codes (before the #79 ones).
            $picks[$group] = $faker->randomElements($terms[$group], $faker->numberBetween(0, min(4, \count($terms[$group]))));
        }

        $furtherKinds = array_values(array_filter($terms['kind'], static fn (TaxonomyTerm $term): bool => $term->code() !== $mainKind->value));
        $picks['kind'] = self::pick($random, $furtherKinds, $random->getInt(0, 3));
        $picks['style'] = self::pick($random, $terms['style'], $random->getInt(0, 2));
        if (0 === $random->getInt(0, 3)) {
            $venue->changeAperoLocation(true);
        }

        foreach ($picks as $group => $groupTerms) {
            foreach (array_values($groupTerms) as $index => $term) {
                VenueTermFactory::createOne([
                    'venue' => $venue,
                    'term' => $term,
                    'isMain' => 0 === $index && 'setting' === $group,
                ]);
            }
        }
    }

    /**
     * @param list<TaxonomyTerm> $terms
     *
     * @return list<TaxonomyTerm> $count of them, in vocabulary order
     */
    private static function pick(Randomizer $random, array $terms, int $count): array
    {
        if ($count < 1 || [] === $terms) {
            return [];
        }

        return array_map(static fn (int $key): TaxonomyTerm => $terms[$key], $random->pickArrayKeys($terms, $count));
    }

    /**
     * Faker's German text corpus is old High German; Swiss German writes "ss" for "ß".
     */
    private static function text(Generator $faker, int $maxChars): string
    {
        return str_replace('ß', 'ss', $faker->realText($maxChars));
    }
}
