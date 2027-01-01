<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The settings of the billing system (#112, S34): the access token and the ids of the account, one row per system.
 *
 * - `system` is the key, and its CHECK keeps the table to one row while there is one system.
 * - `api_token` is clear text on the owner's word.
 * - Every setting may be NULL: «not set yet» is a valid state, and no row means that nothing is set.
 */
final class Version20270101021947 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Settings of the billing system (#112)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE billing_settings (
                system VARCHAR(20) NOT NULL,
                api_token VARCHAR(4096) DEFAULT NULL,
                api_token_stored_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                user_id INTEGER DEFAULT NULL,
                language_id INTEGER DEFAULT NULL,
                bank_account_id INTEGER DEFAULT NULL,
                currency_id INTEGER DEFAULT NULL,
                payment_type_id INTEGER DEFAULT NULL,
                account_id INTEGER DEFAULT NULL,
                tax_id INTEGER DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_billing_settings PRIMARY KEY (system),
                CONSTRAINT chk_billing_settings_system CHECK (system IN ('bexio')),
                CONSTRAINT chk_billing_settings_ids CHECK (user_id > 0 AND language_id > 0 AND bank_account_id > 0 AND currency_id > 0 AND payment_type_id > 0 AND account_id > 0 AND tax_id > 0)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE billing_settings');
    }
}
