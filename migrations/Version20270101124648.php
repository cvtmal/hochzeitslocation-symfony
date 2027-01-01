<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Notifications of the back office (#118, S40): one row per text and user, unread while read_at is null.
 * The path CHECK keeps the bell from linking anywhere but the back office.
 */
final class Version20270101124648 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Notifications of the back office (#118)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE admin_notifications (
                id UUID NOT NULL,
                user_id UUID NOT NULL,
                text VARCHAR(200) NOT NULL,
                path VARCHAR(255) NOT NULL,
                read_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_admin_notifications PRIMARY KEY (id),
                CONSTRAINT fk_admin_notifications_user_id FOREIGN KEY (user_id) REFERENCES admin_users (id) ON DELETE CASCADE,
                CONSTRAINT chk_admin_notifications_text CHECK (btrim(text) <> ''),
                CONSTRAINT chk_admin_notifications_path CHECK (path ~ '^/admin(/|$)')
            )
            SQL);

        $this->addSql('CREATE INDEX idx_admin_notifications_user_id ON admin_notifications (user_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE admin_notifications');
    }
}
