<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use App\Factory\VenueFactory;
use App\Factory\VenueTermFactory;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The second #59 migration, run down and up inside the test's transaction (Postgres DDL is transactional, so the
 * rollback in tearDown() puts app_test back on the head schema). Venues are made with Foundry at head; down() then
 * brings the old vocabulary back, and the test gives the venues old terms by hand: the shape production has before
 * the deploy.
 */
final class VenueKindsMigrationTest extends KernelTestCase
{
    use Factories;

    /**
     * Migrations are loaded by path, not autoloaded, so the class is named from the file and
     * stays out of PHPStan's sight.
     */
    private const MIGRATION_FILE = 'migrations/Version20261212204830.php';

    /** The 39 old codes in their `position` order (1..39) and the kind each one becomes (research E4). */
    private const KINDS = [
        'bar_club' => 'special',
        'farm_barn' => 'farm_barn',
        'mountain_hut' => 'mountain_lodge',
        'brewery_winery' => 'winery',
        'medieval_castle' => 'castle',
        'cafe' => 'special',
        'casino' => 'special',
        'digital_venue' => 'special',
        'experience_creative' => 'special',
        'event_hall' => 'hall',
        'event_venue' => 'special',
        'factory_hall' => 'industrial_loft',
        'mobile_venue' => 'special',
        'leisure_facility' => 'special',
        'gallery_studio' => 'special',
        'garden_greenhouse' => 'garden_pavilion',
        'hangar_shipyard' => 'special',
        'historic_site' => 'special',
        'wedding_venue' => 'special',
        'cave_fortress' => 'special',
        'hotel' => 'hotel',
        'cinema' => 'special',
        'congress_centre' => 'special',
        'cultural_centre' => 'villa',
        'exhibition_hall' => 'special',
        'museum' => 'special',
        'open_air' => 'special',
        'party_room' => 'special',
        'restaurant' => 'restaurant',
        'ship' => 'ship',
        'castle' => 'castle',
        'seminar_room' => 'special',
        'meeting_room' => 'special',
        'theatre' => 'special',
        'tram_train_bus' => 'special',
        'villa' => 'villa',
        'forest_hut' => 'restaurant',
        'tent' => 'garden_pavilion',
        'guild_hall' => 'special',
    ];

    /** The old codes that had a `primary_position`, in that order (1..11). */
    private const PRIMARY = [
        'bar_club', 'event_venue', 'wedding_venue', 'hotel', 'party_room', 'restaurant',
        'castle', 'congress_centre', 'forest_hut', 'farm_barn', 'mountain_hut',
    ];

    /** chk_taxonomy_terms_term_group before this migration: the first #59 migration's list. */
    private const OLD_GROUPS = ['setting', 'building', 'kind', 'style', 'suitable_for', 'infrastructure', 'furniture', 'technology', 'surroundings', 'ceremony', 'amenity', 'dining', 'vendor', 'usage', 'language'];

    private const RUNBOOK = 'Nothing was changed. See docs/operations.md "Venue kinds (#59)".';

    /** Groups of OLD_GROUPS that #83 (Version20261213180346) removed from TermGroup; their rows are gone at head. */
    private const GROUPS_REMOVED_BY_83 = ['suitable_for', 'furniture', 'vendor'];

    private Connection $connection;
    private EntityManagerInterface $em;

    /** @var list<string> */
    private array $logLines = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();

