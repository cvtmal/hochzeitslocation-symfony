<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * When staff were told that the videos of a sent questionnaire will be deleted (GH-38).
 * Additive only: no stored value changes. Null: not told yet.
 */
final class Version20270101003523 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'fix-video-cleanup: the reminder before the videos of a questionnaire are deleted';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contribution_submissions ADD COLUMN video_reminder_sent_at TIMESTAMPTZ DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contribution_submissions DROP COLUMN video_reminder_sent_at');
    }
}
