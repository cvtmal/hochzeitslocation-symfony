<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Prices, Hochzeitspakete, the three answers, a video link and the Partner-Dienstleister of a venue (#70, R-12, R-13).
 * Additive: five nullable columns on venues, three on venue_translations, two new child tables. Money is BIGINT
 * Rappen (S24, the crm_deals.amount_rappen precedent); each limit refuses unrealistic input (CHF 10'000 per guest,
 * CHF 10'000'000 otherwise). A position CHECK caps the number of rows per venue (20 packages, 30 partners), so no
 * count query is needed. The price_unit and category lists keep the case order of App\Venues\ValueObject\PriceUnit
 * and PartnerCategory (VocabularyChecksTest compares them).
 */
final class Version20261213055702 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '#70 prices, wedding packages, answers, video, partners';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN room_rent_from_rappen BIGINT DEFAULT NULL,
                ADD COLUMN room_rent_to_rappen BIGINT DEFAULT NULL,
                ADD COLUMN menu_from_rappen BIGINT DEFAULT NULL,
                ADD COLUMN minimum_spend_rappen BIGINT DEFAULT NULL,
                ADD COLUMN video_url VARCHAR(500) DEFAULT NULL,
                ADD CONSTRAINT chk_venues_room_rent_from CHECK (room_rent_from_rappen BETWEEN 0 AND 1000000000),
                ADD CONSTRAINT chk_venues_room_rent_to CHECK (room_rent_to_rappen BETWEEN 0 AND 1000000000),
                ADD CONSTRAINT chk_venues_minimum_spend CHECK (minimum_spend_rappen BETWEEN 0 AND 1000000000),
                ADD CONSTRAINT chk_venues_menu_from CHECK (menu_from_rappen BETWEEN 0 AND 1000000),
                ADD CONSTRAINT chk_venues_room_rent_range CHECK (room_rent_to_rappen IS NULL OR (room_rent_from_rappen IS NOT NULL AND room_rent_to_rappen >= room_rent_from_rappen)),
                ADD CONSTRAINT chk_venues_video_url CHECK (video_url ~ '^https://(www\.youtube\.com/watch\?v=[A-Za-z0-9_-]{11}|vimeo\.com/[0-9]+)$')
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE venue_translations
                ADD COLUMN answer_unique VARCHAR(500) DEFAULT NULL,
                ADD COLUMN answer_photo_spot VARCHAR(500) DEFAULT NULL,
                ADD COLUMN answer_tip VARCHAR(500) DEFAULT NULL
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE venue_wedding_packages (
                id UUID NOT NULL,
                venue_id UUID NOT NULL,
                position SMALLINT NOT NULL,
                title VARCHAR(120) NOT NULL,
                price_rappen BIGINT NOT NULL,
                price_unit VARCHAR(10) NOT NULL,
                content TEXT DEFAULT NULL,
                min_guests INTEGER DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_venue_wedding_packages PRIMARY KEY (id),
                CONSTRAINT uk_venue_wedding_packages_venue_id_position UNIQUE (venue_id, position),
                CONSTRAINT chk_venue_wedding_packages_position CHECK (position BETWEEN 1 AND 20),
                CONSTRAINT chk_venue_wedding_packages_title CHECK (btrim(title) <> ''),
                CONSTRAINT chk_venue_wedding_packages_price_unit CHECK (price_unit IN ('per_guest', 'flat')),
                CONSTRAINT chk_venue_wedding_packages_price CHECK (price_rappen >= 0 AND price_rappen <= CASE price_unit WHEN 'per_guest' THEN 1000000 ELSE 1000000000 END),
                CONSTRAINT chk_venue_wedding_packages_content CHECK (char_length(content) <= 2000),
                CONSTRAINT chk_venue_wedding_packages_min_guests CHECK (min_guests BETWEEN 1 AND 5000),
                CONSTRAINT fk_venue_wedding_packages_venue_id FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE CASCADE
            )
            SQL);
        $this->addSql('CREATE INDEX idx_venue_wedding_packages_venue_id ON venue_wedding_packages (venue_id)');

        $this->addSql(<<<'SQL'
            CREATE TABLE venue_partners (
                id UUID NOT NULL,
                venue_id UUID NOT NULL,
                position SMALLINT NOT NULL,
                category VARCHAR(20) NOT NULL,
                name VARCHAR(120) NOT NULL,
                website VARCHAR(500) DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_venue_partners PRIMARY KEY (id),
                CONSTRAINT uk_venue_partners_venue_id_position UNIQUE (venue_id, position),
                CONSTRAINT chk_venue_partners_position CHECK (position BETWEEN 1 AND 30),
                CONSTRAINT chk_venue_partners_category CHECK (category IN ('flowers_decor', 'photography', 'videography', 'officiant', 'dj', 'musicians', 'wedding_planner')),
                CONSTRAINT chk_venue_partners_name CHECK (btrim(name) <> ''),
                CONSTRAINT chk_venue_partners_website CHECK (website ~ '^https?://'),
                CONSTRAINT fk_venue_partners_venue_id FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE CASCADE
            )
            SQL);
        $this->addSql('CREATE INDEX idx_venue_partners_venue_id ON venue_partners (venue_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE venue_partners');
        $this->addSql('DROP TABLE venue_wedding_packages');

        $this->addSql(<<<'SQL'
            ALTER TABLE venue_translations
                DROP COLUMN answer_tip,
                DROP COLUMN answer_photo_spot,
                DROP COLUMN answer_unique
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                DROP CONSTRAINT chk_venues_video_url,
                DROP CONSTRAINT chk_venues_room_rent_range,
                DROP CONSTRAINT chk_venues_menu_from,
                DROP CONSTRAINT chk_venues_minimum_spend,
                DROP CONSTRAINT chk_venues_room_rent_to,
                DROP CONSTRAINT chk_venues_room_rent_from,
                DROP COLUMN video_url,
                DROP COLUMN minimum_spend_rappen,
                DROP COLUMN menu_from_rappen,
                DROP COLUMN room_rent_to_rappen,
                DROP COLUMN room_rent_from_rappen
            SQL);
    }
}
