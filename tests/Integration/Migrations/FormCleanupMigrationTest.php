<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The #83 migration (form cleanup), run down and up inside the test's transaction (Postgres DDL is transactional,
 * so the rollback in tearDown() puts app_test back on the head schema). down() brings the old schema and vocabulary
 * back; the venues are then written by raw SQL in the old shape, because the entity mapping is the new one: the
 * shape production has before the deploy.
 */
final class FormCleanupMigrationTest extends KernelTestCase
{
    /**
     * Migrations are loaded by path, not autoloaded, so the class is named from the file and
     * stays out of PHPStan's sight.
     */
    private const MIGRATION_FILE = 'migrations/Version20261213180346.php';

    private const RUNBOOK = 'Nothing was changed. See docs/operations.md "Form cleanup (#83)".';

    /** Fixture venues, by name. */
    private const IDS = [
        'full' => '019b8300-0000-7000-8000-000000000001',
        'own' => '019b8300-0000-7000-8000-000000000002',
        'only' => '019b8300-0000-7000-8000-000000000003',
        'house' => '019b8300-0000-7000-8000-000000000004',
        'none' => '019b8300-0000-7000-8000-000000000005',
    ];

    private const ROOMS = [
        'full-1' => '019b8300-0000-7000-8000-000000000101',
        'full-2' => '019b8300-0000-7000-8000-000000000102',
        'only-1' => '019b8300-0000-7000-8000-000000000103',
    ];

    /** The codes deleted without a successor, in the migration's order (one `#83 pre: delete …` line each). */
    private const DELETED = [
        'suitable_for' => ['wedding', 'family_celebration', 'birthday', 'club_event', 'party_celebration', 'class_reunion', 'private_event', 'meeting', 'conference', 'congress', 'corporate_event', 'general_assembly', 'apero', 'team_event', 'christmas_party', 'concert', 'theatre', 'party', 'sports_event', 'trade_fair', 'public_event'],
        'infrastructure' => ['shower', 'heating_ventilation', 'kitchen', 'backstage_rooms', 'lectern'],
        'furniture' => ['flipchart', 'magnetic_board', 'moderation_kit'],
        'technology' => ['interpreting_system', 'tv_screens'],
        'surroundings' => ['spa_wellness', 'golf'],
        'dining' => ['organic', 'diabetic', 'anything_possible'],
        'language' => ['es', 'pt', 'nl', 'cs', 'ru', 'hu', 'ro'],
        'vendor' => ['flowers_decor', 'photography', 'videography', 'officiant', 'dj', 'musicians', 'wedding_planner'],
    ];

    /** The struck codes that carry into another field: merge sources and the catering ticks. */
    private const CARRIED = [
        ['surroundings', 'barbecue'], ['amenity', 'parking_area'], ['furniture', 'chairs'], ['furniture', 'tables'],
        ['vendor', 'furniture'], ['amenity', 'own_kitchen'], ['amenity', 'catering_available'], ['amenity', 'external_caterers'],
    ];

    /** chk_taxonomy_terms_term_group before #83, in TermGroup case order at e432e67. */
    private const OLD_GROUPS = ['setting', 'kind', 'style', 'suitable_for', 'infrastructure', 'furniture', 'technology', 'surroundings', 'ceremony', 'amenity', 'dining', 'vendor', 'usage', 'language', 'table_shape', 'rules', 'service'];

    /** The amenity codes in their `position` order before #83. */
    private const OLD_AMENITY = ['overnight', 'panorama', 'lake_view', 'dance_floor', 'kids_room', 'outdoor_dining', 'parking', 'parking_area', 'own_kitchen', 'catering_available', 'external_caterers', 'corkage', 'wheelchair_access', 'public_transport', 'tent', 'dogs_allowed', 'wedding_suite', 'childcare', 'shuttle'];

    private Connection $connection;

    /** @var list<string> */
    private array $logLines = [];

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();

