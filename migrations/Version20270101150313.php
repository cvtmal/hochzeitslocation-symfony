<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The renewal notice (#127, S41): `crm_renewals`, and the row `renewal_notice` of `crm_email_templates`. Template names
 * are unique, so it stops before any change when staff already have a template named «Hinweis zur Verlängerung».
 * Runbook: docs/operations.md "Renewal notice (#127)". down() deletes every recorded notice.
 */
final class Version20270101150313 extends AbstractMigration
{
    private const string NAME = 'Hinweis zur Verlängerung';

    private const string SUBJECT = 'Verlängerung Ihres Eintrags {venue.name}';

    private const string BODY = <<<'TEXT'
        Guten Tag {contact.first_name}

        Die Laufzeit Ihres Eintrags {venue.name} endet am {contract.end}. Ohne Ihre Kündigung verlängert sie sich:

        - Neue Laufzeit: {contract.next_term}
        - Preis: {contract.price} zzgl. MwSt.
        - Kündbar bis: {contract.cancel_until}

        Möchten Sie alles so weiterführen, müssen Sie nichts tun. Möchten Sie kündigen oder haben Sie Fragen? Antworten Sie einfach auf diese E-Mail.

        Freundliche Grüsse
        TEXT;

    public function getDescription(): string
    {
        return 'renewal-notice: crm_renewals and the template renewal_notice (#127)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM crm_email_templates WHERE name = 'Hinweis zur Verlängerung') THEN
                    RAISE EXCEPTION '#127 precondition failed: a template is already named "Hinweis zur Verlängerung". Nothing was changed. See docs/operations.md "Renewal notice (#127)".';
                END IF;
            END $$
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE crm_renewals (
                id UUID NOT NULL,
                deal_id UUID NOT NULL,
                contract_end_on DATE NOT NULL,
                notice_sent_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                notice_sent_by_id UUID DEFAULT NULL,
                notice_recipient_name VARCHAR(301) DEFAULT NULL,
                notice_recipient_email VARCHAR(254) DEFAULT NULL,
                next_amount_rappen BIGINT DEFAULT NULL,
                cancelled_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                cancelled_by_id UUID DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_crm_renewals PRIMARY KEY (id),
                CONSTRAINT uk_crm_renewals_deal_end UNIQUE (deal_id, contract_end_on),
                CONSTRAINT fk_crm_renewals_deal_id FOREIGN KEY (deal_id) REFERENCES crm_deals (id) ON DELETE CASCADE,
                CONSTRAINT fk_crm_renewals_notice_sent_by_id FOREIGN KEY (notice_sent_by_id) REFERENCES admin_users (id) ON DELETE RESTRICT,
                CONSTRAINT fk_crm_renewals_cancelled_by_id FOREIGN KEY (cancelled_by_id) REFERENCES admin_users (id) ON DELETE RESTRICT,
                CONSTRAINT chk_crm_renewals_amount CHECK (next_amount_rappen >= 0),
                CONSTRAINT chk_crm_renewals_notice CHECK (num_nulls(notice_sent_at, notice_sent_by_id, notice_recipient_name, notice_recipient_email, next_amount_rappen) IN (0, 5)),
                CONSTRAINT chk_crm_renewals_cancelled CHECK (num_nulls(cancelled_at, cancelled_by_id) IN (0, 2))
            )
            SQL);
        $this->addSql('CREATE INDEX idx_crm_renewals_notice_sent_by_id ON crm_renewals (notice_sent_by_id)');
        $this->addSql('CREATE INDEX idx_crm_renewals_cancelled_by_id ON crm_renewals (cancelled_by_id)');

        $this->addSql(
            "INSERT INTO crm_email_templates (id, code, name, subject, body_markdown) VALUES (uuidv7(), 'renewal_notice', :name, :subject, :body)",
            ['name' => self::NAME, 'subject' => self::SUBJECT, 'body' => self::BODY],
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM crm_email_templates WHERE code = 'renewal_notice'");
        $this->addSql('DROP TABLE crm_renewals');
    }
}
