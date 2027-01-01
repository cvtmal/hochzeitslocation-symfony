<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The pipeline goes from six phases to five (#115, S37), in one transaction:
 *
 * 1. prints the deals per phase (`#115 pre: <phase> = <n>`) and stops on a phase it does not know;
 * 2. `crm_deals.stage_entered_at`: when the deal entered its phase, from its newest stage change, else `created_at`;
 * 3. deals in `negotiation` move to `offer`; no timeline entry, and `updated_at` stays, because nobody moved them;
 * 4. the row `negotiation` goes, the others stand at 1 to 5.
 *
 * down() brings the row back, not the deals that stood in it: they stay in `offer`. Runbook: docs/operations.md
 * "Deal phases (#115)".
 */
final class Version20270101124750 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'deal-phases: five phases, deals in negotiation move to offer, crm_deals.stage_entered_at (#115)';
    }

    public function up(Schema $schema): void
    {
        // The lock comes before the count, so the printed numbers are the ones the migration works on; lock_timeout
        // turns a long wait into a rollback instead of a hung deploy.
        $this->connection->executeStatement("SET LOCAL lock_timeout = '15s'");
        $this->connection->executeStatement('LOCK TABLE crm_deal_stages, crm_deals IN SHARE ROW EXCLUSIVE MODE');

        foreach ($this->connection->fetchAllKeyValue(<<<'SQL'
            SELECT s.code, count(d.id) AS n
            FROM crm_deal_stages s
            LEFT JOIN crm_deals d ON d.stage_code = s.code
            GROUP BY s.code, s.position
            ORDER BY s.position
            SQL) as $code => $deals) {
            $this->write(\sprintf('#115 pre: %s = %d', $code, $deals));
        }

        $this->addSql(<<<'SQL'
            DO $$
            DECLARE
                unknown_codes TEXT;
            BEGIN
                SELECT string_agg(code, ', ' ORDER BY position) INTO unknown_codes
                FROM crm_deal_stages
                WHERE code NOT IN ('new', 'contacted', 'offer', 'negotiation', 'won', 'lost');
                IF unknown_codes IS NOT NULL THEN
                    RAISE EXCEPTION '#115 precondition failed: unknown phase(s) %. Nothing was changed. See docs/operations.md "Deal phases (#115)".', unknown_codes;
                END IF;
            END $$
            SQL);

        // Before every UPDATE: Postgres refuses an ALTER TABLE on a table with pending trigger events.
        $this->addSql('ALTER TABLE crm_deals ADD COLUMN stage_entered_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL');
        $this->addSql(<<<'SQL'
            UPDATE crm_deals d SET stage_entered_at = COALESCE((
                SELECT MAX(a.occurred_at)
                FROM crm_activity_deals ad
                JOIN crm_activities a ON a.id = ad.activity_id
                WHERE ad.deal_id = d.id AND a.type_code = 'deal_stage_changed'
            ), d.created_at)
            SQL);

        $this->addSql("UPDATE crm_deals SET stage_code = 'offer' WHERE stage_code = 'negotiation'");
        $this->addSql("DELETE FROM crm_deal_stages WHERE code = 'negotiation'");
        // One by one and in this order: uk_crm_deal_stages_position is not deferrable.
        $this->addSql("UPDATE crm_deal_stages SET position = 4 WHERE code = 'won'");
        $this->addSql("UPDATE crm_deal_stages SET position = 5 WHERE code = 'lost'");
    }

    public function down(Schema $schema): void
    {
        $this->write('#115 down: deals that stood in negotiation stay in offer; which ones is not stored.');

        $this->addSql("UPDATE crm_deal_stages SET position = 6 WHERE code = 'lost'");
        $this->addSql("UPDATE crm_deal_stages SET position = 5 WHERE code = 'won'");
        $this->addSql("INSERT INTO crm_deal_stages (code, position, probability, is_won, is_lost) VALUES ('negotiation', 4, 75, FALSE, FALSE)");
        $this->addSql('ALTER TABLE crm_deals DROP COLUMN stage_entered_at');
    }
}
