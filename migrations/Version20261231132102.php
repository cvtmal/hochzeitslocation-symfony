<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The region Zentralschweiz (#93, R-58) with its landing page, and `regions.aliases`: further
 * names under which the home search suggests a region.
 *
 * The two rows equal data/geo/regions/seed.json and data/landing/seed.json; RegionSeedTest and
 * LandingPageSeedTest keep them so. `venue_regions` is filled by `app:venues:recompute-regions`,
 * which every deploy runs.
 */
final class Version20261231132102 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Region and landing page Zentralschweiz, regions.aliases (#93)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE regions
                ADD aliases JSONB DEFAULT '[]' NOT NULL,
                ADD CONSTRAINT chk_regions_aliases CHECK (jsonb_typeof(aliases) = 'array')
            SQL);

        $this->addSql(<<<'SQL'
            INSERT INTO regions (id, slug, name, type, main_keyword, is_lake, stated, rule, aliases) VALUES
                (uuidv7(), 'zentralschweiz', 'Zentralschweiz', 'hub', 'hochzeitslocation zentralschweiz', FALSE, FALSE,
                 '{"cantons":["lu","nw","ow","sz","ur","zg"],"municipalities":[],"circles":[]}', '["Innerschweiz"]')
            SQL);

        $this->addSql(<<<'SQL'
            INSERT INTO landing_pages (id, slug, name, type, region_id, main_keyword, criteria)
            SELECT uuidv7(), 'zentralschweiz', 'Zentralschweiz', 'region', r.id, 'hochzeitslocation zentralschweiz', '{}'
            FROM regions r WHERE r.slug = 'zentralschweiz'
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM landing_pages WHERE slug = 'zentralschweiz'");
        $this->addSql("DELETE FROM venue_regions WHERE region_id = (SELECT id FROM regions WHERE slug = 'zentralschweiz')");
        $this->addSql("DELETE FROM regions WHERE slug = 'zentralschweiz'");
        $this->addSql('ALTER TABLE regions DROP aliases');
    }
}
