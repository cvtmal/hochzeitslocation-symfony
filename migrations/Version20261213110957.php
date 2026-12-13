<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Landing page slug history (#76, D-033): a former slug of a landing page, so its old address
 * answers a 301 to the current one. A history slug is unique across all pages and has the
 * form of chk_landing_pages_slug. That it never equals another page's current slug is a rule
 * of SaveLandingPageHandler, which also removes the row when a page takes its old slug back.
 */
final class Version20261213110957 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'landing-admin: landing_page_slug_history (#76)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE landing_page_slug_history (
                id UUID NOT NULL,
                landing_page_id UUID NOT NULL,
                slug VARCHAR(120) NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_landing_page_slug_history PRIMARY KEY (id),
                CONSTRAINT uk_landing_page_slug_history_slug UNIQUE (slug),
                CONSTRAINT chk_landing_page_slug_history_slug CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*(/[a-z0-9]+(-[a-z0-9]+)*)?$'),
                CONSTRAINT fk_landing_page_slug_history_landing_page_id FOREIGN KEY (landing_page_id) REFERENCES landing_pages (id) ON DELETE CASCADE
            )
            SQL);
        $this->addSql('CREATE INDEX idx_landing_page_slug_history_landing_page_id ON landing_page_slug_history (landing_page_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE landing_page_slug_history');
    }
}