        // The counts below are exact, so the test starts without venues (their terms, rooms and texts go with them).
        $this->connection->executeStatement('DELETE FROM venues');
        // The vocabulary of this migration's time: #90 added eight `dining` terms and `infrastructure.own_kitchen`.
        $this->connection->executeStatement("DELETE FROM taxonomy_terms WHERE (term_group, code) IN (('dining', 'lactose_free'), ('dining', 'organic'), ('dining', 'diabetic'), ('dining', 'no_pork'), ('dining', 'regional_seasonal'), ('dining', 'flying_dinner'), ('dining', 'midnight_snack'), ('dining', 'next_day_brunch'), ('infrastructure', 'own_kitchen'))");
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_up_carries_the_old_values_and_logs_the_counts_in_order(): void
    {
        $this->oldShape();

        $this->migrate('up', $this->logger());

        // Rule 2: the CRM's legal name fills a venue without one, trimmed; a venue's own and a CRM name above 150 stay out.
        self::assertSame(['full' => 'Muster AG', 'own' => 'Eigen GmbH', 'only' => null, 'house' => null, 'none' => null], $this->column('legal_name'));
        // Rule 3: the texts become the description's last paragraphs, with the lead-in of the row's locale.
        self::assertSame("Ein Schloss.\n\nÖffnungszeiten: Mai bis Oktober.\n\nKapazität: 120 Plätze.", $this->description('full', 'de'));
        self::assertSame('Öffnungszeiten: Täglich.', $this->description('own', 'de'));
        self::assertSame('Capacité : 80 places', $this->description('own', 'fr'));
        // Another locale gets the German lead-in; a blank text moves nothing and leaves the description as it was.
        self::assertSame("Chasa.\n\nKapazität: 40", $this->description('house', 'rm'));
        self::assertSame("Text.\n  ", $this->description('only', 'de'));
        self::assertSame('Haus.', $this->description('house', 'de'));
        // Rule 4: the seated figure is the new maximum; the minimum never passes it, and a NULL minimum stays NULL.
        self::assertSame(['full' => 120, 'own' => 30, 'only' => 100, 'house' => 60, 'none' => 80], $this->column('capacity_max'));
        self::assertSame(['full' => 50, 'own' => 30, 'only' => null, 'house' => 10, 'none' => null], $this->column('capacity_min'));
        // Rule 5: one value per branch, in the order of the table.
        self::assertSame(['full' => 'fixed_partner', 'own' => 'in_house_or_own', 'only' => 'own_only', 'house' => 'in_house', 'none' => null], $this->column('catering'));
        // Rule 6: every room takes its venue's daylight; a venue without rooms loses it.
        self::assertSame(['full-1' => true, 'full-2' => true, 'only-1' => true], $this->roomDaylight());
        // Rule 7: a room's own range fills the banquet range where it is empty and min <= max holds.
        self::assertSame([
            'full-1' => [20, 80, 60],
            'full-2' => [100, 300, null],
            'only-1' => [80, null, null],
        ], $this->banquet());
        // Rule 8: the new columns start empty.
        foreach (['corkage_rappen', 'overnight_rooms', 'parking_spaces', 'parking_free'] as $column) {
            self::assertSame(array_fill_keys(array_keys(self::IDS), null), $this->column($column), $column);
        }
        // Rules 9 to 11: merges onto their targets, one usage (the lowest position), every struck code gone.
        self::assertSame(['amenity:parking', 'dining:grill', 'infrastructure:wifi', 'service:furniture_included', 'setting:lake*', 'usage:exclusive'], $this->termsOf('full'));
        self::assertSame(['service:furniture_included', 'usage:multiple_weddings'], $this->termsOf('own'));
        self::assertSame([], $this->termsOf('only'));
        self::assertSame(['amenity:parking', 'dining:grill'], $this->termsOf('house'));
        self::assertSame([], $this->termsOf('none'));
        // `updated_at` stays: the pages change with the deploy, not with these rows.
        self::assertSame(0, $this->intOf("SELECT count(*) FROM venues WHERE updated_at <> '2026-01-01 00:00:00+00'"));
        self::assertSame(0, $this->intOf("SELECT count(*) FROM venue_translations WHERE updated_at <> '2026-01-01 00:00:00+00'"));

        self::assertSame($this->expectedPreLines(), $this->logLines);
    }

