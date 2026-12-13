<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Batch inquiries (#74, R-34): the rows one `/anfrage` POST stores share a batch_id. Additive and
 * nullable, so every existing row and every single inquiry keeps NULL; the partial index serves
 * the lookup of a batch's rows only.
 */
final class Version20261213073507 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'multi-inquiry: inquiries.batch_id (#74)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE inquiries ADD COLUMN batch_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_inquiries_batch_id ON inquiries (batch_id) WHERE batch_id IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_inquiries_batch_id');
        $this->addSql('ALTER TABLE inquiries DROP COLUMN batch_id');
    }
}
