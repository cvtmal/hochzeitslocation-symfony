<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Instagram address of an author and the draft made from a submission (#106, R-96 and R-102).
 * Additive only: no stored value changes.
 *
 * - App\Venues\ValueObject\InstagramProfile writes the full address, so the CHECK asks only for https.
 * - A deleted draft leaves its submission free for another take-over, so the reference goes to null.
 */
final class Version20261231212314 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '#106 expert-draft: Instagram of an author, the draft made from a submission';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE authors
                ADD COLUMN instagram VARCHAR(255) DEFAULT NULL,
                ADD CONSTRAINT chk_authors_instagram CHECK (instagram ~ '^https://')
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE contribution_submissions
                ADD COLUMN expert_report_id UUID DEFAULT NULL,
                ADD CONSTRAINT fk_contribution_submissions_expert_report_id FOREIGN KEY (expert_report_id) REFERENCES expert_reports (id) ON DELETE SET NULL
            SQL);
        $this->addSql('CREATE INDEX idx_contribution_submissions_expert_report_id ON contribution_submissions (expert_report_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_contribution_submissions_expert_report_id');
        $this->addSql(<<<'SQL'
            ALTER TABLE contribution_submissions
                DROP CONSTRAINT fk_contribution_submissions_expert_report_id,
                DROP COLUMN expert_report_id
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE authors
                DROP CONSTRAINT chk_authors_instagram,
                DROP COLUMN instagram
            SQL);
    }
}
