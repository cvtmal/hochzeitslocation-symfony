<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Venue kinds, part 2 of 2 (#59, S18): every venue is re-keyed from its terms of the old group `building` to a
 * Haupt-Art (`venues.main_kind`) and up to three weitere Arten (terms of the group `kind`); then the old group
 * leaves `venue_terms`, `taxonomy_terms` and chk_taxonomy_terms_term_group. One transaction that guards itself; any
 * RAISE rolls the whole migration back and the deploy stops with the app unchanged (runbook: docs/operations.md
 * "Venue kinds (#59)").
 *
 * Rules, in order:
 * 1. The tables of the re-keying are locked against writers, then every count is read and printed (`#59 pre:`).
 * 2. Preconditions abort (one message listing every failing metric): G1 a venue that has an old term and a main
 *    kind already, G2 a venue without a main kind that has a `kind` term already, G3 an old code the table
 *    BUILDINGS does not know. Nothing is overwritten or guessed.
 * 3. `main_kind`, only where it is NULL: the kind of the venue's `is_main` term of the old group; without one, of
 *    its old term with the lowest `position`; without any old term, `special`. `updated_at` stays (the pages
 *    change with the deploy, not with this row).
 * 4. Weitere Arten: the distinct kinds of the venue's old terms, without its main kind and without `special`, at
 *    most three, in the order of the old terms' `position`.
 * 5. A venue with the old term `forest_hut` gets the `setting` term `countryside` if it lacks it (never as main).
 * 6. The old group's rows are deleted from `venue_terms` and `taxonomy_terms`; the CHECK is re-added without it.
 * 7. Postconditions, with exact pre/post arithmetic where a count is known, abort the same way.
 *
 * No Stil is derived (S14: nothing is inferred). `content_blocks` rows under `landing.building.%` are counted and
 * left alone: nothing reads them any more. `taxonomy_terms.primary_position` stays as a column.
 *
 * Not additive: the old code reads the old group in the seconds between this migration and the rsync
 * (deploy-window exception, see the runbook).
 *
 * down() restores the vocabulary exactly (39 rows with their positions, the CHECK of part 1) and rebuilds one old
 * term per kind through PRINCIPAL, the main kind as `is_main`; then it deletes the venues' `kind` terms and sets
 * every `main_kind` to NULL. The re-keying is many-to-one, so it is not complete: old codes that shared a kind do
 * not come back, `monastery_chapel` and `special` both return as `experience_creative`, a fourth and later kind
 * cut by rule 4 is gone, and the `countryside` terms of rule 5 stay. The exact old terms come only from the Neon
 * restore. up() after down() gives the same kinds again (`monastery_chapel`, which up() never writes, excepted).
 */
final class Version20261212204830 extends AbstractMigration
{
    private const RUNBOOK = 'See docs/operations.md "Venue kinds (#59)".';

    /**
     * The 39 codes of the old group in their `position` order (1..39): code => [kind, primary_position]. The
     * re-keying table of the cycle (research E4); down() seeds the rows again from it.
     */
    private const BUILDINGS = [
        'bar_club' => ['special', 1],
        'farm_barn' => ['farm_barn', 10],
        'mountain_hut' => ['mountain_lodge', 11],
        'brewery_winery' => ['winery', null],
        'medieval_castle' => ['castle', null],
        'cafe' => ['special', null],
        'casino' => ['special', null],
        'digital_venue' => ['special', null],
        'experience_creative' => ['special', null],
        'event_hall' => ['hall', null],
        'event_venue' => ['special', 2],
        'factory_hall' => ['industrial_loft', null],
        'mobile_venue' => ['special', null],
        'leisure_facility' => ['special', null],
        'gallery_studio' => ['special', null],
        'garden_greenhouse' => ['garden_pavilion', null],
        'hangar_shipyard' => ['special', null],
        'historic_site' => ['special', null],
        'wedding_venue' => ['special', 3],
        'cave_fortress' => ['special', null],
        'hotel' => ['hotel', 4],
        'cinema' => ['special', null],
        'congress_centre' => ['special', 8],
        'cultural_centre' => ['villa', null],
        'exhibition_hall' => ['special', null],
        'museum' => ['special', null],
        'open_air' => ['special', null],
        'party_room' => ['special', 5],
        'restaurant' => ['restaurant', 6],
        'ship' => ['ship', null],
        'castle' => ['castle', 7],
        'seminar_room' => ['special', null],
        'meeting_room' => ['special', null],
        'theatre' => ['special', null],
        'tram_train_bus' => ['special', null],
        'villa' => ['villa', null],
        'forest_hut' => ['restaurant', 9],
        'tent' => ['garden_pavilion', null],
        'guild_hall' => ['special', null],
    ];

    /** Kind => the old code down() gives it back as (the principal inverse of BUILDINGS). */
    private const PRINCIPAL = [
        'hall' => 'event_hall',
        'restaurant' => 'restaurant',
        'hotel' => 'hotel',
        'castle' => 'castle',
        'farm_barn' => 'farm_barn',
        'winery' => 'brewery_winery',
        'villa' => 'villa',
        'ship' => 'ship',
        'industrial_loft' => 'factory_hall',
        'garden_pavilion' => 'garden_greenhouse',
        'mountain_lodge' => 'mountain_hut',
        'monastery_chapel' => 'experience_creative',
        'special' => 'experience_creative',
    ];

    /**
     * Code => [meaning, count query]; each aborts the migration when its count is above 0. In the queries,
     * `{kinds}` is the table BUILDINGS as `m (code, kind, …)` and `{main_kind}` the kind of venue `v`'s main old
     * term (rule 3), NULL without an old term.
     */
    private const GUARDS = [
        'G1' => ['venues with a building term and a main kind already', "SELECT count(*) FROM venues v WHERE v.main_kind IS NOT NULL AND EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'building')"],
        'G2' => ['venues without a main kind that have a kind term already', "SELECT count(*) FROM venues v WHERE v.main_kind IS NULL AND EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'kind')"],
        'G3' => ['building codes outside the re-keying table', "SELECT count(*) FROM taxonomy_terms t WHERE t.term_group = 'building' AND NOT EXISTS (SELECT 1 FROM {kinds} WHERE m.code = t.code)"],
    ];

    /** Code => [meaning, count query]; reported in the deploy log, never guarded. R1 and R3 feed the postconditions. */
    private const REPORTED = [
        'R1' => ['venues', 'SELECT count(*) FROM venues'],
        'R2' => ['venues without a building term', "SELECT count(*) FROM venues v WHERE NOT EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'building')"],
        'R3' => ['venues whose main kind is special afterwards', "SELECT count(*) FROM venues v WHERE COALESCE(v.main_kind, {main_kind}, 'special') = 'special'"],
        'R4' => ['published venues without a main building term', "SELECT count(*) FROM venues v WHERE v.status = 'published' AND NOT EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'building' AND x.is_main)"],
        'R5' => ['content_blocks rows under landing.building.%', "SELECT count(*) FROM content_blocks WHERE key LIKE 'landing.building.%'"],
    ];

    /**
     * Label => count, one row per old code that decides a Haupt-Art (rule 3), in the old `position` order:
     * `main <code> -> <kind>`. Reported after REPORTED, never guarded.
     */
    private const REPORTED_MAIN_CODES = <<<'SQL'
        SELECT 'main ' || b.code || ' -> ' || b.kind AS label, count(*) AS venues
        FROM venues v
        JOIN LATERAL {main_building} b ON TRUE
        GROUP BY b.code, b.kind, b.position
        ORDER BY b.position
        SQL;

    /**
     * Every table the re-keying reads and writes; locked against writers for the migration's transaction.
     * `content_blocks` is only counted for the log, so it is not locked.
     */
    public const array LOCKED = ['venues', 'venue_terms', 'taxonomy_terms'];

    public function getDescription(): string
    {
        return 'venue-kinds: venues re-keyed from the group building to main_kind and kind terms; the group building is removed (#59)';
    }

    public function up(Schema $schema): void
    {
        // Doctrine opened the transaction before up(). A staff save of a venue's terms between these reads and
        // the postconditions would move the counts and roll an unattended deploy back for nothing, or slip a term
        // past the re-keying. The lock comes before the first count, so the counts are consistent: SHARE ROW
        // EXCLUSIVE lets reads through and makes writers wait the second this migration takes; the later ALTER
        // TABLE takes ACCESS EXCLUSIVE on taxonomy_terms, so readers wait too from there. SET LOCAL bounds every
        // one of those waits: lock_timeout turns a long wait into a rollback instead of a hung deploy.
        $this->connection->executeStatement("SET LOCAL lock_timeout = '15s'");
        $this->connection->executeStatement('LOCK TABLE '.implode(', ', self::LOCKED).' IN SHARE ROW EXCLUSIVE MODE');

        $pre = [];
        foreach (self::GUARDS + self::REPORTED as $code => [$meaning, $sql]) {
            $pre[$code] = (int) $this->connection->fetchOne($this->expand($sql));
            $this->write(\sprintf('#59 pre: %s = %d', $code.' '.$meaning, $pre[$code]));
        }
        foreach ($this->connection->fetchAllKeyValue($this->expand(self::REPORTED_MAIN_CODES)) as $label => $venues) {
            $this->write(\sprintf('#59 pre: %s = %d', $label, (int) $venues));
        }

        $this->addSql($this->preconditions());

        $this->addSql($this->expand("UPDATE venues v SET main_kind = COALESCE({main_kind}, 'special') WHERE v.main_kind IS NULL"));
        $this->addSql($this->expand(<<<'SQL'
            INSERT INTO venue_terms (venue_id, term_group, term_code, is_main)
            SELECT k.venue_id, 'kind', k.kind, FALSE
            FROM (
                SELECT vt.venue_id, m.kind, row_number() OVER (PARTITION BY vt.venue_id ORDER BY min(t.position)) AS place
                FROM venue_terms vt
                JOIN taxonomy_terms t ON t.term_group = vt.term_group AND t.code = vt.term_code
                JOIN {kinds} ON m.code = vt.term_code
                JOIN venues v ON v.id = vt.venue_id
                WHERE vt.term_group = 'building' AND m.kind <> 'special' AND m.kind <> v.main_kind
                GROUP BY vt.venue_id, m.kind
            ) k
            WHERE k.place <= 3
            SQL));
        $this->addSql(<<<'SQL'
            INSERT INTO venue_terms (venue_id, term_group, term_code, is_main)
            SELECT vt.venue_id, 'setting', 'countryside', FALSE
            FROM venue_terms vt
            WHERE vt.term_group = 'building' AND vt.term_code = 'forest_hut'
            ON CONFLICT (venue_id, term_group, term_code) DO NOTHING
            SQL);

        // fk_venue_terms_term is ON DELETE RESTRICT, so the venues' terms go first.
        $this->addSql("DELETE FROM venue_terms WHERE term_group = 'building'");
        $this->addSql("DELETE FROM taxonomy_terms WHERE term_group = 'building'");
        $this->addSql('ALTER TABLE taxonomy_terms DROP CONSTRAINT chk_taxonomy_terms_term_group');
        $this->addSql(<<<'SQL'
            ALTER TABLE taxonomy_terms
                ADD CONSTRAINT chk_taxonomy_terms_term_group CHECK (term_group IN ('setting', 'kind', 'style', 'suitable_for', 'infrastructure', 'furniture', 'technology', 'surroundings', 'ceremony', 'amenity', 'dining', 'vendor', 'usage', 'language'))
            SQL);

        $this->addSql($this->postconditions($pre));
    }

    public function down(Schema $schema): void
    {
        // Not complete (see the class comment): the vocabulary comes back exactly, the venues' terms only as one
        // old code per kind. The exact old terms come only from the Neon restore.
        $this->addSql('ALTER TABLE taxonomy_terms DROP CONSTRAINT chk_taxonomy_terms_term_group');
        $this->addSql(<<<'SQL'
            ALTER TABLE taxonomy_terms
                ADD CONSTRAINT chk_taxonomy_terms_term_group CHECK (term_group IN ('setting', 'building', 'kind', 'style', 'suitable_for', 'infrastructure', 'furniture', 'technology', 'surroundings', 'ceremony', 'amenity', 'dining', 'vendor', 'usage', 'language'))
            SQL);
        $this->addSql(\sprintf(
            "INSERT INTO taxonomy_terms (term_group, code, position, primary_position) SELECT 'building', m.code, m.position, m.primary_position FROM %s",
            $this->kinds(),
        ));

        $principal = [];
        foreach (self::PRINCIPAL as $kind => $code) {
            $principal[] = \sprintf("('%s', '%s')", $kind, $code);
        }
        $principal = '(VALUES '.implode(', ', $principal).') p (kind, code)';

        $this->addSql(\sprintf(
            "INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) SELECT v.id, 'building', p.code, TRUE FROM venues v JOIN %s ON p.kind = v.main_kind",
            $principal,
        ));
        // Two kinds can share an old code (monastery_chapel and special), and a kind term can repeat the main one's.
        $this->addSql(\sprintf(
            "INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) SELECT DISTINCT vt.venue_id, 'building', p.code, FALSE FROM venue_terms vt JOIN %s ON p.kind = vt.term_code WHERE vt.term_group = 'kind' ON CONFLICT (venue_id, term_group, term_code) DO NOTHING",
            $principal,
        ));
        $this->addSql("DELETE FROM venue_terms WHERE term_group = 'kind'");
        $this->addSql('UPDATE venues SET main_kind = NULL WHERE main_kind IS NOT NULL');
    }

    /** Fills the placeholders of a query of this class. */
    private function expand(string $sql): string
    {
        return strtr($sql, [
            '{kinds}' => $this->kinds(),
            '{main_kind}' => $this->mainBuilding('m.kind'),
            '{main_building}' => $this->mainBuilding('m.code, m.kind, t.position'),
        ]);
    }

    /** BUILDINGS as a table expression `m (code, kind, position, primary_position)`. */
    private function kinds(): string
    {
        $rows = [];
        $position = 0;
        foreach (self::BUILDINGS as $code => [$kind, $primaryPosition]) {
            $rows[] = \sprintf("('%s', '%s', %d, %s)", $code, $kind, ++$position, $primaryPosition ?? 'NULL');
        }

        return '(VALUES '.implode(', ', $rows).') m (code, kind, position, primary_position)';
    }

    /**
     * Rule 3 as a subquery on venue `v`: its `is_main` term of the old group, else the one with the lowest
     * position; no row without an old term.
     */
    private function mainBuilding(string $columns): string
    {
        return \sprintf(
            "(SELECT %s FROM venue_terms vt JOIN taxonomy_terms t ON t.term_group = vt.term_group AND t.code = vt.term_code JOIN %s ON m.code = vt.term_code WHERE vt.venue_id = v.id AND vt.term_group = 'building' ORDER BY vt.is_main DESC, t.position LIMIT 1)",
            $columns,
            $this->kinds(),
        );
    }

    /**
     * Evaluated when the SQL runs, so the deploy aborts on the data it would change. One RAISE names every failing
     * metric as `<code> = <count> (<meaning>)`.
     */
    private function preconditions(): string
    {
        $checks = '';
        foreach (self::GUARDS as $code => [$meaning, $sql]) {
            $checks .= \sprintf(
                "    n := (%s);\n    IF n > 0 THEN failed := array_append(failed, format('%%s = %%s (%%s)', %s, n, %s)); END IF;\n",
                $this->expand($sql),
                $this->connection->quote($code),
                $this->connection->quote($meaning),
            );
        }

        return \sprintf(<<<'SQL'
            DO $$
            DECLARE
                n bigint;
                failed text[] := '{}';
            BEGIN
            %s
                IF cardinality(failed) > 0 THEN
                    RAISE EXCEPTION '#59 precondition failed: %%. Nothing was changed. %s', array_to_string(failed, '; ');
                END IF;
            END
            $$
            SQL, $checks, self::RUNBOOK);
    }

    /**
     * @param array<string, int> $pre
     */
    private function postconditions(array $pre): string
    {
        $checks = [
            'P-venues' => [$pre['R1'], 'SELECT count(*) FROM venues'],
            'P-main' => [0, 'SELECT count(*) FROM venues WHERE main_kind IS NULL'],
            'P-special' => [$pre['R3'], "SELECT count(*) FROM venues WHERE main_kind = 'special'"],
            'P-kinds' => [0, "SELECT count(*) FROM (SELECT venue_id FROM venue_terms WHERE term_group = 'kind' GROUP BY venue_id HAVING count(*) > 3) x"],
            'P-kind-is-main' => [0, "SELECT count(*) FROM venue_terms vt JOIN venues v ON v.id = vt.venue_id WHERE vt.term_group = 'kind' AND vt.term_code = v.main_kind"],
            'P-venue-terms' => [0, "SELECT count(*) FROM venue_terms WHERE term_group = 'building'"],
            'P-terms' => [0, "SELECT count(*) FROM taxonomy_terms WHERE term_group = 'building'"],
        ];

        $body = '';
        foreach ($checks as $code => [$expected, $sql]) {
            $body .= \sprintf(
                "    n := (%s);\n    IF n <> %d THEN failed := array_append(failed, format('%%s: expected %%s, got %%s', %s, %d, n)); END IF;\n",
                $sql,
                $expected,
                $this->connection->quote($code),
                $expected,
            );
        }

        return \sprintf(<<<'SQL'
            DO $$
            DECLARE
                n bigint;
                failed text[] := '{}';
            BEGIN
            %s
                IF cardinality(failed) > 0 THEN
                    RAISE EXCEPTION '#59 postcondition failed: %%. Nothing was changed. %s', array_to_string(failed, '; ');
                END IF;
            END
            $$
            SQL, $body, self::RUNBOOK);
    }
}
