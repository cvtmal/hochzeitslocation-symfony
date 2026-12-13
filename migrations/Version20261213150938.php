<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The «Ausstattung» fields that had no storage yet (#79, R-14). Additive only: no stored value
 * changes.
 *
 * - Three new term groups (table_shape, rules, service), appended to chk_taxonomy_terms_term_group
 *   in App\Venues\ValueObject\TermGroup case order, and their terms; the new codes of existing
 *   groups are appended after the group's last position, so no existing row moves.
 * - venues: legal_name and billing_address (internal, never public), curfew_extendable (NULL =
 *   unknown; TRUE only with has_curfew TRUE, written `IS NOT TRUE OR has_curfew IS TRUE` because a
 *   NULL CHECK passes), external_caterer_fee_rappen (the range of minimum_spend_rappen),
 *   hotel_nearby_km (the type and range of the distance columns), offer_from/offer_until.
 * - venue_translations.offer_text (≤ 160).
 */
final class Version20261213150938 extends AbstractMigration
{
    private const NEW_TERMS = [
        ['table_shape', 'round_tables', 1],
        ['table_shape', 'square_tables', 2],
        ['table_shape', 'long_table', 3],
        ['rules', 'live_band', 1],
        ['rules', 'candles', 2],
        ['rules', 'fireworks', 3],
        ['rules', 'confetti', 4],
        ['service', 'changing_room', 1],
        ['service', 'coordinator', 2],
        ['service', 'decoration_included', 3],
        ['ceremony', 'free_ceremony_outdoor', 7],
        ['amenity', 'dogs_allowed', 16],
        ['amenity', 'wedding_suite', 17],
        ['amenity', 'childcare', 18],
        ['amenity', 'shuttle', 19],
        ['dining', 'drinks_flat_rate', 14],
        ['surroundings', 'outdoor_apero', 7],
        ['technology', 'microphone', 6],
    ];

    private const OLD_GROUPS = "'setting', 'kind', 'style', 'suitable_for', 'infrastructure', 'furniture', 'technology', 'surroundings', 'ceremony', 'amenity', 'dining', 'vendor', 'usage', 'language'";

    private const NEW_GROUPS = self::OLD_GROUPS.", 'table_shape', 'rules', 'service'";

    public function getDescription(): string
    {
        return '#79 form-ausstattung: new Ausstattung fields';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE taxonomy_terms DROP CONSTRAINT chk_taxonomy_terms_term_group');
        $this->addSql('ALTER TABLE taxonomy_terms ADD CONSTRAINT chk_taxonomy_terms_term_group CHECK (term_group IN ('.self::NEW_GROUPS.'))');

        $rows = array_map(
            static fn (array $term): string => \sprintf("('%s', '%s', %d, NULL)", ...$term),
            self::NEW_TERMS,
        );
        $this->addSql('INSERT INTO taxonomy_terms (term_group, code, position, primary_position) VALUES '.implode(', ', $rows));

        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN legal_name VARCHAR(150) DEFAULT NULL,
                ADD COLUMN billing_address VARCHAR(500) DEFAULT NULL,
                ADD COLUMN curfew_extendable BOOLEAN DEFAULT NULL,
                ADD COLUMN external_caterer_fee_rappen BIGINT DEFAULT NULL,
                ADD COLUMN hotel_nearby_km NUMERIC(4, 1) DEFAULT NULL,
                ADD COLUMN offer_from DATE DEFAULT NULL,
                ADD COLUMN offer_until DATE DEFAULT NULL,
                ADD CONSTRAINT chk_venues_curfew_extendable CHECK (curfew_extendable IS NOT TRUE OR has_curfew IS TRUE),
                ADD CONSTRAINT chk_venues_external_caterer_fee CHECK (external_caterer_fee_rappen BETWEEN 0 AND 1000000000),
                ADD CONSTRAINT chk_venues_hotel_nearby_km CHECK (hotel_nearby_km BETWEEN 0 AND 500),
                ADD CONSTRAINT chk_venues_offer_period CHECK (offer_from IS NULL OR offer_until IS NULL OR offer_from <= offer_until)
            SQL);

        $this->addSql('ALTER TABLE venue_translations ADD COLUMN offer_text VARCHAR(160) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE venue_translations DROP COLUMN offer_text');

        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                DROP CONSTRAINT chk_venues_offer_period,
                DROP CONSTRAINT chk_venues_hotel_nearby_km,
                DROP CONSTRAINT chk_venues_external_caterer_fee,
                DROP CONSTRAINT chk_venues_curfew_extendable,
                DROP COLUMN offer_until,
                DROP COLUMN offer_from,
                DROP COLUMN hotel_nearby_km,
                DROP COLUMN external_caterer_fee_rappen,
                DROP COLUMN curfew_extendable,
                DROP COLUMN billing_address,
                DROP COLUMN legal_name
            SQL);

        // fk_venue_terms_term is ON DELETE RESTRICT, so the venues' terms go first.
        $pairs = implode(', ', array_map(
            static fn (array $term): string => \sprintf("('%s', '%s')", $term[0], $term[1]),
            self::NEW_TERMS,
        ));
        $this->addSql('DELETE FROM venue_terms WHERE (term_group, term_code) IN ('.$pairs.')');
        $this->addSql('DELETE FROM taxonomy_terms WHERE (term_group, code) IN ('.$pairs.')');

        $this->addSql('ALTER TABLE taxonomy_terms DROP CONSTRAINT chk_taxonomy_terms_term_group');
        $this->addSql('ALTER TABLE taxonomy_terms ADD CONSTRAINT chk_taxonomy_terms_term_group CHECK (term_group IN ('.self::OLD_GROUPS.'))');
    }
}
