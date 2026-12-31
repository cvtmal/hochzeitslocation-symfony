<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The guide made from a submission and its article images (#108, R-107).
 * Additive only: no stored value changes.
 *
 * - A deleted guide leaves its submission free for another take-over, so the reference goes to null.
 * - article_images maps the id of an uploaded file to the basename of the article image made from it. It outlives a
 *   deleted guide, so a second take-over stores no picture twice.
 */
final class Version20261231222247 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '#108 guide-draft: the guide made from a submission, the article images made from its photos';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE contribution_submissions
                ADD COLUMN guide_id UUID DEFAULT NULL,
                ADD COLUMN article_images JSONB DEFAULT '{}' NOT NULL,
                ADD CONSTRAINT fk_contribution_submissions_guide_id FOREIGN KEY (guide_id) REFERENCES guides (id) ON DELETE SET NULL,
                ADD CONSTRAINT chk_contribution_submissions_article_images CHECK (jsonb_typeof(article_images) = 'object')
            SQL);
        $this->addSql('CREATE INDEX idx_contribution_submissions_guide_id ON contribution_submissions (guide_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_contribution_submissions_guide_id');
        $this->addSql(<<<'SQL'
            ALTER TABLE contribution_submissions
                DROP CONSTRAINT chk_contribution_submissions_article_images,
                DROP CONSTRAINT fk_contribution_submissions_guide_id,
                DROP COLUMN article_images,
                DROP COLUMN guide_id
            SQL);
    }
}
