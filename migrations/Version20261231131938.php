<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The ideal guest range, eight food options, «Eigene Küche» and the partner category «Mobiliar» (#90, R-67 to R-70).
 * Additive only: no stored value changes.
 *
 * - venues.capacity_ideal_min/_max come as a pair inside capacity_min and capacity_max. A NULL CHECK passes, so
 *   chk_venues_capacity_ideal lets a venue without a range through; its first term refuses one number alone.
 * - The new terms are appended after the group's last position, so no existing row moves.
 * - chk_venue_partners_category keeps the case order of App\Venues\ValueObject\PartnerCategory.
 */
final class Version20261231131938 extends AbstractMigration
{
    private const NEW_TERMS = [
        ['dining', 'lactose_free', 12],
        ['dining', 'organic', 13],
        ['dining', 'diabetic', 14],
        ['dining', 'no_pork', 15],
        ['dining', 'regional_seasonal', 16],
        ['dining', 'flying_dinner', 17],
        ['dining', 'midnight_snack', 18],
        ['dining', 'next_day_brunch', 19],
        ['infrastructure', 'own_kitchen', 5],
    ];

    private const OLD_CATEGORIES = "'flowers_decor', 'photography', 'videography', 'officiant', 'dj', 'musicians', 'wedding_planner'";

    public function getDescription(): string
    {
        return '#90 venue-capacity-food: ideal guest range, food options, own kitchen, partner category furniture';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN capacity_ideal_min INTEGER DEFAULT NULL,
                ADD COLUMN capacity_ideal_max INTEGER DEFAULT NULL,
                ADD CONSTRAINT chk_venues_capacity_ideal CHECK (
                    (capacity_ideal_min IS NULL) = (capacity_ideal_max IS NULL)
                    AND capacity_ideal_min >= COALESCE(capacity_min, 1)
                    AND capacity_ideal_min <= capacity_ideal_max
                    AND capacity_ideal_max <= capacity_max
                )
            SQL);

        $rows = array_map(
            static fn (array $term): string => \sprintf("('%s', '%s', %d, NULL)", ...$term),
            self::NEW_TERMS,
        );
        $this->addSql('INSERT INTO taxonomy_terms (term_group, code, position, primary_position) VALUES '.implode(', ', $rows));

        $this->addSql('ALTER TABLE venue_partners DROP CONSTRAINT chk_venue_partners_category');
        $this->addSql('ALTER TABLE venue_partners ADD CONSTRAINT chk_venue_partners_category CHECK (category IN ('.self::OLD_CATEGORIES.", 'furniture'))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM venue_partners WHERE category = 'furniture'");
        $this->addSql('ALTER TABLE venue_partners DROP CONSTRAINT chk_venue_partners_category');
        $this->addSql('ALTER TABLE venue_partners ADD CONSTRAINT chk_venue_partners_category CHECK (category IN ('.self::OLD_CATEGORIES.'))');

        // fk_venue_terms_term is ON DELETE RESTRICT, so the venues' terms go first.
        $pairs = implode(', ', array_map(
            static fn (array $term): string => \sprintf("('%s', '%s')", $term[0], $term[1]),
            self::NEW_TERMS,
        ));
        $this->addSql('DELETE FROM venue_terms WHERE (term_group, term_code) IN ('.$pairs.')');
        $this->addSql('DELETE FROM taxonomy_terms WHERE (term_group, code) IN ('.$pairs.')');

        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                DROP CONSTRAINT chk_venues_capacity_ideal,
                DROP COLUMN capacity_ideal_max,
                DROP COLUMN capacity_ideal_min
            SQL);
    }
}
