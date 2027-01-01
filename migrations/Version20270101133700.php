<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * What an automatic task of a deal is for (#120, S39), beside the older `is_renewal`. NULL is every other task, so all
 * rows of today stay as they are. A deal has one `invoice` task ever, done or not, and at most one open task of each
 * kind.
 */
final class Version20270101133700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'deal-win: crm_tasks.kind with its CHECK and two partial unique indexes (#120)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '15s'");
        $this->addSql('ALTER TABLE crm_tasks ADD kind VARCHAR(20) DEFAULT NULL');
        $this->addSql("ALTER TABLE crm_tasks ADD CONSTRAINT chk_crm_tasks_kind CHECK (kind IS NULL OR (kind IN ('invoice', 'renewal_invoice', 'downgrade') AND deal_id IS NOT NULL))");
        $this->addSql("CREATE UNIQUE INDEX uk_crm_tasks_invoice ON crm_tasks (deal_id) WHERE kind = 'invoice'");
        $this->addSql('CREATE UNIQUE INDEX uk_crm_tasks_open_kind ON crm_tasks (deal_id, kind) WHERE done_at IS NULL AND kind IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uk_crm_tasks_open_kind');
        $this->addSql('DROP INDEX uk_crm_tasks_invoice');
        $this->addSql('ALTER TABLE crm_tasks DROP CONSTRAINT chk_crm_tasks_kind');
        $this->addSql('ALTER TABLE crm_tasks DROP COLUMN kind');
    }
}
