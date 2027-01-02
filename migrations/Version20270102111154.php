<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Who started a deal, and whether its name is still the generated one. Additive: the old code keeps working on it
 * during a deploy's sync.
 *
 * A deal has one `CreateDeal` in the audit log, so older deals take their starter from there; one without such a row
 * keeps none. Older names count as typed by hand, because nothing recorded whether they were.
 */
final class Version20270102111154 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'deal-start-open: crm_deals.started_by_id and name_generated';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_deals ADD started_by_id UUID DEFAULT NULL, ADD name_generated BOOLEAN DEFAULT FALSE NOT NULL');
        $this->addSql('ALTER TABLE crm_deals ADD CONSTRAINT fk_crm_deals_started_by_id FOREIGN KEY (started_by_id) REFERENCES admin_users (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX idx_crm_deals_started_by_id ON crm_deals (started_by_id)');
        $this->addSql(<<<'SQL'
            UPDATE crm_deals d
            SET started_by_id = a.actor_id
            FROM admin_audit_log a
            WHERE a.subject_type = 'deal' AND a.subject_id = d.id::text
              AND a.command = 'App\Crm\Command\CreateDeal' AND a.actor_id IS NOT NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_crm_deals_started_by_id');
        $this->addSql('ALTER TABLE crm_deals DROP CONSTRAINT fk_crm_deals_started_by_id');
        $this->addSql('ALTER TABLE crm_deals DROP started_by_id, DROP name_generated');
    }
}
