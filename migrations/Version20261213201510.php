<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * «Häufige Fragen» of a venue (#83, tab row 96): a free list of question and answer, in the shape of
 * venue_wedding_packages (#70). Additive: one new child table. Not translated, as the packages and partners; the
 * position CHECK caps the count at 20 per venue, so no count query is needed. Question ≤ 200 and answer ≤ 1000
 * characters (the columns), neither blank.
 */
final class Version20261213201510 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '#83 venue FAQ entries';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE venue_faq_entries (
                id UUID NOT NULL,
                venue_id UUID NOT NULL,
                position SMALLINT NOT NULL,
                question VARCHAR(200) NOT NULL,
                answer VARCHAR(1000) NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_venue_faq_entries PRIMARY KEY (id),
                CONSTRAINT uk_venue_faq_entries_venue_id_position UNIQUE (venue_id, position),
                CONSTRAINT chk_venue_faq_entries_position CHECK (position BETWEEN 1 AND 20),
                CONSTRAINT chk_venue_faq_entries_question CHECK (btrim(question) <> ''),
                CONSTRAINT chk_venue_faq_entries_answer CHECK (btrim(answer) <> ''),
                CONSTRAINT fk_venue_faq_entries_venue_id FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE CASCADE
            )
            SQL);
        $this->addSql('CREATE INDEX idx_venue_faq_entries_venue_id ON venue_faq_entries (venue_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE venue_faq_entries');
    }
}
