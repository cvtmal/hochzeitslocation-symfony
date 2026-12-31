<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The entry flow (#97, S29): a location's answers before the location exists, and the screen a manager stopped at.
 *
 * - `portal_entry_drafts` belongs to its manager and goes with the account (CASCADE). `answers` holds the keys of
 *   `EntryAnswers`; an unanswered question has no key.
 * - `portal_submissions.current_screen` is NULL where no screen is known: every location from before the flow, and one
 *   that has just come out of a draft.
 * - Both CHECKs list all thirteen screens, so the cycles that build the later ones need no migration.
 */
final class Version20261231173420 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Entry drafts and the current screen of a submission (#97)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE portal_entry_drafts (
                id UUID NOT NULL,
                portal_user_id UUID NOT NULL,
                answers JSONB DEFAULT '{}' NOT NULL,
                current_screen VARCHAR(12) DEFAULT 'art' NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_portal_entry_drafts PRIMARY KEY (id),
                CONSTRAINT fk_portal_entry_drafts_portal_user_id FOREIGN KEY (portal_user_id) REFERENCES portal_users (id) ON DELETE CASCADE,
                CONSTRAINT chk_portal_entry_drafts_current_screen CHECK (current_screen IN ('art', 'lage', 'adresse', 'gaeste', 'trauung', 'ausstattung', 'essen', 'fotos', 'stil', 'text', 'kontakt', 'paket', 'uebersicht'))
            )
            SQL);
        $this->addSql('CREATE INDEX idx_portal_entry_drafts_portal_user_id ON portal_entry_drafts (portal_user_id)');
        $this->addSql('ALTER TABLE portal_submissions ADD current_screen VARCHAR(12) DEFAULT NULL');
        $this->addSql(<<<'SQL'
            ALTER TABLE portal_submissions ADD CONSTRAINT chk_portal_submissions_current_screen
                CHECK (current_screen IN ('art', 'lage', 'adresse', 'gaeste', 'trauung', 'ausstattung', 'essen', 'fotos', 'stil', 'text', 'kontakt', 'paket', 'uebersicht'))
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE portal_submissions DROP CONSTRAINT chk_portal_submissions_current_screen');
        $this->addSql('ALTER TABLE portal_submissions DROP current_screen');
        $this->addSql('DROP TABLE portal_entry_drafts');
    }
}