        // The counts below are exact, so the test starts without venues and without old landing texts.
        $this->connection->executeStatement('DELETE FROM venues');
        $this->connection->executeStatement("DELETE FROM content_blocks WHERE key LIKE 'landing.building.%'");
        // The vocabulary of this migration's time: #79 (Version20261213150938) added three groups and terms
        // after it, which its down() check would refuse; #83 (Version20261213180346) added
        // `service.furniture_included`, which goes with the group `service`; #90 added eight `dining` terms and
        // `infrastructure.own_kitchen`.
        $this->connection->executeStatement("DELETE FROM taxonomy_terms WHERE term_group IN ('table_shape', 'rules', 'service') OR (term_group, code) IN (('ceremony', 'free_ceremony_outdoor'), ('amenity', 'dogs_allowed'), ('amenity', 'wedding_suite'), ('amenity', 'childcare'), ('amenity', 'shuttle'), ('dining', 'drinks_flat_rate'), ('surroundings', 'outdoor_apero'), ('technology', 'microphone'), ('dining', 'lactose_free'), ('dining', 'organic'), ('dining', 'diabetic'), ('dining', 'no_pork'), ('dining', 'regional_seasonal'), ('dining', 'flying_dinner'), ('dining', 'midnight_snack'), ('dining', 'next_day_brunch'), ('infrastructure', 'own_kitchen'))");
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_up_gives_every_venue_its_kinds_and_logs_the_counts(): void
    {
        $ids = $this->prodShape();
        $this->connection->executeStatement("INSERT INTO content_blocks (key, locale, body_markdown) VALUES ('landing.building.castle.intro', 'de', 'Alt.'), ('landing.building.castle.title', 'de', 'Alt.')");
        $this->connection->executeStatement("UPDATE venues SET updated_at = '2026-01-01 00:00:00+00'");

        $this->migrate('up', $this->logger());

        // The `is_main` term decides; a term that maps to `special` is never a further kind.
        self::assertSame(['castle', ['hotel', 'restaurant']], $this->kindsOf($ids['main']));
        // Without an `is_main` term, the term with the lowest position decides.
        self::assertSame(['farm_barn', ['garden_pavilion', 'villa']], $this->kindsOf($ids['lowest']));
        self::assertSame(['special', []], $this->kindsOf($ids['none']));
        // Two old codes of one kind give it once, and never the main kind again.
        self::assertSame(['castle', ['garden_pavilion', 'winery']], $this->kindsOf($ids['merged']));
        // Five further kinds are cut at the three with the lowest positions.
        self::assertSame(['hotel', ['farm_barn', 'mountain_lodge', 'winery']], $this->kindsOf($ids['cut']));
        self::assertSame(['special', ['ship']], $this->kindsOf($ids['special']));
        self::assertSame(['villa', []], $this->kindsOf($ids['draft']));

        self::assertSame(0, $this->intOf("SELECT count(*) FROM venue_terms WHERE term_group = 'building'"));
        self::assertSame(0, $this->intOf("SELECT count(*) FROM taxonomy_terms WHERE term_group = 'building'"));
        // 72: #83 (Version20261213180346) deleted the groups suitable_for, furniture and vendor and other codes
        // after this migration (131 at its time), #85 (Version20261213215533) amenity.public_transport.
        self::assertSame(72, $this->intOf('SELECT count(*) FROM taxonomy_terms'));
        self::assertSame(array_values(array_diff(self::OLD_GROUPS, ['building'])), $this->groupsOfTheCheck());
        // The groups in TermGroup case order; #79 appended three more after this migration, #83 removed three.
        self::assertSame(
            \array_slice(array_map(static fn (TermGroup $group): string => $group->value, TermGroup::cases()), 0, 11),
            array_values(array_diff($this->groupsOfTheCheck(), self::GROUPS_REMOVED_BY_83)),
        );
        $this->assertRefused('chk_taxonomy_terms_term_group', "INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('building', 'castle', 1)");
        // No Stil is derived, the old landing texts stay unread in the table, and no venue looks edited.
        self::assertSame(0, $this->intOf("SELECT count(*) FROM venue_terms WHERE term_group = 'style'"));
        self::assertSame(2, $this->intOf("SELECT count(*) FROM content_blocks WHERE key LIKE 'landing.building.%'"));
        self::assertSame(0, $this->intOf("SELECT count(*) FROM venues WHERE updated_at <> '2026-01-01 00:00:00+00'"));

        self::assertSame([
            '#59 pre: G1 venues with a building term and a main kind already = 0',
            '#59 pre: G2 venues without a main kind that have a kind term already = 0',
            '#59 pre: G3 building codes outside the re-keying table = 0',
            '#59 pre: R1 venues = 7',
            '#59 pre: R2 venues without a building term = 1',
            '#59 pre: R3 venues whose main kind is special afterwards = 2',
            '#59 pre: R4 published venues without a main building term = 2',
            '#59 pre: R5 content_blocks rows under landing.building.% = 2',
            '#59 pre: main farm_barn -> farm_barn = 1',
            '#59 pre: main medieval_castle -> castle = 1',
            '#59 pre: main cafe -> special = 1',
            '#59 pre: main hotel -> hotel = 1',
            '#59 pre: main castle -> castle = 1',
            '#59 pre: main villa -> villa = 1',
        ], $this->logLines);
    }

