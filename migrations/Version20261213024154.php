<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Landing pages, part 2 of 2 (#66, S21): v1's landing texts move from `content_blocks` into the pages of
 * `landing_pages`, then every row under `landing.%` leaves `content_blocks` (nothing reads them any more). One
 * transaction that guards itself; any RAISE rolls the whole migration back and the deploy stops with the app
 * unchanged (runbook: docs/operations.md "Landing pages (#66)").
 *
 * Rules, in order:
 * 1. `content_blocks` and `landing_pages` are locked against writers, then every count is read and printed
 *    (`#66 pre:`).
 * 2. Only locale `de` is carried. `landing.canton.<code>.<field>` goes to the region page whose region's rule is
 *    exactly the one canton `<code>`, without municipalities and circles (zh → zuerich; sg is part of a larger
 *    rule and is not carried); `landing.kind.<kind>.<field>` goes to the page of KIND_PAGES. The fields
 *    `intro`, `title` and `description` become `intro`, `title` and `meta_description`, trimmed, and only into a
 *    field that is still NULL; a blank body (spaces, tabs, line breaks) is skipped. `updated_at` stays.
 * 3. Precondition G1 aborts when a text it would carry is longer than its column. Nothing is cut.
 * 4. Every row under `landing.%` is deleted: carried or not, town texts, `landing.building.%` (#59 left them),
 *    kinds without a page, other locales.
 * 5. Postconditions abort the same way: no row under `landing.%` is left, the other rows of `content_blocks` are
 *    the ones before, and exactly the carried texts were filled in.
 *
 * Not additive: the old code reads the deleted rows in the seconds between this migration and the rsync; it then
 * shows the pages without their texts (deploy-window exception, see the runbook).
 *
 * down() changes nothing: the deleted rows cannot be restored from the database, and the carried texts stay in
 * `landing_pages` (whose own down() drops them). The old rows come only from the Neon restore.
 */
final class Version20261213024154 extends AbstractMigration
{
    private const RUNBOOK = 'See docs/operations.md "Landing pages (#66)".';

    /**
     * Kind of v1's kind pages => slug of its landing page. A kind without a page here (hotel, industrial_loft,
     * garden_pavilion, mountain_lodge, monastery_chapel) carries nothing.
     */
    private const KIND_PAGES = [
        'hall' => 'hochzeitssaal',
        'farm_barn' => 'bauernhof-scheune',
        'castle' => 'schloss',
        'restaurant' => 'restaurant',
        'winery' => 'weingut',
        'villa' => 'villa',
        'ship' => 'schiff',
        'special' => 'besondere-locations',
    ];

    /** Old field (the last part of the key) => column of `landing_pages`. */
    private const FIELDS = [
        'intro' => 'intro',
        'title' => 'title',
        'description' => 'meta_description',
    ];

    /** Code => [meaning, count query]; aborts the migration when its count is above 0. */
    private const GUARDS = [
        'G1' => ['carried texts longer than their column', 'SELECT count(*) FROM {carried} c JOIN information_schema.columns ic ON ic.table_schema = current_schema() AND ic.table_name = \'landing_pages\' AND ic.column_name = c.col WHERE char_length(c.body) > ic.character_maximum_length'],
    ];

    /**
     * Code => [label, LIKE pattern of its rows, carries]; printed as `<rows> rows, <carried> carried`, never
     * guarded. The patterns do not overlap; R5 is every other row under `landing.%`.
     */
    private const REPORTED = [
        'R1' => ['landing.canton.%', 'landing.canton.%', true],
        'R2' => ['landing.kind.%', 'landing.kind.%', true],
        'R3' => ['landing.town.%', 'landing.town.%', false],
        'R4' => ['landing.building.%', 'landing.building.%', false],
    ];

    /** Every table the move reads and writes; locked against writers for the migration's transaction. */
    public const array LOCKED = ['content_blocks', 'landing_pages'];

    public function getDescription(): string
    {
        return 'landing-pages: v1 landing texts carried into landing_pages, every content_blocks row under landing.% deleted (#66)';
    }

    public function up(Schema $schema): void
    {
        // Doctrine opened the transaction before up(). A staff save of a text between these reads and the
        // postconditions would move the counts and roll an unattended deploy back for nothing. SHARE ROW EXCLUSIVE
        // lets reads through and makes writers wait the second this migration takes; lock_timeout turns a long wait
        // into a rollback instead of a hung deploy.
        $this->connection->executeStatement("SET LOCAL lock_timeout = '15s'");
        $this->connection->executeStatement('LOCK TABLE '.implode(', ', self::LOCKED).' IN SHARE ROW EXCLUSIVE MODE');

        $pre = [];
        foreach (self::GUARDS as $code => [$meaning, $sql]) {
            $pre[$code] = (int) $this->connection->fetchOne($this->expand($sql));
            $this->write(\sprintf('#66 pre: %s %s = %d', $code, $meaning, $pre[$code]));
        }
        $carriedTotal = 0;
        foreach (self::REPORTED as $code => [$label, $pattern, $carries]) {
            $rows = (int) $this->connection->fetchOne('SELECT count(*) FROM content_blocks WHERE key LIKE ?', [$pattern]);
            $carried = $carries ? (int) $this->connection->fetchOne($this->expand('SELECT count(*) FROM {carried} c WHERE c.key LIKE ?'), [$pattern]) : 0;
            $carriedTotal += $carried;
            $this->write(\sprintf('#66 pre: %s %s = %d rows, %d carried', $code, $label, $rows, $carried));
        }
        $other = (int) $this->connection->fetchOne("SELECT count(*) FROM content_blocks WHERE key LIKE 'landing.%' AND key NOT LIKE 'landing.canton.%' AND key NOT LIKE 'landing.kind.%' AND key NOT LIKE 'landing.town.%' AND key NOT LIKE 'landing.building.%'");
        $this->write(\sprintf('#66 pre: R5 other rows under landing.%% = %d rows, 0 carried', $other));

        $kept = (int) $this->connection->fetchOne("SELECT count(*) FROM content_blocks WHERE key NOT LIKE 'landing.%'");
        $filled = (int) $this->connection->fetchOne($this->filledFields());

        $this->addSql($this->preconditions());

        foreach (self::FIELDS as $column) {
            $this->addSql($this->expand(\sprintf(
                "UPDATE landing_pages p SET %1\$s = c.body FROM {carried} c WHERE c.page_id = p.id AND c.col = '%1\$s' AND p.%1\$s IS NULL",
                $column,
            )));
        }
        $this->addSql("DELETE FROM content_blocks WHERE key LIKE 'landing.%'");

        $this->addSql($this->postconditions([
            'P-left' => [0, "SELECT count(*) FROM content_blocks WHERE key LIKE 'landing.%'"],
            'P-kept' => [$kept, "SELECT count(*) FROM content_blocks WHERE key NOT LIKE 'landing.%'"],
            'P-texts' => [$filled + $carriedTotal, $this->filledFields()],
        ]));
    }

    public function down(Schema $schema): void
    {
        // Nothing to undo in the schema; the deleted rows come only from the Neon restore (see the class comment).
        $this->write('#66 down: the content_blocks rows under landing.% cannot be restored here; restore them from Neon. The carried texts stay in landing_pages.');
    }

    /** Fills the placeholders of a query of this class. */
    private function expand(string $sql): string
    {
        return strtr($sql, ['{carried}' => $this->carried()]);
    }

    /**
     * The texts rule 2 carries, as `(key, page_id, col, body)`: a `de` row of a page this migration knows, a field
     * of FIELDS, a body that is not blank, a target field that is still NULL. A page's region has one rule, so a
     * field of a page has at most one source row.
     */
    private function carried(): string
    {
        $kinds = [];
        foreach (self::KIND_PAGES as $kind => $slug) {
            $kinds[] = \sprintf("('%s', '%s')", $kind, $slug);
        }
        $fields = [];
        $empty = [];
        foreach (self::FIELDS as $field => $column) {
            $fields[] = \sprintf("('%s', '%s')", $field, $column);
            $empty[] = \sprintf("(f.col = '%1\$s' AND p.%1\$s IS NULL)", $column);
        }

        return \sprintf(<<<'SQL'
            (SELECT b.key, p.id AS page_id, f.col, btrim(b.body_markdown, E' \t\r\n') AS body
            FROM (
                SELECT 'canton.' || (r.rule -> 'cantons' ->> 0) AS prefix, lp.id AS page_id
                FROM landing_pages lp
                JOIN regions r ON r.id = lp.region_id
                WHERE lp.type = 'region'
                    AND jsonb_array_length(r.rule -> 'cantons') = 1
                    AND r.rule -> 'municipalities' = '[]'::jsonb
                    AND r.rule -> 'circles' = '[]'::jsonb
                UNION ALL
                SELECT 'kind.' || k.kind, lp.id
                FROM (VALUES %s) k (kind, slug)
                JOIN landing_pages lp ON lp.slug = k.slug
            ) t
            JOIN (VALUES %s) f (field, col) ON TRUE
            JOIN content_blocks b ON b.key = 'landing.' || t.prefix || '.' || f.field AND b.locale = 'de'
            JOIN landing_pages p ON p.id = t.page_id
            WHERE btrim(b.body_markdown, E' \t\r\n') <> '' AND (%s))
            SQL, implode(', ', $kinds), implode(', ', $fields), implode(' OR ', $empty));
    }

    /** The number of text fields of FIELDS that are not NULL, over all pages. */
    private function filledFields(): string
    {
        $counts = [];
        foreach (self::FIELDS as $column) {
            $counts[] = \sprintf('count(%s)', $column);
        }

        return 'SELECT '.implode(' + ', $counts).' FROM landing_pages';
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
                    RAISE EXCEPTION '#66 precondition failed: %%. Nothing was changed. %s', array_to_string(failed, '; ');
                END IF;
            END
            $$
            SQL, $checks, self::RUNBOOK);
    }

    /**
     * @param array<string, array{int, string}> $checks code => [expected count, count query]
     */
    private function postconditions(array $checks): string
    {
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
                    RAISE EXCEPTION '#66 postcondition failed: %%. Nothing was changed. %s', array_to_string(failed, '; ');
                END IF;
            END
            $$
            SQL, $body, self::RUNBOOK);
    }
}
