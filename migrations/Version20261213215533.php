<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Distances from the coordinates (#85, P-3, P-5):
 *
 * 1. `venues.distance_{station,highway,airport}_manual`: a pair a person set by hand, which the computation from
 *    `transport_points` leaves alone. Every existing pair starts as not manual, so the first computation
 *    (`app:venues:compute-distances`, run by the deploy) replaces it.
 * 2. The manual tick `amenity.public_transport` («ÖV-Anbindung») goes: it is the station distance now (the
 *    filter `access=station`). Its `venue_terms` rows go first (fk_venue_terms_term is ON DELETE RESTRICT), then
 *    the term; the later amenity positions close the gap, so positions stay 1..n.
 *
 * down() drops the columns and puts the term back at its old position. The venues' ticks do not come back: they
 * come only from the Neon restore.
 */
final class Version20261213215533 extends AbstractMigration
{
    /** Position of amenity.public_transport after #83's M1 (Version20261213180346). */
    private const int POSITION = 10;

    public function getDescription(): string
    {
        return '#85 manual flags of the distances, amenity.public_transport removed';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN distance_station_manual BOOLEAN DEFAULT false NOT NULL,
                ADD COLUMN distance_highway_manual BOOLEAN DEFAULT false NOT NULL,
                ADD COLUMN distance_airport_manual BOOLEAN DEFAULT false NOT NULL
            SQL);

        $this->addSql("DELETE FROM venue_terms WHERE term_group = 'amenity' AND term_code = 'public_transport'");
        // position is unique per group, so the later rows step aside before they close the gap.
        $this->addSql(<<<'SQL'
            UPDATE taxonomy_terms SET position = position + 1000
            WHERE term_group = 'amenity'
              AND position > (SELECT position FROM taxonomy_terms WHERE term_group = 'amenity' AND code = 'public_transport')
            SQL);
        $this->addSql("DELETE FROM taxonomy_terms WHERE term_group = 'amenity' AND code = 'public_transport'");
        $this->addSql("UPDATE taxonomy_terms SET position = position - 1001 WHERE term_group = 'amenity' AND position > 1000");
    }

    public function down(Schema $schema): void
    {
        // The term comes back; the venues' ticks do not (see the class comment).
        $this->addSql(\sprintf("UPDATE taxonomy_terms SET position = position + 1000 WHERE term_group = 'amenity' AND position >= %d", self::POSITION));
        $this->addSql(\sprintf("INSERT INTO taxonomy_terms (term_group, code, position, primary_position) VALUES ('amenity', 'public_transport', %d, NULL)", self::POSITION));
        $this->addSql("UPDATE taxonomy_terms SET position = position - 999 WHERE term_group = 'amenity' AND position > 1000");

        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                DROP COLUMN distance_station_manual,
                DROP COLUMN distance_highway_manual,
                DROP COLUMN distance_airport_manual
            SQL);
    }
}