    public function test_every_old_code_becomes_the_kind_of_the_table(): void
    {
        self::assertCount(39, self::KINDS);
        self::assertSame([], array_values(array_diff(self::KINDS, array_map(static fn (VenueKind $kind): string => $kind->value, VenueKind::cases()))));
        $codeOf = [];
        foreach (array_keys(self::KINDS) as $code) {
            $codeOf[$this->venue()->id()] = $code;
        }
        $this->toOldVocabulary();
        foreach ($codeOf as $venueId => $code) {
            $this->oldTerms($venueId, [$code => true]);
        }

        $this->migrate('up');

        $kinds = [];
        foreach ($codeOf as $venueId => $code) {
            $kinds[$code] = $this->kindsOf($venueId)[0];
        }
        self::assertSame(self::KINDS, $kinds);
        self::assertSame(0, $this->intOf("SELECT count(*) FROM venue_terms WHERE term_group = 'kind'"));
    }

    public function test_a_forest_hut_gets_the_countryside_setting_it_lacks(): void
    {
        $lacks = $this->venue()->id();
        $has = $this->venue()->id();
        $further = $this->venue()->id();
        $this->toOldVocabulary();
        $this->oldTerms($lacks, ['forest_hut' => true]);
        $this->connection->executeStatement("INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) VALUES (?, 'setting', 'lake', TRUE)", [$lacks]);
        $this->oldTerms($has, ['forest_hut' => true]);
        $this->connection->executeStatement("INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) VALUES (?, 'setting', 'countryside', TRUE)", [$has]);
        $this->oldTerms($further, ['hotel' => true, 'forest_hut' => false]);

        $this->migrate('up');

        self::assertSame(['restaurant', []], $this->kindsOf($lacks));
        self::assertSame(['setting:countryside', 'setting:lake*'], $this->termsOf($lacks, 'setting'));
        self::assertSame(['setting:countryside*'], $this->termsOf($has, 'setting'));
        self::assertSame(['hotel', ['restaurant']], $this->kindsOf($further));
        self::assertSame(['setting:countryside'], $this->termsOf($further, 'setting'));
    }

    public function test_aborts_on_g1_a_venue_with_an_old_term_and_a_main_kind(): void
    {
        $ids = $this->prodShape();
        $this->connection->executeStatement("UPDATE venues SET main_kind = 'hotel' WHERE id = ?", [$ids['main']]);

        $message = $this->assertAbortsWith('G1 = 1 (venues with a building term and a main kind already)');

        self::assertStringNotContainsString('G2 =', $message);
        self::assertStringNotContainsString('G3 =', $message);
        self::assertSame('hotel', $this->connection->fetchOne('SELECT main_kind FROM venues WHERE id = ?', [$ids['main']]));
    }

    public function test_one_abort_names_every_failing_guard(): void
    {
        $ids = $this->prodShape();
        $this->connection->executeStatement("UPDATE venues SET main_kind = 'hotel' WHERE id = ?", [$ids['main']]);
        $this->connection->executeStatement("INSERT INTO venue_terms (venue_id, term_group, term_code) VALUES (?, 'kind', 'villa')", [$ids['none']]);
        $this->connection->executeStatement("INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('building', 'igloo', 40)");

        $message = $this->assertAbortsWith('G1 = 1 (venues with a building term and a main kind already)', 40);

        self::assertStringContainsString('G2 = 1 (venues without a main kind that have a kind term already)', $message);
        self::assertStringContainsString('G3 = 1 (building codes outside the re-keying table)', $message);
        self::assertStringContainsString(self::RUNBOOK, $message);
    }

    public function test_a_postcondition_failure_rolls_back(): void
    {
        $this->prodShape();
        $migration = $this->migration();
        $migration->up(new Schema());
        $this->venue();

        $message = $this->failing(fn () => $this->execute($migration));

        self::assertStringContainsString('#59 postcondition failed: ', $message);
        self::assertStringContainsString('P-venues: expected 7, got 8', $message);
        self::assertStringContainsString('P-special: expected 2, got 3', $message);
        self::assertStringContainsString(self::RUNBOOK, $message);
        $this->assertOldShapeIntact();
    }

