<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Packages, part 2 of 2 (#65, S19): what the tier still says is copied into the award and the deal's package, then
 * the tier leaves the schema. One transaction that guards itself; a failed postcondition rolls the whole migration
 * back and the deploy stops with the app unchanged (runbook: docs/operations.md § Packages (#65)).
 *
 * Rules, in order:
 * 1. `venues` and `crm_deals` are locked against writers, then every count is read and printed (`#65 pre:`), with
 *    the labels and predicates of the runbook's count query, in its order.
 * 2. A venue whose tier is `empfehlung` or `beliebte_location` gets the award of that name, only where `award` is
 *    still NULL. Its package stays as it is (`free` from part 1): no tier was sold (R-7), so `premium` and
 *    `top_premium` give no package (V8). `updated_at` stays.
 * 3. A deal with the tier `premium` or `top_premium` sells `premium`, only where its `package` is still NULL; any
 *    other tier gives no package (C3).
 * 4. Postconditions: nothing is left unconverted (no venue whose tier is an award without an award, no deal with
 *    the tier `premium` or `top_premium` without a package). Not count equality: on a lane the new code has
 *    written packages and awards between part 1 and part 2 (plan P3).
 * 5. `venues.tier_rank`, chk_venues_tier, `venues.tier`, `venues.awaits_first_publish`, chk_crm_deals_tier and
 *    `crm_deals.tier` are dropped. No index names any of them.
 *
 * Not additive: the old code reads the tier in the seconds between this migration and the rsync (deploy-window
 * exception, see the runbook).
 *
 * down() re-creates the columns, CHECKs, defaults and NOT NULLs as Version20261030114442, Version20261031232837 and
 * Version20261102070544 defined them (`tier_rank` generated again). A venue's tier is its award, else `premium`
 * when its package is `premium`, else `basic`; a deal's tier is `premium` for `premium`, `basic` for `standard`,
 * else NULL; `awaits_first_publish` is false everywhere. It is not complete: `top_premium`, the tiers that became
 * Gratis or a NULL package, and every flag waiting for a first publication come back only from the Neon restore.
 */
final class Version20261213035357 extends AbstractMigration
{
    private const RUNBOOK = 'See docs/operations.md § Packages (#65).';

    /**
     * Label => count query, in the order and with the wording of the runbook's count query (docs/operations.md
     * § Packages (#65), step 1); reported in the deploy log, never guarded.
     */
    public const array REPORTED = [
        'V1 venues' => 'SELECT count(*) FROM venues',
        'V2 venues with tier beliebte_location' => "SELECT count(*) FROM venues WHERE tier = 'beliebte_location'",
        'V3 venues with tier empfehlung' => "SELECT count(*) FROM venues WHERE tier = 'empfehlung'",
        'V4 venues with tier top_premium' => "SELECT count(*) FROM venues WHERE tier = 'top_premium'",
        'V5 venues with tier premium' => "SELECT count(*) FROM venues WHERE tier = 'premium'",
        'V6 venues with tier basic' => "SELECT count(*) FROM venues WHERE tier = 'basic'",
        'V7 venues whose tier is an award' => "SELECT count(*) FROM venues WHERE tier IN ('empfehlung', 'beliebte_location')",
        'V8 venues with tier premium or top_premium, which become Gratis' => "SELECT count(*) FROM venues WHERE tier IN ('premium', 'top_premium')",
        'C1 deals with a tier' => 'SELECT count(*) FROM crm_deals WHERE tier IS NOT NULL',
        'C2 deals with tier premium or top_premium, which sell Premium' => "SELECT count(*) FROM crm_deals WHERE tier IN ('premium', 'top_premium')",
        'C3 deals with another tier, left without a package' => "SELECT count(*) FROM crm_deals WHERE tier IN ('beliebte_location', 'empfehlung', 'basic')",
        'A1 audit rows of a tier change' => "SELECT count(*) FROM admin_audit_log WHERE command = 'App\\Venues\\Command\\ChangeVenueTier' OR (command = 'App\\Venues\\Command\\ChangeVenueBasics' AND jsonb_exists(changes -> 'changed', 'tier'))",
    ];

    /** Code => [meaning, count query]; each must be 0 after the copy, or the migration rolls back. */
    private const POSTCONDITIONS = [
        'P-award' => ['venues whose tier is an award without an award', "SELECT count(*) FROM venues WHERE tier IN ('empfehlung', 'beliebte_location') AND award IS NULL"],
        'P-package' => ['deals with tier premium or top_premium without a package', "SELECT count(*) FROM crm_deals WHERE tier IN ('premium', 'top_premium') AND package IS NULL"],
    ];

    /**
     * Every table the copy reads and writes; locked against writers for the migration's transaction.
     * `admin_audit_log` is only counted for the log, so it is not locked.
     */
    public const array LOCKED = ['venues', 'crm_deals'];

    public function getDescription(): string
    {
        return 'packages: award and deal package copied from the tier; venues.tier, tier_rank, awaits_first_publish and crm_deals.tier dropped (#65)';
    }

    public function up(Schema $schema): void
    {
        // Doctrine opened the transaction before up(). A staff save of a venue or a deal between these reads and
        // the drops would move the counts or slip a tier past the copy. The lock comes before the first count, so
        // the counts are consistent: SHARE ROW EXCLUSIVE lets reads through and makes writers wait the second this
        // migration takes; the later ALTER TABLE takes ACCESS EXCLUSIVE, so readers wait too from there. SET LOCAL
        // bounds every one of those waits: lock_timeout turns a long wait into a rollback instead of a hung deploy.
        $this->connection->executeStatement("SET LOCAL lock_timeout = '15s'");
        $this->connection->executeStatement('LOCK TABLE '.implode(', ', self::LOCKED).' IN SHARE ROW EXCLUSIVE MODE');

        foreach (self::REPORTED as $label => $sql) {
            $this->write(\sprintf('#65 pre: %s = %d', $label, (int) $this->connection->fetchOne($sql)));
        }

        $this->addSql("UPDATE venues SET award = tier WHERE award IS NULL AND tier IN ('empfehlung', 'beliebte_location')");
        $this->addSql("UPDATE crm_deals SET package = 'premium' WHERE package IS NULL AND tier IN ('premium', 'top_premium')");

        $this->addSql($this->postconditions());

        // tier_rank is generated from tier, so it goes first.
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                DROP COLUMN tier_rank,
                DROP CONSTRAINT chk_venues_tier,
                DROP COLUMN tier,
                DROP COLUMN awaits_first_publish
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE crm_deals
                DROP CONSTRAINT chk_crm_deals_tier,
                DROP COLUMN tier
            SQL);
    }

    public function down(Schema $schema): void
    {
        // Not complete (see the class comment): the tier comes back from the package and the award only.
        $this->addSql('ALTER TABLE crm_deals ADD COLUMN tier VARCHAR(20) DEFAULT NULL');
        $this->addSql("UPDATE crm_deals SET tier = CASE package WHEN 'premium' THEN 'premium' WHEN 'standard' THEN 'basic' END");
        $this->addSql("ALTER TABLE crm_deals ADD CONSTRAINT chk_crm_deals_tier CHECK (tier IN ('beliebte_location', 'empfehlung', 'top_premium', 'premium', 'basic'))");

        $this->addSql('ALTER TABLE venues ADD COLUMN tier VARCHAR(20)');
        $this->addSql("UPDATE venues SET tier = COALESCE(award, CASE package WHEN 'premium' THEN 'premium' ELSE 'basic' END)");
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ALTER COLUMN tier SET NOT NULL,
                ADD COLUMN tier_rank SMALLINT NOT NULL GENERATED ALWAYS AS (CASE tier WHEN 'beliebte_location' THEN 1 WHEN 'empfehlung' THEN 2 WHEN 'top_premium' THEN 3 WHEN 'premium' THEN 4 WHEN 'basic' THEN 5 END) STORED,
                ADD CONSTRAINT chk_venues_tier CHECK (tier IN ('beliebte_location', 'empfehlung', 'top_premium', 'premium', 'basic')),
                ADD COLUMN awaits_first_publish BOOLEAN DEFAULT FALSE NOT NULL
            SQL);
    }

    /**
     * Evaluated when the SQL runs, after the copy and before the drops. One RAISE names every failing check as
     * `<code>: expected 0, got <n> (<meaning>)`.
     */
    private function postconditions(): string
    {
        $body = '';
        foreach (self::POSTCONDITIONS as $code => [$meaning, $sql]) {
            $body .= \sprintf(
                "    n := (%s);\n    IF n <> 0 THEN failed := array_append(failed, format('%%s: expected 0, got %%s (%%s)', %s, n, %s)); END IF;\n",
                $sql,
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
                    RAISE EXCEPTION '#65 postcondition failed: %%. Nothing was changed. %s', array_to_string(failed, '; ');
                END IF;
            END
            $$
            SQL, $body, self::RUNBOOK);
    }
}
