<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The invitations of professionals to contribute an expert report or a guide (#95, S30). `token` is the secret of
 * the personal link, in clear so that staff can copy it again. An invitation outlives its venue. Additive.
 */
final class Version20261231131844 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Invitations to contribute an expert report or a guide (#95)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE contribution_invitations (
                id UUID NOT NULL,
                kind VARCHAR(20) NOT NULL,
                token VARCHAR(43) NOT NULL,
                name VARCHAR(120) NOT NULL,
                email VARCHAR(180) DEFAULT NULL,
                profession VARCHAR(30) DEFAULT NULL,
                venue_id UUID DEFAULT NULL,
                note TEXT DEFAULT NULL,
                state VARCHAR(10) DEFAULT 'open' NOT NULL,
                expires_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                locked_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                last_activity_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_contribution_invitations PRIMARY KEY (id),
                CONSTRAINT uk_contribution_invitations_token UNIQUE (token),
                CONSTRAINT chk_contribution_invitations_kind CHECK (kind IN ('expert_report', 'guide')),
                CONSTRAINT chk_contribution_invitations_state CHECK (state IN ('open', 'opened', 'started', 'submitted')),
                CONSTRAINT chk_contribution_invitations_profession CHECK (profession IN ('dj_music', 'photo_video', 'officiant', 'planning_catering_decor', 'other')),
                CONSTRAINT fk_contribution_invitations_venue_id FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE SET NULL
            )
            SQL);
        $this->addSql('CREATE INDEX idx_contribution_invitations_venue_id ON contribution_invitations (venue_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE contribution_invitations');
    }
}
