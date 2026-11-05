<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Drops our own venue rating, rating highlights and reviews, retired in #53 (the detail page shows the venue's Google
 * rating instead). Run only after the owner's production check found no rows to keep. down() recreates the columns,
 * tables, constraints and indexes empty, exactly as Version20261030114442 wrote them; the data is not restored.
 */
final class Version20261105172600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the retired own rating and reviews (#53)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP TABLE venue_reviews');
        $this->addSql('DROP TABLE venue_rating_highlights');
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                DROP CONSTRAINT chk_venues_rating,
                DROP CONSTRAINT chk_venues_rating_count,
                DROP COLUMN rating_score,
                DROP COLUMN rating_count
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN rating_score NUMERIC(3, 1) DEFAULT NULL,
                ADD COLUMN rating_count INTEGER DEFAULT NULL,
                ADD CONSTRAINT chk_venues_rating CHECK ((rating_score IS NULL) = (rating_count IS NULL) AND (rating_score IS NULL OR rating_score BETWEEN 0 AND 10)),
                ADD CONSTRAINT chk_venues_rating_count CHECK (rating_count >= 0)
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE venue_rating_highlights (
                venue_id UUID NOT NULL,
                position SMALLINT NOT NULL,
                code VARCHAR(20) NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_venue_rating_highlights PRIMARY KEY (venue_id, position),
                CONSTRAINT uk_venue_rating_highlights_venue_id_code UNIQUE (venue_id, code),
                CONSTRAINT chk_venue_rating_highlights_position CHECK (position BETWEEN 1 AND 3),
                CONSTRAINT chk_venue_rating_highlights_code CHECK (code IN ('food', 'atmosphere', 'architecture', 'location', 'hospitality', 'reachability', 'equipment', 'programme', 'value')),
                CONSTRAINT fk_venue_rating_highlights_venue_id FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE CASCADE
            )
            SQL);
        $this->addSql('CREATE INDEX idx_venue_rating_highlights_venue_id ON venue_rating_highlights (venue_id)');

        $this->addSql(<<<'SQL'
            CREATE TABLE venue_reviews (
                id UUID NOT NULL,
                venue_id UUID NOT NULL,
                locale VARCHAR(2) NOT NULL,
                first_name VARCHAR(50) NOT NULL,
                role VARCHAR(20) NOT NULL,
                reviewed_month DATE NOT NULL,
                text VARCHAR(1000) NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_venue_reviews PRIMARY KEY (id),
                CONSTRAINT chk_venue_reviews_locale CHECK (locale ~ '^[a-z]{2}$'),
                CONSTRAINT chk_venue_reviews_role CHECK (role IN ('visitor_f', 'visitor_m', 'organiser_f', 'organiser_m')),
                CONSTRAINT chk_venue_reviews_reviewed_month CHECK (EXTRACT(DAY FROM reviewed_month) = 1),
                CONSTRAINT fk_venue_reviews_venue_id FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE CASCADE
            )
            SQL);
        $this->addSql('CREATE INDEX idx_venue_reviews_venue_id ON venue_reviews (venue_id)');
    }
}
