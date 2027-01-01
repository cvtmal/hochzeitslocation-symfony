<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The OAuth connection to the billing system, in the one row of `billing_settings`.
 *
 * - Clear text, like `api_token`.
 * - Both tokens are TEXT: nobody documents how long they get.
 * - A connection is stored whole or not at all.
 */
final class Version20270101163035 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'OAuth connection to the billing system';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE billing_settings
                ADD oauth_client_id VARCHAR(255) DEFAULT NULL,
                ADD oauth_client_secret VARCHAR(4096) DEFAULT NULL,
                ADD oauth_access_token TEXT DEFAULT NULL,
                ADD oauth_access_token_expires_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                ADD oauth_refresh_token TEXT DEFAULT NULL,
                ADD oauth_connected_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                ADD CONSTRAINT chk_billing_settings_connection CHECK (num_nulls(oauth_access_token, oauth_access_token_expires_at, oauth_refresh_token, oauth_connected_at) IN (0, 4))
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE billing_settings
                DROP CONSTRAINT chk_billing_settings_connection,
                DROP oauth_client_id,
                DROP oauth_client_secret,
                DROP oauth_access_token,
                DROP oauth_access_token_expires_at,
                DROP oauth_refresh_token,
                DROP oauth_connected_at
            SQL);
    }
}
