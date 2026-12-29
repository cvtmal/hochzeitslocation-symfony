<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A package the venue did not buy (issue #23): `package_granted` says the owner gave it. A granted package shows
 * and ranks exactly like a bought one (S19 keeps one package rule); only the invoice task and the sales board tell
 * the two apart. Gratis is never granted, so the flag needs a paid package.
 *
 * Additive: the old code never writes the column, so its rows keep the default while a deploy runs.
 */
final class Version20261229174251 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'venues.package_granted: a package given, not bought (issue #23)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN package_granted BOOLEAN DEFAULT false NOT NULL,
                ADD CONSTRAINT chk_venues_package_granted CHECK (NOT package_granted OR package <> 'free')
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                DROP CONSTRAINT chk_venues_package_granted,
                DROP COLUMN package_granted
            SQL);
    }
}