    public function test_down_restores_the_vocabulary_and_one_old_code_per_kind(): void
    {
        $ids = $this->prodShape();
        $this->migrate('up');

        $this->migrate('down');

        $expected = [];
        foreach (array_keys(self::KINDS) as $index => $code) {
            $primary = array_search($code, self::PRIMARY, true);
            $expected[] = ['code' => $code, 'position' => $index + 1, 'primary_position' => false === $primary ? null : $primary + 1];
        }
        self::assertSame($expected, $this->connection->fetchAllAssociative("SELECT code, position, primary_position FROM taxonomy_terms WHERE term_group = 'building' ORDER BY position"));
        self::assertSame(self::OLD_GROUPS, $this->groupsOfTheCheck());
        // 72 at head (see above) plus the 39 old rows; 170 at this migration's time.
        self::assertSame(111, $this->intOf('SELECT count(*) FROM taxonomy_terms'));

        self::assertSame(0, $this->intOf('SELECT count(*) FROM venues WHERE main_kind IS NOT NULL'));
        self::assertSame(0, $this->intOf("SELECT count(*) FROM venue_terms WHERE term_group = 'kind'"));
        self::assertSame(['building:castle*', 'building:hotel', 'building:restaurant'], $this->termsOf($ids['main'], 'building'));
        // `tent` shared its kind with `garden_greenhouse`, the principal code; the exact old terms need the restore.
        self::assertSame(['building:farm_barn*', 'building:garden_greenhouse', 'building:villa'], $this->termsOf($ids['lowest'], 'building'));
        self::assertSame(['building:experience_creative*'], $this->termsOf($ids['none'], 'building'));
        self::assertSame(['building:brewery_winery', 'building:castle*', 'building:garden_greenhouse'], $this->termsOf($ids['merged'], 'building'));
        self::assertSame(['building:brewery_winery', 'building:farm_barn', 'building:hotel*', 'building:mountain_hut'], $this->termsOf($ids['cut'], 'building'));
        self::assertSame(['building:experience_creative*', 'building:ship'], $this->termsOf($ids['special'], 'building'));
        self::assertSame(['building:villa*'], $this->termsOf($ids['draft'], 'building'));
    }

    /** Venues as the new code writes them, never re-keyed: every kind has one old code. */
    public function test_down_turns_the_kinds_of_a_head_venue_into_old_codes(): void
    {
        $winery = VenueFactory::new()->withoutLocation()->mainKind(VenueKind::Winery)->create();
        foreach (['hall', 'mountain_lodge', 'monastery_chapel'] as $kind) {
            VenueTermFactory::new()->term(TermGroup::Kind, $kind)->create(['venue' => $winery]);
        }
        $chapel = VenueFactory::new()->withoutLocation()->mainKind(VenueKind::MonasteryChapel)->create();
        VenueTermFactory::new()->term(TermGroup::Kind, 'special')->create(['venue' => $chapel]);
        VenueTermFactory::new()->term(TermGroup::Kind, 'industrial_loft')->create(['venue' => $chapel]);
        $draft = $this->venue();
        $this->em->clear();

        $this->migrate('down');

        self::assertSame(['building:brewery_winery*', 'building:event_hall', 'building:experience_creative', 'building:mountain_hut'], $this->termsOf($winery->id(), 'building'));
        // `monastery_chapel` and `special` share one old code: the main one keeps it.
        self::assertSame(['building:experience_creative*', 'building:factory_hall'], $this->termsOf($chapel->id(), 'building'));
        self::assertSame([], $this->termsOf($draft->id(), 'building'));
        self::assertSame(0, $this->intOf("SELECT count(*) FROM venue_terms WHERE term_group = 'kind'"));
        self::assertSame(13, $this->intOf("SELECT count(*) FROM taxonomy_terms WHERE term_group = 'kind'"));

        $this->migrate('up');

        // up() never writes `monastery_chapel`, and `special` is no further kind.
        self::assertSame(['winery', ['hall', 'mountain_lodge']], $this->kindsOf($winery->id()));
        self::assertSame(['special', ['industrial_loft']], $this->kindsOf($chapel->id()));
        self::assertSame(['special', []], $this->kindsOf($draft->id()));
    }

    public function test_up_after_down_gives_the_same_kinds(): void
    {
        $ids = $this->prodShape();
        $this->migrate('up');
        $kinds = array_map($this->kindsOf(...), $ids);
        $this->migrate('down');

        $this->migrate('up');

        self::assertSame($kinds, array_map($this->kindsOf(...), $ids));
        self::assertSame(0, $this->intOf("SELECT count(*) FROM taxonomy_terms WHERE term_group = 'building'"));
        self::assertSame(72, $this->intOf('SELECT count(*) FROM taxonomy_terms'));
    }

    /** Writers committing during an unattended deploy must wait, not move the counts the postconditions compare. */
    public function test_up_locks_the_tables_of_the_re_keying_against_writers_before_it_reads(): void
    {
        $this->toOldVocabulary();
        $migration = $this->migration();
        $migration->up(new Schema());

        /** @var list<string> $expected */
        $expected = \constant($migration::class.'::LOCKED');
        self::assertNotEmpty($expected);
        $held = $this->connection->fetchFirstColumn(
            "SELECT c.relname FROM pg_locks l JOIN pg_class c ON c.oid = l.relation WHERE l.pid = pg_backend_pid() AND l.mode = 'ShareRowExclusiveLock' AND l.granted",
        );
        self::assertSame([], array_values(array_diff($expected, $held)));
        self::assertSame('15s', $this->connection->fetchOne('SHOW lock_timeout'));
    }

