<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Venue kinds, part 1 of 2 (#59, S18): the new vocabulary beside the old one. Everything is
 * additive; no existing row changes, and the group `building` with its 39 rows stays until
 * the second migration of #59 has re-keyed every venue.
 *
 * - `venues.main_kind` is the Haupt-Art, NULL for a draft. No CHECK ties it to `status`:
 *   publication is guarded on the write side (VenuePublishGaps, ContentReader).
 * - chk_venues_main_kind keeps the case order of App\Venues\ValueObject\VenueKind, and the
 *   term_group list the case order of App\Venues\ValueObject\TermGroup (VocabularyChecksTest
 *   compares both in order).
 * - The codes of the group `kind` are the values of VenueKind: a venue's weitere Arten are
 *   terms of that group. `style` has nine codes; `setting` gains `forest` after `city`.
 * - venue_terms has no group CHECK, so it does not change here.
 */
final class Version20261212161438 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'venue-kinds: venues.main_kind and apero_location, taxonomy groups kind and style, setting forest (#59)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN main_kind VARCHAR(20) DEFAULT NULL,
                ADD COLUMN apero_location BOOLEAN DEFAULT FALSE NOT NULL,
                ADD CONSTRAINT chk_venues_main_kind CHECK (main_kind IN ('hall', 'restaurant', 'hotel', 'castle', 'farm_barn', 'winery', 'villa', 'ship', 'industrial_loft', 'garden_pavilion', 'mountain_lodge', 'monastery_chapel', 'special'))
            SQL);

        $this->addSql('ALTER TABLE taxonomy_terms DROP CONSTRAINT chk_taxonomy_terms_term_group');
        $this->addSql(<<<'SQL'
            ALTER TABLE taxonomy_terms
                ADD CONSTRAINT chk_taxonomy_terms_term_group CHECK (term_group IN ('setting', 'building', 'kind', 'style', 'suitable_for', 'infrastructure', 'furniture', 'technology', 'surroundings', 'ceremony', 'amenity', 'dining', 'vendor', 'usage', 'language'))
            SQL);

        $this->addSql(<<<'SQL'
            INSERT INTO taxonomy_terms (term_group, code, position, primary_position) VALUES
                ('kind', 'hall', 1, NULL),
                ('kind', 'restaurant', 2, NULL),
                ('kind', 'hotel', 3, NULL),
                ('kind', 'castle', 4, NULL),
                ('kind', 'farm_barn', 5, NULL),
                ('kind', 'winery', 6, NULL),
                ('kind', 'villa', 7, NULL),
                ('kind', 'ship', 8, NULL),
                ('kind', 'industrial_loft', 9, NULL),
                ('kind', 'garden_pavilion', 10, NULL),
                ('kind', 'mountain_lodge', 11, NULL),
                ('kind', 'monastery_chapel', 12, NULL),
                ('kind', 'special', 13, NULL),
                ('style', 'romantic', 1, NULL),
                ('style', 'rustic', 2, NULL),
                ('style', 'elegant', 3, NULL),
                ('style', 'modern', 4, NULL),
                ('style', 'industrial', 5, NULL),
                ('style', 'historic', 6, NULL),
                ('style', 'natural', 7, NULL),
                ('style', 'boho', 8, NULL),
                ('style', 'vintage', 9, NULL),
                ('setting', 'forest', 6, NULL)
            SQL);
    }

    public function down(Schema $schema): void
    {
        // fk_venue_terms_term is ON DELETE RESTRICT, so the venues' terms go first.
        $this->addSql("DELETE FROM venue_terms WHERE term_group IN ('kind', 'style') OR (term_group = 'setting' AND term_code = 'forest')");
        $this->addSql("DELETE FROM taxonomy_terms WHERE term_group IN ('kind', 'style') OR (term_group = 'setting' AND code = 'forest')");

        $this->addSql('ALTER TABLE taxonomy_terms DROP CONSTRAINT chk_taxonomy_terms_term_group');
        $this->addSql(<<<'SQL'
            ALTER TABLE taxonomy_terms
                ADD CONSTRAINT chk_taxonomy_terms_term_group CHECK (term_group IN ('setting', 'building', 'suitable_for', 'infrastructure', 'furniture', 'technology', 'surroundings', 'ceremony', 'amenity', 'dining', 'vendor', 'usage', 'language'))
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                DROP CONSTRAINT chk_venues_main_kind,
                DROP COLUMN apero_location,
                DROP COLUMN main_kind
            SQL);
    }
}
