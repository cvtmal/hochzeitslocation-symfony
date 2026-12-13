<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Partner submissions (#84, R-51): who sent the form on /backlink, with the logo's variants
 * (S9) in `logo`, the review in `status` and the nightly link check in `link_state`.
 *
 * `category` is a location or one of the service kinds; a location also names its kind
 * (`venue_kind`, the values of Venues\ValueObject\VenueKind), a service never does
 * (chk_partner_submissions_venue_kind_pair). A deleted region leaves the partner without one.
 */
final class Version20261213030137 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Partner submissions (#84)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE partner_submissions (
                id UUID NOT NULL,
                name VARCHAR(120) NOT NULL,
                website VARCHAR(255) NOT NULL,
                email VARCHAR(180) NOT NULL,
                category VARCHAR(20) NOT NULL,
                venue_kind VARCHAR(40) DEFAULT NULL,
                region_id UUID DEFAULT NULL,
                logo JSONB NOT NULL,
                logo_extension VARCHAR(4) NOT NULL,
                status VARCHAR(10) DEFAULT 'submitted' NOT NULL,
                link_state VARCHAR(10) DEFAULT NULL,
                link_checked_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                submitted_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                decided_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_partner_submissions PRIMARY KEY (id),
                CONSTRAINT fk_partner_submissions_region_id FOREIGN KEY (region_id) REFERENCES regions (id) ON DELETE SET NULL,
                CONSTRAINT chk_partner_submissions_category CHECK (category IN ('location', 'fotograf', 'floristik', 'dj_musik', 'catering', 'planung', 'trauredner', 'mode_beauty', 'sonstiges')),
                CONSTRAINT chk_partner_submissions_venue_kind CHECK (venue_kind IN ('hall', 'restaurant', 'hotel', 'castle', 'farm_barn', 'winery', 'villa', 'ship', 'industrial_loft', 'garden_pavilion', 'mountain_lodge', 'monastery_chapel', 'special')),
                CONSTRAINT chk_partner_submissions_venue_kind_pair CHECK ((category = 'location') = (venue_kind IS NOT NULL)),
                CONSTRAINT chk_partner_submissions_logo_extension CHECK (logo_extension IN ('jpg', 'png', 'webp')),
                CONSTRAINT chk_partner_submissions_status CHECK (status IN ('submitted', 'approved', 'rejected')),
                CONSTRAINT chk_partner_submissions_link_state CHECK (link_state IN ('found', 'not_found'))
            )
            SQL);
        $this->addSql('CREATE INDEX idx_partner_submissions_region_id ON partner_submissions (region_id)');
        $this->addSql('CREATE INDEX idx_partner_submissions_status_submitted_at ON partner_submissions (status, submitted_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE partner_submissions');
    }
}
