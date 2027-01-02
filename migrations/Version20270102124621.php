<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A task without an assignee belongs to everybody: the tasks the system writes on a deal without a «Zuständig». The old
 * code keeps working on it during a deploy's sync, because it still names somebody.
 *
 * `down()` gives those tasks to the oldest active admin. Without one it fails at NOT NULL while such a task exists.
 */
final class Version20270102124621 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'self-signup: crm_tasks.assignee_id may be empty, which means everybody';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_tasks ALTER assignee_id DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE crm_tasks SET assignee_id = (
                SELECT id FROM admin_users WHERE role = 'admin' AND is_active ORDER BY created_at, id LIMIT 1
            ) WHERE assignee_id IS NULL
            SQL);
        $this->addSql('ALTER TABLE crm_tasks ALTER assignee_id SET NOT NULL');
    }
}
