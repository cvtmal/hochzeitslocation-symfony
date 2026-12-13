<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The curated list (#81, R-40): the venues of `/die-schoensten-hochzeitslocations`, each once,
 * in the order staff gave them, with a short text. A position is unique so two entries never
 * share a place; a removed entry leaves a gap that the next reorder closes.
 */
final class Version20261213142037 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'curated-list: curated_list_entries (#81)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE curated_list_entries (
                id UUID NOT NULL,
                venue_id UUID NOT NULL,
                position SMALLINT NOT NULL,
                text TEXT NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_curated_list_entries PRIMARY KEY (id),
                CONSTRAINT uk_curated_list_entries_venue_id UNIQUE (venue_id),
                CONSTRAINT uk_curated_list_entries_position UNIQUE (position),
                CONSTRAINT chk_curated_list_entries_position CHECK (position > 0),
                CONSTRAINT chk_curated_list_entries_text CHECK (btrim(text) <> '' AND char_length(text) <= 2000),
                CONSTRAINT fk_curated_list_entries_venue_id FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE CASCADE
            )
            SQL);
        $this->addSql("COMMENT ON TABLE curated_list_entries IS 'Staff-ordered venues of /die-schoensten-hochzeitslocations with a text each (#81)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE curated_list_entries');
    }
}