    public function test_up_leaves_the_schema_and_vocabulary_of_the_cleanup(): void
    {
        $this->oldShape();

        $this->migrate('up');

        foreach (['venue_translations.opening_hours', 'venue_translations.capacity_note', 'venues.capacity_seated', 'venues.own_catering', 'venues.daylight', 'venues.max_room_height_m', 'rooms.capacity_min', 'rooms.capacity_max', 'rooms.capacity_apero_min', 'rooms.capacity_seminar_min', 'rooms.capacity_seminar_max', 'rooms.capacity_concert_min', 'rooms.capacity_concert_max', 'rooms.height_m', 'rooms.floor_material'] as $column) {
            self::assertFalse($this->hasColumn($column), $column.' is still there');
        }
        foreach (['venues.catering', 'venues.corkage_rappen', 'venues.overnight_rooms', 'venues.parking_spaces', 'venues.parking_free', 'rooms.daylight', 'rooms.capacity_apero_max'] as $column) {
            self::assertTrue($this->hasColumn($column), $column.' is missing');
        }

        self::assertSame(array_values(array_diff(self::OLD_GROUPS, ['suitable_for', 'furniture', 'vendor'])), $this->groupsOfTheCheck());
        self::assertSame(92, $this->intOf('SELECT count(*) FROM taxonomy_terms'));
        self::assertSame(0, $this->intOf("SELECT count(*) FROM taxonomy_terms WHERE term_group IN ('suitable_for', 'furniture', 'vendor') OR (term_group, code) IN ".$this->pairs($this->struckOutsideDroppedGroups())));
        // Positions stay 1..n per group, in the old order.
        self::assertSame(0, $this->intOf('SELECT count(*) FROM (SELECT term_group FROM taxonomy_terms GROUP BY term_group HAVING min(position) <> 1 OR max(position) <> count(*)) x'));
        self::assertSame(array_values(array_diff(self::OLD_AMENITY, ['parking_area', 'own_kitchen', 'catering_available', 'external_caterers'])), $this->codesOf('amenity'));
        self::assertSame(['changing_room', 'coordinator', 'decoration_included', 'furniture_included'], $this->codesOf('service'));

        $this->assertRefused('chk_taxonomy_terms_term_group', "INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('vendor', 'dj', 1)");
        $this->assertRefused('uk_venue_terms_venue_id_usage', \sprintf("INSERT INTO venue_terms (venue_id, term_group, term_code) VALUES ('%s', 'usage', 'wedding_and_regular')", self::IDS['full']));
        $this->assertRefused('chk_venues_catering', \sprintf("UPDATE venues SET catering = 'allowed' WHERE id = '%s'", self::IDS['none']));
        $this->assertRefused('chk_rooms_capacity_apero', \sprintf("UPDATE rooms SET capacity_apero_max = 0 WHERE id = '%s'", self::ROOMS['full-1']));
    }

