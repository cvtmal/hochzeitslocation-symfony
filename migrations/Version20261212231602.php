<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Packages, part 1 of 2 (#65, S19): the package and the award beside the tier. Everything is
 * additive; `venues.tier`, `venues.tier_rank` and `crm_deals.tier` stay as they are until the
 * second migration of #65 has copied what they hold.
 *
 * - `venues.package` is what the venue bought. Every existing and every new venue is `free`
 *   (the DEFAULT, mirrored in the mapping), because no tier was sold (R-7).
 * - `venues.award` is given, not bought, and NULL for most venues.
 * - `venues.package_rank` is derived from `package` with the ranks of
 *   App\Venues\ValueObject\Package::rank(), so listings can ORDER BY it (R-9). The CASE has no
 *   ELSE, as `tier_rank`: an unknown package gives NULL and the NOT NULL refuses it.
 * - `crm_deals.package` is what a deal sells, so `free` is no value of it; NULL while unknown.
 * - chk_venues_package and chk_venues_award keep the case order of Package and Award
 *   (VocabularyChecksTest compares both in order); chk_crm_deals_package lists the paid
 *   packages in that order (CrmVocabularyChecksTest).
 */
final class Version20261212231602 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'packages: venues.package, award and package_rank, crm_deals.package (#65)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN package VARCHAR(20) DEFAULT 'free' NOT NULL,
                ADD COLUMN award VARCHAR(20) DEFAULT NULL,
                ADD COLUMN package_rank SMALLINT NOT NULL GENERATED ALWAYS AS (CASE package WHEN 'premium' THEN 1 WHEN 'standard' THEN 2 WHEN 'free' THEN 3 END) STORED,
                ADD CONSTRAINT chk_venues_package CHECK (package IN ('free', 'standard', 'premium')),
                ADD CONSTRAINT chk_venues_award CHECK (award IN ('empfehlung', 'beliebte_location'))
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE crm_deals
                ADD COLUMN package VARCHAR(20) DEFAULT NULL,
                ADD CONSTRAINT chk_crm_deals_package CHECK (package IN ('standard', 'premium'))
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE crm_deals
                DROP CONSTRAINT chk_crm_deals_package,
                DROP COLUMN package
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                DROP CONSTRAINT chk_venues_award,
                DROP CONSTRAINT chk_venues_package,
                DROP COLUMN package_rank,
                DROP COLUMN award,
                DROP COLUMN package
            SQL);
    }
}
