<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Salutation, note to the team, hosts' photo, free kind and further languages (#96, R-71 and R-72).
 * Additive only: no stored value changes.
 *
 * - chk_venues_contact_salutation keeps the case order of App\Venues\ValueObject\ContactSalutation.
 * - custom_kind belongs to the main kind `special`; two tables, so ChangeVenueTermsHandler holds that rule, no CHECK.
 */
final class Version20261231183330 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '#96 venue-contact-extras: salutation, team note, hosts photo, free kind, further languages';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN contact_salutation VARCHAR(2) DEFAULT NULL,
                ADD COLUMN team_note VARCHAR(1000) DEFAULT NULL,
                ADD COLUMN hosts_photo JSONB DEFAULT NULL,
                ADD COLUMN hosts_photo_original VARCHAR(500) DEFAULT NULL,
                ADD CONSTRAINT chk_venues_contact_salutation CHECK (contact_salutation IN ('ms', 'mr')),
                ADD CONSTRAINT chk_venues_hosts_photo CHECK ((hosts_photo IS NULL) = (hosts_photo_original IS NULL))
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE venue_translations
                ADD COLUMN custom_kind VARCHAR(60) DEFAULT NULL,
                ADD COLUMN languages_other VARCHAR(120) DEFAULT NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE venue_translations
                DROP COLUMN languages_other,
                DROP COLUMN custom_kind
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                DROP CONSTRAINT chk_venues_hosts_photo,
                DROP CONSTRAINT chk_venues_contact_salutation,
                DROP COLUMN hosts_photo_original,
                DROP COLUMN hosts_photo,
                DROP COLUMN team_note,
                DROP COLUMN contact_salutation
            SQL);
    }
}
