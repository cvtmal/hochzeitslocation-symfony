<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Geo\Repository\TownRepository;
use App\Media\MediaPaths;
use App\Media\ValueObject\ImageFormat;
use App\Media\ValueObject\ImageVariants;
use App\Story\DemoMedia;
use App\Story\DemoStory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Repository\TaxonomyTermRepository;
use App\Venues\Repository\VenueRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * DemoStory against the real towns: under 60 s (with DemoMedia's variant cache warm), the
 * promised spread, photos and PDFs on disk, idempotent. Each test runs in a rolled-back
 * transaction, so app_test keeps no venues; the test public dir is removed afterwards.
 */
final class DemoStoryTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private EntityManagerInterface $em;
    private Connection $connection;
    private MediaPaths $paths;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        $this->paths = $paths;
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        MediaFiles::removeDirectory($this->paths->publicDirectory());
        parent::tearDown();
    }

    public function test_loads_sixty_venues_with_the_promised_spread_in_under_sixty_seconds(): void
    {
        self::assertSame(0, $this->rows('SELECT count(*) FROM venues'));
        // The cold run renders the 30 originals' variants once (measured in make seed); the budget is for a warm cache.
        $this->media()->warm();

        $start = hrtime(true);
        $this->story()->build();
        $seconds = (hrtime(true) - $start) / 1e9;

        self::assertLessThan(60.0, $seconds);
        self::assertSame(DemoStory::VENUES, $this->rows('SELECT count(*) FROM venues'));
        self::assertSame(27, $this->rows('SELECT count(DISTINCT canton_code) FROM venues'));
        // #46: one Liechtenstein venue, canton only like the owner's export.
        self::assertSame(1, $this->rows("SELECT count(*) FROM venues WHERE canton_code = 'li'"));
        self::assertSame(1, $this->rows("SELECT count(*) FROM venues WHERE canton_code = 'li' AND town_id IS NULL"));
        self::assertSame(1, $this->rows("SELECT count(*) FROM venues WHERE canton_code = 'li' AND phone LIKE '+423%'"));
        self::assertSame(1, $this->rows("SELECT count(*) FROM venues WHERE phone LIKE '+423%'"));
        self::assertSame(4, $this->rows('SELECT count(*) FROM venues WHERE town_id IS NULL'));
        self::assertSame(2, $this->rows('SELECT count(*) FROM venues WHERE town_id IS NULL AND canton_code IS NOT NULL'));
        self::assertSame(0, $this->rows('SELECT count(*) FROM venues WHERE town_id IS NULL AND (zip IS NOT NULL OR street IS NOT NULL OR lat IS NOT NULL)'));
        self::assertSame(1, $this->rows('SELECT count(*) FROM venue_translations WHERE region IS NOT NULL'));
        // #65: 9 Premium, 21 Standard, 30 Gratis; in each package some venues have an award and some have none.
        self::assertSame(
            ['premium' => 9, 'standard' => 21, 'free' => 30],
            array_map('intval', $this->connection->fetchAllKeyValue('SELECT package, count(*) FROM venues GROUP BY package ORDER BY min(package_rank)')),
        );
        self::assertSame(
            ['premium' => 3, 'standard' => 3, 'free' => 3],
            array_map('intval', $this->connection->fetchAllKeyValue('SELECT package, count(award) FROM venues GROUP BY package ORDER BY min(package_rank)')),
        );
        self::assertSame(
            ['beliebte_location' => 3, 'empfehlung' => 6],
            array_map('intval', $this->connection->fetchAllKeyValue('SELECT award, count(*) FROM venues WHERE award IS NOT NULL GROUP BY award ORDER BY award')),
        );
        self::assertSame(DemoStory::VENUES, $this->rows("SELECT count(DISTINCT slug) FROM venue_translations WHERE locale = 'de'"));
        self::assertSame(DemoStory::VENUES, $this->rows('SELECT count(DISTINCT name) FROM venues'));
        self::assertSame(0, $this->rows("SELECT count(*) FROM venue_translations WHERE summary LIKE '%ß%' OR description LIKE '%ß%'"));
        // #83: the summary is at most 160 characters.
        self::assertSame(0, $this->rows('SELECT count(*) FROM venue_translations WHERE char_length(summary) > 160'));

        $perVenue = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT v.room_count,
                (SELECT count(*) FROM rooms r WHERE r.venue_id = v.id) AS rooms,
                (SELECT count(*) FROM venue_documents d WHERE d.venue_id = v.id) AS documents,
                v.main_kind,
                (SELECT count(*) FROM venue_terms t WHERE t.venue_id = v.id AND t.term_group = 'kind') AS kinds,
                (SELECT count(*) FROM venue_terms t WHERE t.venue_id = v.id AND t.term_group = 'kind' AND t.term_code = v.main_kind) AS main_kind_among_kinds,
                (SELECT count(*) FROM venue_terms t WHERE t.venue_id = v.id AND t.term_group = 'style') AS styles,
                (SELECT count(*) FROM venue_terms t WHERE t.venue_id = v.id AND t.term_group = 'setting' AND t.is_main) AS main_settings,
                (SELECT max(r.capacity_banquet_max) FROM rooms r WHERE r.venue_id = v.id) AS largest_room_capacity,
                (SELECT count(*) FROM rooms r WHERE r.venue_id = v.id AND r.capacity_banquet_max IS NULL) AS rooms_without_banquet,
                v.capacity_max
            FROM venues v
            SQL);
        foreach ($perVenue as $venue) {
            self::assertSame((int) $venue['rooms'], (int) $venue['room_count']);
            self::assertGreaterThanOrEqual(1, (int) $venue['rooms']);
            self::assertLessThanOrEqual(5, (int) $venue['rooms']);
            self::assertLessThanOrEqual(2, (int) $venue['documents']);
            self::assertNotNull($venue['main_kind']);
            self::assertLessThanOrEqual(3, (int) $venue['kinds']);
            self::assertSame(0, (int) $venue['main_kind_among_kinds']);
            self::assertLessThanOrEqual(2, (int) $venue['styles']);
            self::assertSame(1, (int) $venue['main_settings']);
            self::assertSame(0, (int) $venue['rooms_without_banquet']);
            self::assertSame((int) $venue['capacity_max'], (int) $venue['largest_room_capacity']);
        }

        // #59: no venue carries a building any more; Art, Stil and Apéro are spread, not constant.
        self::assertSame(0, $this->rows("SELECT count(*) FROM venue_terms WHERE term_group = 'building'"));
        self::assertSame(0, $this->rows("SELECT count(*) FROM venue_terms WHERE is_main AND term_group <> 'setting'"));
        self::assertGreaterThan(0, $this->rows("SELECT count(*) FROM venue_terms WHERE term_group = 'kind'"));
        self::assertGreaterThan(0, $this->rows("SELECT count(*) FROM venue_terms WHERE term_group = 'style'"));
        self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM venues WHERE apero_location'));
        self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM venues WHERE NOT apero_location'));

        // Own FAQ entries: one Standard venue has the two questions of FAQ_ENTRIES, in position order.
        self::assertSame(
            array_map(static fn (array $entry): array => ['package' => 'standard', 'question' => $entry[0], 'answer' => $entry[1]], DemoStory::FAQ_ENTRIES),
            $this->connection->fetchAllAssociative('SELECT v.package, f.question, f.answer FROM venue_faq_entries f JOIN venues v ON v.id = f.venue_id ORDER BY f.position'),
        );
        self::assertSame(1, $this->rows('SELECT count(DISTINCT venue_id) FROM venue_faq_entries'));

        $this->assertWeddingFacts();
        $this->assertPhotos();
        $this->assertDocuments();
        $this->assertContactExtras();

        $this->story()->build();
        self::assertSame(DemoStory::VENUES, $this->rows('SELECT count(*) FROM venues'));
    }

    public function test_refuses_to_load_without_towns(): void
    {
        $this->connection->executeStatement('DELETE FROM towns');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('app:geo:import-towns');

        $this->story()->build();
    }

    private function assertWeddingFacts(): void
    {
        self::assertSame(30, $this->rows('SELECT count(*) FROM venues WHERE price_level IS NOT NULL'));
        self::assertSame(0, $this->rows(<<<'SQL'
            SELECT count(*) FROM venues v
            JOIN venue_translations t ON t.venue_id = v.id
            WHERE v.price_level IS NULL AND (
                v.capacity_standing IS NOT NULL OR v.party IS NOT NULL
                OR v.has_curfew IS NOT NULL OR v.curfew_at IS NOT NULL OR v.instagram IS NOT NULL
                OR v.catering IS NOT NULL OR v.corkage_rappen IS NOT NULL OR v.overnight_rooms IS NOT NULL
                OR v.parking_spaces IS NOT NULL OR v.parking_free IS NOT NULL
                OR t.ambience IS NOT NULL OR t.party_note IS NOT NULL
                OR EXISTS (SELECT 1 FROM venue_terms vt WHERE vt.venue_id = v.id AND vt.term_group IN ('ceremony', 'amenity', 'dining', 'usage', 'language'))
            )
            SQL));
        // #83: usage is a single choice, and every wedding-facts venue has one.
        self::assertSame(30, $this->rows("SELECT count(*) FROM venue_terms WHERE term_group = 'usage'"));
        self::assertSame(30, $this->rows("SELECT count(DISTINCT venue_id) FROM venue_terms WHERE term_group = 'usage'"));
        self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM venues WHERE has_curfew IS FALSE'));
        self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM venues WHERE has_curfew AND curfew_at IS NOT NULL'));
        self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM venues WHERE has_curfew AND curfew_at IS NULL'));
        self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM venues WHERE price_level IS NOT NULL AND has_curfew IS NULL'));

        // #79: the filtered codes on some venues but not all, every new scalar on some.
        foreach (["term_group = 'amenity' AND term_code = 'dogs_allowed'", "term_group = 'ceremony' AND term_code = 'free_ceremony_outdoor'", "term_group IN ('table_shape', 'rules', 'service')"] as $term) {
            $venues = $this->rows('SELECT count(DISTINCT venue_id) FROM venue_terms WHERE '.$term);
            self::assertGreaterThan(0, $venues, $term);
            self::assertLessThan(DemoStory::VENUES, $venues, $term);
        }
        foreach (['legal_name IS NOT NULL AND billing_address IS NOT NULL', 'external_caterer_fee_rappen IS NOT NULL', 'hotel_nearby_km IS NOT NULL', 'curfew_extendable', 'curfew_extendable IS FALSE', "package <> 'free' AND offer_until < CURRENT_DATE", "package <> 'free' AND (offer_until IS NULL OR offer_until >= CURRENT_DATE) AND (offer_from IS NOT NULL OR offer_until IS NOT NULL)"] as $field) {
            self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM venues WHERE '.$field), $field);
        }
        self::assertSame(0, $this->rows("SELECT count(*) FROM venues WHERE package = 'free' AND (offer_from IS NOT NULL OR offer_until IS NOT NULL)"));

        // #90: an ideal range on some published venues, each new code on some venues but not all.
        self::assertGreaterThan(0, $this->rows("SELECT count(*) FROM venues WHERE status = 'published' AND capacity_ideal_min IS NOT NULL"));
        foreach ([...array_keys(DetailVenues::FOOD_LABELS), 'own_kitchen'] as $code) {
            $venues = $this->rows(\sprintf("SELECT count(DISTINCT venue_id) FROM venue_terms WHERE term_code = '%s'", $code));
            self::assertGreaterThan(0, $venues, $code);
            self::assertLessThan(DemoStory::VENUES, $venues, $code);
        }

        // #83: every catering value, a corkage, overnight rooms, parking spaces free and not on some venues; a number
        // goes with its tick, as the wedding card's tick rule; room daylight in all three states.
        self::assertSame(
            ['in_house' => 6, 'in_house_or_own' => 6, 'own_only' => 6, 'fixed_partner' => 6],
            array_map('intval', $this->connection->fetchAllKeyValue("SELECT catering, count(*) FROM venues WHERE catering IS NOT NULL GROUP BY catering ORDER BY array_position(ARRAY['in_house', 'in_house_or_own', 'own_only', 'fixed_partner'], catering::text)")),
        );
        foreach (['corkage_rappen IS NOT NULL' => 'corkage', 'overnight_rooms IS NOT NULL' => 'overnight', 'parking_spaces IS NOT NULL' => 'parking', 'parking_free' => 'parking', 'parking_free IS FALSE' => 'parking'] as $field => $tick) {
            self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM venues WHERE '.$field), $field);
            self::assertSame(0, $this->rows(\sprintf(
                "SELECT count(*) FROM venues v WHERE %s AND NOT EXISTS (SELECT 1 FROM venue_terms t WHERE t.venue_id = v.id AND t.term_group = 'amenity' AND t.term_code = '%s')",
                $field,
                $tick,
            )), $field);
        }
        self::assertSame(0, $this->rows("SELECT count(*) FROM venues WHERE corkage_rappen IS NOT NULL AND catering NOT IN ('in_house_or_own', 'own_only')"));
        foreach (['daylight', 'daylight IS FALSE', 'daylight IS NULL', 'capacity_apero_max IS NOT NULL', 'capacity_apero_max IS NULL'] as $field) {
            self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM rooms WHERE '.$field), $field);
        }
    }

    private function assertPhotos(): void
    {
        $gallery = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT count(p.id) FROM venues v LEFT JOIN venue_photos p ON p.venue_id = v.id AND p.room_id IS NULL GROUP BY v.id',
        ));
        self::assertCount(DemoStory::VENUES, $gallery);
        \assert([] !== $gallery);
        self::assertGreaterThanOrEqual(3, min($gallery));
        self::assertSame(8, max($gallery));
        self::assertSame(0, $this->rows(
            'SELECT count(*) FROM (SELECT venue_id, room_id FROM venue_photos GROUP BY venue_id, room_id HAVING max(position) <> count(*) OR min(position) <> 1) gaps',
        ));
        self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM venue_photos WHERE room_id IS NOT NULL'));
        $withAlt = $this->rows("SELECT count(DISTINCT p.id) FROM venue_photos p JOIN venue_photo_translations t ON t.venue_photo_id = p.id AND t.locale = 'de'");
        self::assertGreaterThan(0, $withAlt);
        self::assertLessThan($this->rows('SELECT count(*) FROM venue_photos'), $withAlt);
        self::assertGreaterThanOrEqual(4, $this->rows('SELECT count(DISTINCT round(width::numeric / height, 2)) FROM venue_photos'));
        self::assertGreaterThan(0, $this->rows("SELECT count(*) FROM venue_photos WHERE variants -> 'widths' @> '[1920]'"));

        $rows = $this->connection->fetchAllAssociative('SELECT p.id, v.number, p.width, p.height, p.variants FROM venue_photos p JOIN venues v ON v.id = p.venue_id');
        foreach ($rows as $row) {
            $variants = ImageVariants::fromJson((string) $row['variants']);
            foreach ($variants->widths as $width) {
                foreach ($variants->formats as $format) {
                    self::assertFileExists($this->paths->variantFile((int) $row['number'], (string) $row['id'], $width, $format));
                }
            }
        }
        $row = $rows[0];
        self::assertSame(
            [640, (int) round(640 * (int) $row['height'] / (int) $row['width'])],
            MediaFiles::size($this->paths->variantFile((int) $row['number'], (string) $row['id'], 640, ImageFormat::Jpeg)),
        );

        $avifs = glob($this->paths->publicDirectory().'/*/*-640.avif') ?: [];
        self::assertNotEmpty($avifs);
        foreach ($avifs as $file) {
            self::assertLessThanOrEqual(40 * 1024, filesize($file), basename($file).' exceeds the 40 KB card budget');
        }
    }

    /**
     * #96: some venues have each field, a free kind only with `special`, the hosts' photo in every package.
     */
    private function assertContactExtras(): void
    {
        foreach (["contact_salutation = 'ms'", "contact_salutation = 'mr'", 'contact_person IS NOT NULL AND contact_salutation IS NULL', 'team_note IS NOT NULL', "package = 'free' AND contact_person IS NULL AND hosts_photo IS NOT NULL"] as $field) {
            self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM venues WHERE '.$field), $field);
        }
        self::assertSame(0, $this->rows('SELECT count(*) FROM venues WHERE contact_salutation IS NOT NULL AND contact_person IS NULL'));
        self::assertSame(3, $this->rows('SELECT count(DISTINCT package) FROM venues WHERE hosts_photo IS NOT NULL'));
        self::assertGreaterThan(0, $this->rows('SELECT count(*) FROM venue_translations WHERE languages_other IS NOT NULL'));
        self::assertSame(
            ['custom' => 4, 'fixed' => 3],
            array_map('intval', $this->connection->fetchAllKeyValue("SELECT CASE WHEN t.custom_kind IS NULL THEN 'fixed' ELSE 'custom' END AS kind, count(*) FROM venues v JOIN venue_translations t ON t.venue_id = v.id AND t.locale = 'de' WHERE v.main_kind = 'special' GROUP BY 1 ORDER BY 1")),
        );
        self::assertSame(0, $this->rows("SELECT count(*) FROM venues v JOIN venue_translations t ON t.venue_id = v.id WHERE v.main_kind <> 'special' AND t.custom_kind IS NOT NULL"));
        self::assertSame(1, $this->rows("SELECT count(*) FROM venues v JOIN venue_translations t ON t.venue_id = v.id WHERE t.slug = 'alpstube-buchenrain' AND v.contact_salutation IS NOT NULL AND v.team_note IS NOT NULL AND v.hosts_photo IS NOT NULL AND t.custom_kind IS NOT NULL AND t.languages_other IS NOT NULL"));

        self::assertFileExists($this->paths->original(DemoMedia::HOSTS_ORIGINAL));
        foreach ($this->connection->fetchAllKeyValue("SELECT number, hosts_photo ->> 'id' FROM venues WHERE hosts_photo IS NOT NULL") as $number => $photoId) {
            self::assertFileExists($this->paths->variantFile((int) $number, (string) $photoId, 640, ImageFormat::Jpeg));
        }
    }

    private function assertDocuments(): void
    {
        $documents = $this->connection->fetchAllAssociative('SELECT d.id, d.path, d.size_bytes, v.number FROM venue_documents d JOIN venues v ON v.id = d.venue_id');
        self::assertNotEmpty($documents);
        foreach ($documents as $document) {
            $published = $this->paths->documentFile((int) $document['number'], (string) $document['id']);
            self::assertFileExists($published);
            self::assertStringStartsWith('%PDF-', (string) file_get_contents($published));
            self::assertSame((int) $document['size_bytes'], filesize($this->paths->original((string) $document['path'])));
        }
    }

    private function media(): DemoMedia
    {
        $media = self::getContainer()->get(DemoMedia::class);
        self::assertInstanceOf(DemoMedia::class, $media);

        return $media;
    }

    private function story(): DemoStory
    {
        $container = self::getContainer();
        $venues = $container->get(VenueRepository::class);
        $terms = $container->get(TaxonomyTermRepository::class);
        $towns = $container->get(TownRepository::class);
        self::assertInstanceOf(VenueRepository::class, $venues);
        self::assertInstanceOf(TaxonomyTermRepository::class, $terms);
        self::assertInstanceOf(TownRepository::class, $towns);

        return new DemoStory($venues, $terms, $towns, $this->media());
    }

    private function rows(string $sql): int
    {
        return (int) $this->connection->fetchOne($sql);
    }
}
