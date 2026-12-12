<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Price page (#67): the timeline type `package_request`, additive, so the old code keeps working on it during a
 * deploy's sync.
 *
 * It takes position 8, after #30's `email_sent`. `down()` deletes the type's entries first, because
 * `crm_activities.type_code` is ON DELETE RESTRICT; their links in `crm_activity_companies` and `crm_activity_deals`
 * go with them (ON DELETE CASCADE).
 */
final class Version20261212212235 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '#67: the package_request activity type';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO crm_activity_types (code, position) VALUES ('package_request', 8)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM crm_activities WHERE type_code = 'package_request'");
        $this->addSql("DELETE FROM crm_activity_types WHERE code = 'package_request'");
    }
}