    public function test_a_postcondition_failure_rolls_back(): void
    {
        $this->oldShape();
        $migration = $this->migration();
        $migration->up(new Schema());
        // A writer the lock would have kept out: one venue more than the counts saw.
        $this->connection->executeStatement("INSERT INTO venues (id, name, status, capacity_max) VALUES (gen_random_uuid(), 'Nachzügler', 'unpublished', 10)");

        $message = $this->failing(fn () => $this->execute($migration));

        self::assertStringContainsString('#83 postcondition failed: ', $message);
        self::assertStringContainsString('P-venues: expected 5, got 6', $message);
        self::assertStringNotContainsString('P-catering', $message);
        self::assertStringContainsString(self::RUNBOOK, $message);
        self::assertTrue($this->hasColumn('venues.own_catering'));
        self::assertFalse($this->hasColumn('venues.catering'));
        self::assertSame(149, $this->intOf('SELECT count(*) FROM taxonomy_terms'));
        self::assertSame(self::OLD_GROUPS, $this->groupsOfTheCheck());
        self::assertSame(3, $this->intOf("SELECT count(*) FROM venue_terms WHERE term_group = 'usage' AND venue_id = '".self::IDS['full']."'"));
        self::assertSame('Mai bis Oktober.', $this->connection->fetchOne("SELECT opening_hours FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [self::IDS['full']]));
    }

    public function test_down_restores_the_old_schema_and_what_the_new_values_name(): void
    {
        $this->oldShape();
        $this->migrate('up');

        $this->migrate('down');

        self::assertSame(149, $this->intOf('SELECT count(*) FROM taxonomy_terms'));
        self::assertSame(self::OLD_GROUPS, $this->groupsOfTheCheck());
        self::assertSame(self::OLD_AMENITY, $this->codesOf('amenity'));
        self::assertSame(0, $this->intOf("SELECT count(*) FROM taxonomy_terms WHERE term_group = 'service' AND code = 'furniture_included'"));
        self::assertFalse($this->hasColumn('venues.catering'));
        self::assertFalse($this->hasColumn('rooms.daylight'));

        self::assertSame(['full' => 'fixed_caterer', 'own' => 'allowed', 'only' => 'allowed', 'house' => null, 'none' => null], $this->column('own_catering'));
        // Daylight comes back from the rooms; a venue without rooms has none to give.
        self::assertSame(['full' => true, 'own' => null, 'only' => true, 'house' => null, 'none' => null], $this->column('daylight'));
        self::assertSame(['amenity:parking', 'dining:grill', 'infrastructure:wifi', 'setting:lake*', 'usage:exclusive', 'vendor:furniture'], $this->termsOf('full'));
        self::assertSame(['amenity:catering_available', 'amenity:external_caterers', 'usage:multiple_weddings', 'vendor:furniture'], $this->termsOf('own'));
        self::assertSame(['amenity:external_caterers'], $this->termsOf('only'));
        self::assertSame(['amenity:catering_available', 'amenity:parking', 'dining:grill'], $this->termsOf('house'));
        // The struck values themselves come back only from the Neon restore.
        self::assertSame(array_fill_keys(array_keys(self::IDS), null), $this->column('capacity_seated'));
        self::assertSame(0, $this->intOf('SELECT count(*) FROM venue_translations WHERE opening_hours IS NOT NULL OR capacity_note IS NOT NULL'));
        self::assertSame(0, $this->intOf('SELECT count(*) FROM rooms WHERE capacity_min IS NOT NULL OR capacity_max IS NOT NULL OR height_m IS NOT NULL'));
    }

    public function test_up_after_down_gives_the_same_values(): void
    {
        $this->oldShape();
        $this->migrate('up');
        $first = $this->snapshot();
        $this->migrate('down');

        $this->migrate('up');

        self::assertSame($first, $this->snapshot());
        self::assertSame(92, $this->intOf('SELECT count(*) FROM taxonomy_terms'));
    }

    /** Writers committing during an unattended deploy must wait, not move the counts the postconditions compare. */
    public function test_up_locks_its_tables_against_writers_before_it_reads(): void
    {
        $this->migrate('down');
        $migration = $this->migration();
        $migration->up(new Schema());

        /** @var list<string> $expected */
        $expected = \constant($migration::class.'::LOCKED');
        self::assertContains('crm_companies', $expected);
        $held = $this->connection->fetchFirstColumn(
            "SELECT c.relname FROM pg_locks l JOIN pg_class c ON c.oid = l.relation WHERE l.pid = pg_backend_pid() AND l.mode = 'ShareRowExclusiveLock' AND l.granted",
        );
        self::assertSame([], array_values(array_diff($expected, $held)));
        self::assertSame('15s', $this->connection->fetchOne('SHOW lock_timeout'));
    }

    /**
     * Production's shape in small, on the old schema (down() first), every `updated_at` on 2026-01-01:
     * - full: every struck code, the merge sources next to grill and parking, three usages, own_catering
     *   fixed_caterer beside all three catering ticks, seated < max, daylight with two rooms, the legal name only in
     *   the CRM, a partner, both texts beside a description;
     * - own: own_catering allowed + catering_available, seated < min, daylight without rooms, two usages, both legal
     *   names, the texts with a NULL and a blank description (de, fr), vendor.furniture alone;
     * - only: external_caterers alone, a NULL minimum, a blank opening_hours, a room whose range cannot fill its
     *   banquet range, a CRM legal name of 151 characters, a summary of 170;
     * - house: own_kitchen alone, barbecue and parking_area alone, a vendor tick without a partner, a capacity note in
     *   a locale without a lead-in;
     * - none: no catering signal, seated = max, unpublished, no text.
     */
    private function oldShape(): void
    {
        $this->migrate('down');

        $this->sql("INSERT INTO venues (id, name, status, capacity_min, capacity_max, capacity_seated, own_catering, daylight, max_room_height_m) VALUES ('{full}', 'Schloss Muster', 'published', 50, 200, 120, 'fixed_caterer', TRUE, 4.5)");
        $this->sql("INSERT INTO venues (id, name, status, capacity_min, capacity_max, capacity_seated, own_catering, daylight, legal_name) VALUES ('{own}', 'Eigenhof', 'published', 50, 100, 30, 'allowed', FALSE, 'Eigen GmbH')");
        $this->sql("INSERT INTO venues (id, name, status, capacity_min, capacity_max, capacity_seated, daylight) VALUES ('{only}', 'Nur Eigen', 'published', NULL, 150, 100, TRUE)");
        $this->sql("INSERT INTO venues (id, name, status, capacity_min, capacity_max) VALUES ('{house}', 'Haus Küche', 'published', 10, 60)");
        $this->sql("INSERT INTO venues (id, name, status, capacity_max, capacity_seated) VALUES ('{none}', 'Ohne Angabe', 'unpublished', 80, 80)");

        $this->sql("INSERT INTO crm_companies (id, name, origin, venue_id, legal_name) VALUES (gen_random_uuid(), 'Schloss Muster', 'venue', '{full}', ' Muster AG '), (gen_random_uuid(), 'Eigenhof', 'venue', '{own}', 'Andere AG'), (gen_random_uuid(), 'Nur Eigen', 'venue', '{only}', '".str_repeat('a', 151)."')");

        $this->sql(<<<'SQL'
            INSERT INTO venue_translations (id, venue_id, locale, slug, summary, description, opening_hours, capacity_note) VALUES
                (gen_random_uuid(), '{full}', 'de', 'schloss-muster', 'Kurz.', E'Ein Schloss.\n', 'Mai bis Oktober.', '120 Plätze.'),
                (gen_random_uuid(), '{own}', 'de', 'eigenhof', 'Kurz.', NULL, ' Täglich. ', NULL),
                (gen_random_uuid(), '{own}', 'fr', 'eigenhof', 'Court.', '  ', NULL, '80 places'),
                (gen_random_uuid(), '{only}', 'de', 'nur-eigen', '{summary}', E'Text.\n  ', '   ', NULL),
                (gen_random_uuid(), '{house}', 'de', 'haus-kueche', 'Kurz.', 'Haus.', NULL, NULL),
                (gen_random_uuid(), '{house}', 'rm', 'haus-kueche', 'Curt.', 'Chasa.', NULL, ' 40 ')
            SQL);

        $this->sql(<<<'SQL'
            INSERT INTO rooms (id, venue_id, position, capacity_min, capacity_max, capacity_banquet_min, capacity_banquet_max, capacity_apero_min, capacity_apero_max, capacity_seminar_min, capacity_seminar_max, capacity_concert_max, height_m, floor_material) VALUES
                ('{full-1}', '{full}', 1, 20, 80, NULL, NULL, 10, 60, 10, 40, 90, 4.5, 'parquet'),
                ('{full-2}', '{full}', 2, NULL, 300, 100, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
                ('{only-1}', '{only}', 1, 50, 60, 80, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL)
            SQL);

        $this->sql("INSERT INTO venue_partners (id, venue_id, position, category, name) VALUES (gen_random_uuid(), '{full}', 1, 'dj', 'DJ Fiktiv')");

        foreach (self::DELETED as $group => $codes) {
            foreach ($codes as $code) {
                $this->term('full', $group, $code, 'suitable_for' === $group && 'wedding' === $code);
            }
        }
        foreach (self::CARRIED as [$group, $code]) {
            $this->term('full', $group, $code);
        }
        $this->term('full', 'setting', 'lake', true);
        $this->term('full', 'infrastructure', 'wifi');
        $this->term('full', 'dining', 'grill');
        $this->term('full', 'amenity', 'parking');
        foreach (['wedding_and_regular', 'exclusive', 'multiple_weddings'] as $code) {
            $this->term('full', 'usage', $code);
        }

        $this->term('own', 'amenity', 'catering_available');
        $this->term('own', 'vendor', 'furniture');
        $this->term('own', 'usage', 'wedding_and_regular');
        $this->term('own', 'usage', 'multiple_weddings');

        $this->term('only', 'amenity', 'external_caterers');

        $this->term('house', 'amenity', 'own_kitchen');
        $this->term('house', 'surroundings', 'barbecue');
        $this->term('house', 'amenity', 'parking_area');
        $this->term('house', 'vendor', 'dj');

        $this->sql("UPDATE venues SET updated_at = '2026-01-01 00:00:00+00'");
        $this->sql("UPDATE venue_translations SET updated_at = '2026-01-01 00:00:00+00'");
    }

    /**
     * The `#83 pre:` lines the fixture of oldShape() gives, in the migration's order.
     *
     * @return list<string>
     */
    private function expectedPreLines(): array
    {
        $counts = [
            'venues' => 5,
            'legal_name set' => 1,
            'legal_name fill from crm' => 1,
            'legal_name conflict' => 1,
            'legal_name crm too long' => 1,
            'opening_hours set' => 2,
            'capacity_note set' => 3,
            'description empty' => 2,
            'description empty, text moved' => 2,
            'capacity_seated set' => 4,
            'capacity_seated <> max' => 3,
            'capacity_seated < max' => 3,
            'capacity_seated < min' => 1,
            'catering signal' => 4,
            'catering fixed_partner' => 1,
            'catering in_house_or_own' => 1,
            'catering own_only' => 1,
            'catering in_house' => 1,
            'daylight set' => 3,
            'daylight set, no room' => 1,
            'rooms of daylight venues' => 3,
            'rooms capacity set' => 3,
            'rooms banquet filled' => 2,
            'rooms capacity not carried' => 1,
            'rooms struck data' => 1,
            'max_room_height set' => 1,
            'merge dining.grill sources' => 2,
            'merge dining.grill already' => 1,
            'merge dining.grill after' => 2,
            'merge amenity.parking sources' => 2,
            'merge amenity.parking already' => 1,
            'merge amenity.parking after' => 2,
            'merge service.furniture_included sources' => 2,
            'merge service.furniture_included already' => 0,
            'merge service.furniture_included after' => 2,
            'usage > 1' => 2,
            'usage rows removed' => 3,
        ];
        foreach (self::DELETED as $group => $codes) {
            foreach ($codes as $code) {
                $counts[\sprintf('delete %s.%s', $group, $code)] = 'vendor' === $group && 'dj' === $code ? 2 : 1;
            }
        }
        $counts['vendor ticks, no partner'] = 1;
        $counts['summary > 160'] = 1;

        $lines = [];
        foreach ($counts as $label => $n) {
            $lines[] = \sprintf('#83 pre: %s = %d', $label, $n);
        }

        return $lines;
    }

    /**
     * Every value rule 2 to 11 writes, per venue and room.
     *
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['legal_name', 'capacity_min', 'capacity_max', 'catering'] as $column) {
            $snapshot[$column] = $this->column($column);
        }
        foreach (array_keys(self::IDS) as $name) {
            $snapshot['terms'][$name] = $this->termsOf($name);
        }
        $snapshot['descriptions'] = $this->connection->fetchAllAssociative('SELECT venue_id, locale, description FROM venue_translations ORDER BY venue_id, locale');
        $snapshot['daylight'] = $this->roomDaylight();
        $snapshot['banquet'] = $this->banquet();

        return $snapshot;
    }

    private function term(string $venue, string $group, string $code, bool $isMain = false): void
    {
        $this->connection->executeStatement(
            'INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) VALUES (?, ?, ?, ?)',
            [self::IDS[$venue], $group, $code, $isMain ? 'true' : 'false'],
        );
    }

    /** Runs a fixture statement with `{name}` placeholders for the ids and the long summary. */
    private function sql(string $sql): void
    {
        $placeholders = ['{summary}' => str_repeat('b', 170)];
        foreach ([...self::IDS, ...self::ROOMS] as $name => $id) {
            $placeholders['{'.$name.'}'] = $id;
        }
        $this->connection->executeStatement(strtr($sql, $placeholders));
    }

    /**
     * @return array<string, mixed> venue name => the column's value
     */
    private function column(string $column): array
    {
        $values = [];
        foreach (self::IDS as $name => $id) {
            $value = $this->connection->fetchOne(\sprintf('SELECT %s FROM venues WHERE id = ?', $column), [$id]);
            $values[$name] = \is_int($value) || \is_bool($value) || \is_string($value) ? $value : null;
        }

        return $values;
    }

    private function description(string $venue, string $locale): ?string
    {
        $description = $this->connection->fetchOne('SELECT description FROM venue_translations WHERE venue_id = ? AND locale = ?', [self::IDS[$venue], $locale]);

        return \is_string($description) ? $description : null;
    }

    /**
     * @return array<string, ?bool> room name => daylight
     */
    private function roomDaylight(): array
    {
        $values = [];
        foreach (self::ROOMS as $name => $id) {
            $value = $this->connection->fetchOne('SELECT daylight FROM rooms WHERE id = ?', [$id]);
            $values[$name] = \is_bool($value) ? $value : null;
        }

        return $values;
    }

    /**
     * @return array<string, list<?int>> room name => [banquet min, banquet max, apéro max]
     */
    private function banquet(): array
    {
        $values = [];
        foreach (self::ROOMS as $name => $id) {
            $row = $this->connection->fetchNumeric('SELECT capacity_banquet_min, capacity_banquet_max, capacity_apero_max FROM rooms WHERE id = ?', [$id]);
            self::assertIsArray($row);
            $values[$name] = array_map(static fn (mixed $value): ?int => null === $value ? null : (int) $value, $row);
        }

        return $values;
    }

    /**
     * @return list<string> `<group>:<code>`, the main term with a `*`, sorted
     */
    private function termsOf(string $venue): array
    {
        /** @var list<string> $terms */
        $terms = $this->connection->fetchFirstColumn(
            "SELECT term_group || ':' || term_code || CASE WHEN is_main THEN '*' ELSE '' END FROM venue_terms WHERE venue_id = ?",
            [self::IDS[$venue]],
        );
        sort($terms);

        return $terms;
    }

    /**
     * @return list<string> the group's codes in `position` order
     */
    private function codesOf(string $group): array
    {
        /** @var list<string> $codes */
        $codes = $this->connection->fetchFirstColumn('SELECT code FROM taxonomy_terms WHERE term_group = ? ORDER BY position', [$group]);

        return $codes;
    }

    /**
     * @return list<array{string, string}>
     */
    private function struckOutsideDroppedGroups(): array
    {
        $pairs = [];
        foreach (self::DELETED as $group => $codes) {
            foreach ($codes as $code) {
                $pairs[] = [$group, $code];
            }
        }

        return array_values(array_filter([...$pairs, ...self::CARRIED], static fn (array $pair): bool => !\in_array($pair[0], ['suitable_for', 'furniture', 'vendor'], true)));
    }

    /** @param list<array{string, string}> $pairs */
    private function pairs(array $pairs): string
    {
        return '('.implode(', ', array_map(static fn (array $pair): string => \sprintf("('%s', '%s')", $pair[0], $pair[1]), $pairs)).')';
    }

    /**
     * @return list<string> the groups chk_taxonomy_terms_term_group lets in, in its order
     */
    private function groupsOfTheCheck(): array
    {
        $definition = (string) $this->connection->fetchOne("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname = 'chk_taxonomy_terms_term_group'");
        preg_match_all("/'([a-z_]+)'::character varying/", $definition, $matches);

        return $matches[1];
    }

    private function hasColumn(string $tableDotColumn): bool
    {
        [$table, $column] = explode('.', $tableDotColumn);

        return 1 === $this->intOf(\sprintf("SELECT count(*) FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = '%s' AND column_name = '%s'", $table, $column));
    }

    private function assertRefused(string $constraint, string $sql): void
    {
        self::assertStringContainsString($constraint, $this->failing(fn () => $this->connection->executeStatement($sql)));
    }

    private function migrate(string $direction, ?LoggerInterface $logger = null): void
    {
        $migration = $this->migration($logger);
        'up' === $direction ? $migration->up(new Schema()) : $migration->down(new Schema());
        $this->execute($migration);
    }

    /** A fresh instance per direction: addSql() accumulates. */
    private function migration(?LoggerInterface $logger = null): AbstractMigration
    {
        $file = \dirname(__DIR__, 3).'/'.self::MIGRATION_FILE;
        require_once $file;
        $class = 'DoctrineMigrations\\'.basename($file, '.php');
        $migration = new $class($this->connection, $logger ?? new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);

        return $migration;
    }

    private function execute(AbstractMigration $migration): void
    {
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    /**
     * A failing statement aborts the whole Postgres transaction, so it runs inside a savepoint the test rolls back
     * to; the outer transaction stays usable.
     */
    private function failing(callable $statements): string
    {
        $this->connection->createSavepoint('m83');
        try {
            $statements();
        } catch (DbalException $e) {
            $this->connection->rollbackSavepoint('m83');

            return $e->getMessage();
        }

        self::fail('The statements ran through, an abort was expected.');
    }

    private function intOf(string $sql): int
    {
        return (int) $this->connection->fetchOne($sql);
    }

    /**
     * Collects the migration's write() lines in $this->logLines.
     */
    private function logger(): LoggerInterface
    {
        return new class(function (string $line): void {
            $this->logLines[] = $line;
        }) extends AbstractLogger {
            public function __construct(private readonly \Closure $sink)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                ($this->sink)((string) $message);
            }
        };
    }
}
