<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The files of an invited person (#102, R-92, S30), deleted with the invitation. The bytes lie outside the document
 * root (`App\Contributions\FileStore`). `deleted_at` is for the retention of #107; nothing reads it yet. Additive.
 */
final class Version20261231201755 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Files uploaded in the questionnaire of an invitation (#102)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE contribution_files (
                id UUID NOT NULL,
                invitation_id UUID NOT NULL,
                kind VARCHAR(20) NOT NULL,
                original_name VARCHAR(255) NOT NULL,
                stored_name VARCHAR(60) NOT NULL,
                size BIGINT NOT NULL,
                mime_type VARCHAR(50) NOT NULL,
                deleted_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_contribution_files PRIMARY KEY (id),
                CONSTRAINT chk_contribution_files_kind CHECK (kind IN ('photo', 'video', 'author_photo')),
                CONSTRAINT chk_contribution_files_size CHECK (size > 0),
                CONSTRAINT fk_contribution_files_invitation_id FOREIGN KEY (invitation_id) REFERENCES contribution_invitations (id) ON DELETE CASCADE
            )
            SQL);
        $this->addSql('CREATE INDEX idx_contribution_files_invitation_id ON contribution_files (invitation_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE contribution_files');
    }
}
