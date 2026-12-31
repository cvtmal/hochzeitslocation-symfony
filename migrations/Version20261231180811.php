<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The answers of an invited person (#98, R-91), one row per invitation, deleted with it. `answers` is keyed by the
 * field codes of the questionnaire. Additive.
 */
final class Version20261231180811 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Answers to the questionnaire of an invitation (#98)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE contribution_submissions (
                id UUID NOT NULL,
                invitation_id UUID NOT NULL,
                answers JSONB DEFAULT '{}' NOT NULL,
                current_step SMALLINT DEFAULT 1 NOT NULL,
                submitted_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_contribution_submissions PRIMARY KEY (id),
                CONSTRAINT uk_contribution_submissions_invitation_id UNIQUE (invitation_id),
                CONSTRAINT chk_contribution_submissions_answers CHECK (jsonb_typeof(answers) = 'object'),
                CONSTRAINT chk_contribution_submissions_current_step CHECK (current_step >= 1),
                CONSTRAINT fk_contribution_submissions_invitation_id FOREIGN KEY (invitation_id) REFERENCES contribution_invitations (id) ON DELETE CASCADE
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE contribution_submissions');
    }
}
