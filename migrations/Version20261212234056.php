<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Landing pages (#66): `landing_pages`, one row per page of «Seitenstruktur» at its short
 * URL. A page is a region's page (`region_id`, no criteria), a kind or modifier page (a
 * stored search, no region) or a combination of both (chk_landing_pages_shape: a region
 * and a combination have a region, every type but a region has criteria); `parent_id`
 * builds the breadcrumb.
 * The texts (`title`, `meta_description`, `h1`, `intro`, `sections`, `faq`) start empty.
 *
 * The 52 pages are seeded here, because production needs them: the rows and the 27 parents
 * below are printed from data/landing/seed.json, never typed.
 * tests/Integration/Cms/LandingPageSeedTest.php keeps the two equal. The migration reads no
 * file. A page finds its region by slug, because the ids of `regions` differ per database.
 */
final class Version20261212234056 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Landing pages, with the 52 pages of «Seitenstruktur» (#66)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE landing_pages (
                id UUID NOT NULL,
                slug VARCHAR(120) NOT NULL,
                name VARCHAR(120) NOT NULL,
                type VARCHAR(10) NOT NULL,
                region_id UUID DEFAULT NULL,
                criteria JSONB DEFAULT '{}' NOT NULL,
                parent_id UUID DEFAULT NULL,
                main_keyword VARCHAR(120) DEFAULT NULL,
                indexable BOOLEAN DEFAULT TRUE NOT NULL,
                title VARCHAR(120) DEFAULT NULL,
                meta_description VARCHAR(320) DEFAULT NULL,
                h1 VARCHAR(120) DEFAULT NULL,
                intro TEXT DEFAULT NULL,
                sections JSONB DEFAULT '[]' NOT NULL,
                faq JSONB DEFAULT '[]' NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_landing_pages PRIMARY KEY (id),
                CONSTRAINT uk_landing_pages_slug UNIQUE (slug),
                CONSTRAINT chk_landing_pages_type CHECK (type IN ('region', 'kind', 'modifier', 'combo')),
                CONSTRAINT chk_landing_pages_slug CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*(/[a-z0-9]+(-[a-z0-9]+)*)?$'),
                CONSTRAINT chk_landing_pages_shape CHECK ((region_id IS NOT NULL) = (type IN ('region', 'combo')) AND (criteria = '{}'::jsonb) = (type = 'region')),
                CONSTRAINT chk_landing_pages_parent CHECK (parent_id IS NULL OR parent_id <> id),
                CONSTRAINT chk_landing_pages_sections CHECK (CASE WHEN jsonb_typeof(sections) = 'array' THEN jsonb_array_length(sections) <= 3 ELSE FALSE END),
                CONSTRAINT chk_landing_pages_faq CHECK (jsonb_typeof(faq) = 'array'),
                CONSTRAINT fk_landing_pages_region_id FOREIGN KEY (region_id) REFERENCES regions (id) ON DELETE RESTRICT,
                CONSTRAINT fk_landing_pages_parent_id FOREIGN KEY (parent_id) REFERENCES landing_pages (id) ON DELETE RESTRICT
            )
            SQL);
        $this->addSql('CREATE INDEX idx_landing_pages_region_id ON landing_pages (region_id)');
        $this->addSql('CREATE INDEX idx_landing_pages_parent_id ON landing_pages (parent_id)');

        $this->addSql(<<<'SQL'
            INSERT INTO landing_pages (id, slug, name, type, region_id, main_keyword, criteria)
            SELECT uuidv7(), m.slug, m.name, m.type, r.id, m.main_keyword, m.criteria::jsonb
            FROM (VALUES
                ('vierwaldstaettersee', 'Vierwaldstättersee', 'region', 'vierwaldstaettersee', 'hochzeitslocation vierwaldstättersee', '{}'),
                ('zuerich', 'Zürich', 'region', 'zuerich', 'hochzeitslocation zürich', '{}'),
                ('liechtenstein', 'Liechtenstein', 'region', 'liechtenstein', 'hochzeitslocation liechtenstein', '{}'),
                ('bern', 'Bern', 'region', 'bern', 'hochzeitslocation bern', '{}'),
                ('basel', 'Basel', 'region', 'basel', 'hochzeitslocation basel', '{}'),
                ('ostschweiz', 'Ostschweiz', 'region', 'ostschweiz', 'hochzeitslocation ostschweiz', '{}'),
                ('aargau', 'Aargau', 'region', 'aargau', 'hochzeitslocation aargau', '{}'),
                ('bodensee', 'Bodensee', 'region', 'bodensee', 'hochzeitslocation bodensee', '{}'),
                ('luzern', 'Luzern', 'region', 'luzern', 'hochzeitslocation luzern', '{}'),
                ('baselland', 'Baselland', 'region', 'baselland', 'hochzeitslocation baselland', '{}'),
                ('solothurn', 'Solothurn', 'region', 'solothurn', 'hochzeitslocation solothurn', '{}'),
                ('thurgau', 'Thurgau', 'region', 'thurgau', 'hochzeitslocation thurgau', '{}'),
                ('winterthur', 'Winterthur', 'region', 'winterthur', 'hochzeitslocation winterthur', '{}'),
                ('hochzeitssaal', 'Hochzeitssaal', 'kind', NULL, 'hochzeitssaal schweiz', '{"kind":["hall"],"capacity_min":"80"}'),
                ('am-see', 'Am See', 'kind', NULL, 'hochzeitslocation am see', '{"setting":["lake"]}'),
                ('bauernhof-scheune', 'Bauernhof & Scheune', 'kind', NULL, 'hochzeit bauernhof', '{"kind":["farm_barn"]}'),
                ('schloss', 'Schloss & Burg', 'kind', NULL, 'hochzeit im schloss', '{"kind":["castle"]}'),
                ('restaurant', 'Restaurant & Gasthof', 'kind', NULL, 'hochzeit restaurant', '{"kind":["restaurant"]}'),
                ('tessin', 'Tessin', 'region', 'tessin', 'hochzeitslocation tessin', '{}'),
                ('graubuenden', 'Graubünden', 'region', 'graubuenden', 'hochzeitslocation graubünden', '{}'),
                ('zuerichsee', 'Zürichsee', 'region', 'zuerichsee', 'hochzeitslocation zürichsee', '{}'),
                ('thun', 'Thun', 'region', 'thun', 'hochzeitslocation thun', '{}'),
                ('am-rhein', 'Rhein', 'region', 'am-rhein', 'hochzeitslocation am rhein', '{}'),
                ('emmental', 'Emmental', 'region', 'emmental', 'hochzeitslocation emmental', '{}'),
                ('appenzell', 'Appenzell', 'region', 'appenzell', 'hochzeitslocation appenzell', '{}'),
                ('schwyz', 'Schwyz', 'region', 'schwyz', 'hochzeitslocation schwyz', '{}'),
                ('schaffhausen', 'Schaffhausen', 'region', 'schaffhausen', 'hochzeitslocation schaffhausen', '{}'),
                ('aarau', 'Aarau', 'region', 'aarau', 'hochzeitslocation aarau', '{}'),
                ('interlaken', 'Interlaken', 'region', 'interlaken', 'hochzeitslocation interlaken', '{}'),
                ('zuercher-oberland', 'Zürcher Oberland', 'region', 'zuercher-oberland', 'hochzeitslocation zürich oberland', '{}'),
                ('weingut', 'Weingut', 'kind', NULL, 'weingut hochzeit schweiz', '{"kind":["winery"]}'),
                ('villa', 'Villa & Herrenhaus', 'kind', NULL, 'hochzeit villa', '{"kind":["villa"]}'),
                ('schiff', 'Schiff', 'kind', NULL, 'hochzeit auf dem schiff', '{"kind":["ship"]}'),
                ('im-freien', 'Garten & Outdoor', 'kind', NULL, 'hochzeitslocation im freien', '{"amenity":["outdoor_dining"]}'),
                ('berge', 'In den Bergen', 'kind', NULL, 'hochzeitslocation berge schweiz', '{"setting":["mountains"]}'),
                ('zuerich/hochzeitssaal', 'Hochzeitssaal Zürich', 'combo', 'zuerich', 'hochzeitssaal zürich', '{"kind":["hall"],"capacity_min":"80"}'),
                ('guenstig', 'Günstige Hochzeitslocations', 'modifier', NULL, 'günstige hochzeitslocation schweiz', '{"price":["moderate"]}'),
                ('besondere-locations', 'Besondere & ausgefallene Locations', 'modifier', NULL, 'besondere hochzeitslocation', '{"kind":["special"]}'),
                ('wallis', 'Wallis', 'region', 'wallis', 'hochzeitslocation wallis', '{}'),
                ('st-gallen', 'St. Gallen', 'region', 'st-gallen', 'hochzeitslocation st gallen', '{}'),
                ('seeland', 'Bielersee & Seeland', 'region', 'seeland', 'hochzeitslocation seeland', '{}'),
                ('murtensee', 'Murtensee', 'region', 'murtensee', 'hochzeitslocation murtensee', '{}'),
                ('sempachersee', 'Sempachersee', 'region', 'sempachersee', 'hochzeitslocation sempachersee', '{}'),
                ('hallwilersee', 'Hallwilersee', 'region', 'hallwilersee', 'hochzeitslocation hallwilersee', '{}'),
                ('rheintal', 'Rheintal', 'region', 'rheintal', 'hochzeitslocation rheintal', '{}'),
                ('rapperswil', 'Rapperswil', 'region', 'rapperswil', 'hochzeitslocation rapperswil', '{}'),
                ('chur', 'Chur', 'region', 'chur', 'hochzeitslocation chur', '{}'),
                ('lago-maggiore', 'Lago Maggiore', 'region', 'lago-maggiore', 'hochzeitslocation lago maggiore', '{}'),
                ('fricktal', 'Fricktal', 'region', 'fricktal', 'hochzeitslocation fricktal', '{}'),
                ('zug', 'Zug', 'region', 'zug', 'hochzeitslocation zug', '{}'),
                ('mit-uebernachtung', 'Hotel / mit Übernachtung', 'kind', NULL, 'hochzeitslocation mit übernachtung', '{"amenity":["overnight"]}'),
                ('kleine-hochzeit', 'Kleine Hochzeit', 'modifier', NULL, 'kleine hochzeit location', '{"guests":"50"}')
            ) AS m (slug, name, type, region, main_keyword, criteria)
            LEFT JOIN regions r ON r.slug = m.region
            SQL);

        $this->addSql(<<<'SQL'
            UPDATE landing_pages AS c SET parent_id = p.id
            FROM (VALUES
                ('bodensee', 'ostschweiz'),
                ('luzern', 'vierwaldstaettersee'),
                ('baselland', 'basel'),
                ('solothurn', 'bern'),
                ('thurgau', 'ostschweiz'),
                ('winterthur', 'zuerich'),
                ('zuerichsee', 'zuerich'),
                ('thun', 'bern'),
                ('emmental', 'bern'),
                ('appenzell', 'ostschweiz'),
                ('schwyz', 'vierwaldstaettersee'),
                ('schaffhausen', 'ostschweiz'),
                ('aarau', 'aargau'),
                ('interlaken', 'bern'),
                ('zuercher-oberland', 'zuerich'),
                ('zuerich/hochzeitssaal', 'zuerich'),
                ('st-gallen', 'ostschweiz'),
                ('seeland', 'bern'),
                ('murtensee', 'bern'),
                ('sempachersee', 'vierwaldstaettersee'),
                ('hallwilersee', 'aargau'),
                ('rheintal', 'ostschweiz'),
                ('rapperswil', 'zuerichsee'),
                ('chur', 'graubuenden'),
                ('lago-maggiore', 'tessin'),
                ('fricktal', 'aargau'),
                ('zug', 'vierwaldstaettersee')
            ) AS m (child, parent)
            JOIN landing_pages p ON p.slug = m.parent
            WHERE c.slug = m.child
            SQL);

        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF (SELECT count(*) FROM landing_pages) <> 52
                    OR (SELECT count(*) FROM landing_pages WHERE parent_id IS NOT NULL) <> 27
                    OR (SELECT count(*) FROM landing_pages WHERE region_id IS NOT NULL) <> 38 THEN
                    RAISE EXCEPTION '#66 seed: expected 52 pages, 27 parents, 38 regions';
                END IF;
            END
            $$
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE landing_pages');
    }
}
