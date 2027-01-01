<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Offer confirmation (#124): the timeline type `offer_confirmed`, additive, so the old code keeps working on it during
 * a deploy's sync.
 *
 * It takes position 9, after #67's `package_request`. `down()` deletes the type's entries first, because
 * `crm_activities.type_code` is ON DELETE RESTRICT; their links in `crm_activity_companies` and `crm_activity_deals`
 * go with them (ON DELETE CASCADE).
 */
final class Version20270101144607 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '#124: the offer_confirmed activity type';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO crm_activity_types (code, position) VALUES ('offer_confirmed', 9)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM crm_activities WHERE type_code = 'offer_confirmed'");
        $this->addSql("DELETE FROM crm_activity_types WHERE code = 'offer_confirmed'");
    }
}
