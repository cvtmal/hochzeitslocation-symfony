<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Invoices (#113, S35).
 *
 * - `company_id` and `deal_id` have no foreign key: they belong to the CRM, which `Billing` must not know. Deleting a
 *   Location therefore keeps its invoices, which hold the name and address they were written with.
 * - `billing_invoices.id` is also our key in the billing system, so a transfer can be repeated.
 * - `reference` and `number` come from the billing system and are set exactly when the invoice is issued.
 * - `billing_customers.reference` is not unique: two Locations may be one customer there.
 * - `paid_rappen` and `open_rappen` have no CHECK: how an overpayment is reported is unknown, and a refused row would
 *   break every nightly refresh.
 */
final class Version20270101024749 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Invoices, their lines and the customers of the billing system (#113)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE billing_customers (
                company_id UUID NOT NULL,
                reference VARCHAR(64) NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_billing_customers PRIMARY KEY (company_id)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE billing_invoices (
                id UUID NOT NULL,
                company_id UUID NOT NULL,
                deal_id UUID DEFAULT NULL,
                customer_name VARCHAR(200) NOT NULL,
                customer_street VARCHAR(150) NOT NULL,
                customer_postcode VARCHAR(10) NOT NULL,
                customer_city VARCHAR(100) NOT NULL,
                customer_email VARCHAR(254) DEFAULT NULL,
                title VARCHAR(80) NOT NULL,
                issued_on DATE NOT NULL,
                due_on DATE NOT NULL,
                state VARCHAR(20) NOT NULL,
                net_rappen BIGINT NOT NULL,
                vat_rappen BIGINT NOT NULL,
                total_rappen BIGINT NOT NULL,
                paid_rappen BIGINT DEFAULT 0 NOT NULL,
                open_rappen BIGINT DEFAULT 0 NOT NULL,
                last_paid_on DATE DEFAULT NULL,
                reference VARCHAR(64) DEFAULT NULL,
                number VARCHAR(50) DEFAULT NULL,
                sent_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                sent_to VARCHAR(254) DEFAULT NULL,
                refreshed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_billing_invoices PRIMARY KEY (id),
                CONSTRAINT uk_billing_invoices_reference UNIQUE (reference),
                CONSTRAINT chk_billing_invoices_state CHECK (state IN ('draft', 'transferring', 'open', 'partly_paid', 'paid', 'cancelled')),
                CONSTRAINT chk_billing_invoices_due_on CHECK (due_on >= issued_on),
                CONSTRAINT chk_billing_invoices_amounts CHECK (net_rappen >= 0 AND vat_rappen >= 0 AND total_rappen >= 0),
                CONSTRAINT chk_billing_invoices_reference CHECK (
                    (state IN ('draft', 'transferring')) = (reference IS NULL) AND (reference IS NULL) = (number IS NULL)
                )
            )
            SQL);
        $this->addSql('CREATE INDEX idx_billing_invoices_state_issued_on ON billing_invoices (state, issued_on)');
        $this->addSql('CREATE INDEX idx_billing_invoices_deal_id ON billing_invoices (deal_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE billing_invoice_lines (
                id UUID NOT NULL,
                invoice_id UUID NOT NULL,
                position SMALLINT NOT NULL,
                text VARCHAR(1000) NOT NULL,
                quantity SMALLINT NOT NULL,
                unit_price_rappen BIGINT NOT NULL,
                vat_basis_points SMALLINT NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_billing_invoice_lines PRIMARY KEY (id),
                CONSTRAINT uk_billing_invoice_lines_invoice_id_position UNIQUE (invoice_id, position),
                CONSTRAINT fk_billing_invoice_lines_invoice_id FOREIGN KEY (invoice_id) REFERENCES billing_invoices (id) ON DELETE CASCADE,
                CONSTRAINT chk_billing_invoice_lines_position CHECK (position BETWEEN 1 AND 20),
                CONSTRAINT chk_billing_invoice_lines_quantity CHECK (quantity BETWEEN 1 AND 999),
                CONSTRAINT chk_billing_invoice_lines_unit_price_rappen CHECK (unit_price_rappen BETWEEN 0 AND 9999999),
                CONSTRAINT chk_billing_invoice_lines_vat_basis_points CHECK (vat_basis_points >= 0)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_billing_invoice_lines_invoice_id ON billing_invoice_lines (invoice_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE billing_invoice_lines');
        $this->addSql('DROP TABLE billing_invoices');
        $this->addSql('DROP TABLE billing_customers');
    }
}
