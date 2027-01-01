<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The offer e-mail (#119, S38): `crm_deal_offers`, and `crm_email_templates.code` with the row `offer`. Template names
 * are unique, so it stops before any change when staff already have a template named «Angebot mit Link». Runbook:
 * docs/operations.md "Offers (#119)". down() deletes every sent offer.
 */
final class Version20270101133549 extends AbstractMigration
{
    private const string NAME = 'Angebot mit Link';

    private const string SUBJECT = 'Unser Angebot für {venue.name}';

    private const string BODY = <<<'TEXT'
        Guten Tag {contact.first_name}

        Gerne senden wir Ihnen unser Angebot für {venue.name}:

        - Paket: {offer.package}
        - Preis: {offer.price} zzgl. MwSt.
        - Laufzeit: {offer.term}

        Unter diesem Link sehen Sie das Angebot und können es annehmen:

        [Angebot ansehen und annehmen]({offer.link})

        Haben Sie Fragen? Antworten Sie einfach auf diese E-Mail.

        Freundliche Grüsse
        TEXT;

    public function getDescription(): string
    {
        return 'offer-email: crm_deal_offers, crm_email_templates.code and the template offer (#119)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM crm_email_templates WHERE name = 'Angebot mit Link') THEN
                    RAISE EXCEPTION '#119 precondition failed: a template is already named "Angebot mit Link". Nothing was changed. See docs/operations.md "Offers (#119)".';
                END IF;
            END $$
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE crm_deal_offers (
                id UUID NOT NULL,
                deal_id UUID NOT NULL,
                token VARCHAR(43) NOT NULL,
                package VARCHAR(20) NOT NULL,
                amount_rappen BIGINT NOT NULL,
                recipient_name VARCHAR(301) NOT NULL,
                recipient_email VARCHAR(254) NOT NULL,
                sent_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                sent_by_id UUID NOT NULL,
                expires_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                replaced_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                confirmed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                confirmation JSONB DEFAULT '{}' NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_crm_deal_offers PRIMARY KEY (id),
                CONSTRAINT uk_crm_deal_offers_token UNIQUE (token),
                CONSTRAINT fk_crm_deal_offers_deal_id FOREIGN KEY (deal_id) REFERENCES crm_deals (id) ON DELETE CASCADE,
                CONSTRAINT fk_crm_deal_offers_sent_by_id FOREIGN KEY (sent_by_id) REFERENCES admin_users (id) ON DELETE RESTRICT,
                CONSTRAINT chk_crm_deal_offers_package CHECK (package IN ('standard', 'premium')),
                CONSTRAINT chk_crm_deal_offers_amount CHECK (amount_rappen >= 0),
                CONSTRAINT chk_crm_deal_offers_confirmation CHECK (jsonb_typeof(confirmation) = 'object')
            )
            SQL);
        $this->addSql('CREATE INDEX idx_crm_deal_offers_deal_id ON crm_deal_offers (deal_id)');
        $this->addSql('CREATE INDEX idx_crm_deal_offers_sent_by_id ON crm_deal_offers (sent_by_id)');
        $this->addSql('CREATE UNIQUE INDEX uk_crm_deal_offers_open ON crm_deal_offers (deal_id) WHERE replaced_at IS NULL');

        $this->addSql('ALTER TABLE crm_email_templates ADD COLUMN code VARCHAR(40) DEFAULT NULL');
        $this->addSql('ALTER TABLE crm_email_templates ADD CONSTRAINT uk_crm_email_templates_code UNIQUE (code)');
        $this->addSql(
            "INSERT INTO crm_email_templates (id, code, name, subject, body_markdown) VALUES (uuidv7(), 'offer', :name, :subject, :body)",
            ['name' => self::NAME, 'subject' => self::SUBJECT, 'body' => self::BODY],
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM crm_email_templates WHERE code = 'offer'");
        $this->addSql('ALTER TABLE crm_email_templates DROP COLUMN code');
        $this->addSql('DROP TABLE crm_deal_offers');
    }
}