    /**
     * Production's shape in small: seven venues with terms of the old group, one of them unpublished, one without
     * any old term. Ends on the old vocabulary, every `main_kind` NULL.
     *
     * @return array<string, string> name => venue id
     */
    private function prodShape(): array
    {
        $ids = [];
        foreach (['main', 'lowest', 'none', 'merged', 'cut', 'special'] as $name) {
            $ids[$name] = $this->venue()->id();
        }
        $ids['draft'] = VenueFactory::new()->withoutLocation()->create(['status' => VenueStatus::Unpublished])->id();
        $this->toOldVocabulary();

        $this->oldTerms($ids['main'], ['castle' => true, 'hotel' => false, 'restaurant' => false, 'cinema' => false]);
        $this->oldTerms($ids['lowest'], ['villa' => false, 'tent' => false, 'farm_barn' => false]);
        $this->oldTerms($ids['merged'], ['medieval_castle' => true, 'castle' => false, 'garden_greenhouse' => false, 'tent' => false, 'brewery_winery' => false]);
        $this->oldTerms($ids['cut'], ['hotel' => true, 'restaurant' => false, 'event_hall' => false, 'brewery_winery' => false, 'mountain_hut' => false, 'farm_barn' => false]);
        $this->oldTerms($ids['special'], ['cafe' => true, 'bar_club' => false, 'ship' => false]);
        $this->oldTerms($ids['draft'], ['villa' => false]);

        return $ids;
    }

    private function venue(): Venue
    {
        return VenueFactory::new()->withoutLocation()->create();
    }

    /** From head to the schema before this migration: the 39 old rows are back and no venue has a kind. */
    private function toOldVocabulary(): void
    {
        $this->em->clear();
        $this->migrate('down');
        self::assertSame(39, $this->intOf("SELECT count(*) FROM taxonomy_terms WHERE term_group = 'building'"));
    }

    /**
     * @param array<string, bool> $codes old code => is_main
     */
    private function oldTerms(string $venueId, array $codes): void
    {
        foreach ($codes as $code => $isMain) {
            $this->connection->executeStatement(
                "INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) VALUES (?, 'building', ?, ?)",
                [$venueId, $code, $isMain ? 'true' : 'false'],
            );
        }
    }

    /**
     * @return array{?string, list<string>} the main kind, then the further kinds by code
     */
    private function kindsOf(string $venueId): array
    {
        $main = $this->connection->fetchOne('SELECT main_kind FROM venues WHERE id = ?', [$venueId]);
        /** @var list<string> $further */
        $further = $this->connection->fetchFirstColumn("SELECT term_code FROM venue_terms WHERE venue_id = ? AND term_group = 'kind' ORDER BY term_code", [$venueId]);

        return [\is_string($main) ? $main : null, $further];
    }

    /**
     * @return list<string> `<group>:<code>`, the main term with a `*`
     */
    private function termsOf(string $venueId, string $group): array
    {
        /** @var list<string> $terms */
        $terms = $this->connection->fetchFirstColumn(
            "SELECT term_group || ':' || term_code || CASE WHEN is_main THEN '*' ELSE '' END AS t FROM venue_terms WHERE venue_id = ? AND term_group = ? ORDER BY t",
            [$venueId, $group],
        );

        return $terms;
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

    private function assertAbortsWith(string $metric, int $oldRows = 39): string
    {
        $message = $this->failing(fn () => $this->migrate('up'));

        self::assertStringContainsString('#59 precondition failed: ', $message);
        self::assertStringContainsString($metric, $message);
        $this->assertOldShapeIntact($oldRows);

        return $message;
    }

    private function assertOldShapeIntact(int $oldRows = 39): void
    {
        self::assertSame($oldRows, $this->intOf("SELECT count(*) FROM taxonomy_terms WHERE term_group = 'building'"));
        self::assertSame(22, $this->intOf("SELECT count(*) FROM venue_terms WHERE term_group = 'building'"));
        self::assertSame(self::OLD_GROUPS, $this->groupsOfTheCheck());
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
        $this->connection->createSavepoint('m59');
        try {
            $statements();
        } catch (DbalException $e) {
            $this->connection->rollbackSavepoint('m59');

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
