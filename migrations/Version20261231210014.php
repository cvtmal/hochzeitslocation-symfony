<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The paid package a manager asked for in the entry flow (#104, D-059), so the same wish is not sent twice.
 * `venues.package` stays what the location has. NULL is no wish, which is why the CHECK leaves out `free`.
 */
final class Version20261231210014 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The requested package of a submission (#104)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE portal_submissions ADD requested_package VARCHAR(10) DEFAULT NULL');
        $this->addSql(<<<'SQL'
            ALTER TABLE portal_submissions ADD CONSTRAINT chk_portal_submissions_requested_package
                CHECK (requested_package IN ('standard', 'premium'))
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE portal_submissions DROP CONSTRAINT chk_portal_submissions_requested_package');
        $this->addSql('ALTER TABLE portal_submissions DROP requested_package');
    }
}
