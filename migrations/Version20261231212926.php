<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * How much of an uploaded file has arrived (#105, R-92, S30): a video comes in pieces, a photo at once, so every file
 * stored so far counts as complete. Additive.
 */
final class Version20261231212926 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Upload progress of the files of an invitation (#105)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE contribution_files
                ADD bytes_received BIGINT DEFAULT NULL,
                ADD completed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL
            SQL);
        $this->addSql('UPDATE contribution_files SET bytes_received = size, completed_at = created_at');
        $this->addSql(<<<'SQL'
            ALTER TABLE contribution_files
                ALTER bytes_received SET NOT NULL,
                ADD CONSTRAINT chk_contribution_files_bytes_received CHECK (bytes_received BETWEEN 0 AND size),
                ADD CONSTRAINT chk_contribution_files_completed_at CHECK ((completed_at IS NOT NULL) = (bytes_received = size))
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contribution_files DROP bytes_received, DROP completed_at');
    }
}
