<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Budget per guest of an inquiry (#62, R-33, G6): one nullable code column on inquiries.
 * Additive; no existing row changes, and NULL (nothing chosen) passes the IN check. The list
 * keeps the case order of App\Inquiries\ValueObject\Budget (InquiryVocabularyChecksTest
 * compares it).
 */
final class Version20261212205046 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'inquiry-budget: inquiries.budget (#62)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE inquiries
                ADD COLUMN budget VARCHAR(20) DEFAULT NULL,
                ADD CONSTRAINT chk_inquiries_budget CHECK (budget IN ('under_120', '120_200', 'over_200', 'open'))
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE inquiries
                DROP CONSTRAINT chk_inquiries_budget,
                DROP COLUMN budget
            SQL);
    }
}
