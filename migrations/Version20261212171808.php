<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Regions (#60): `regions` (hubs and areas, an area may hang below a hub; `rule` says which
 * cantons, municipalities by BFS number and circles a region holds) and `venue_regions`
 * (which venue is in which region, why, and at most one primary region per venue).
 *
 * The 37 regions of «Seitenstruktur» are seeded here, because production needs them: the
 * rows and the 26 parents below are printed from data/geo/regions/seed.json, never typed.
 * tests/Integration/Geo/RegionSeedTest.php keeps the two equal. The migration reads no file.
 *
 * `venue_regions` stays empty: the venues are assigned by a console command, not here.
 */
final class Version20261212171808 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Regions and venue regions, with the regions of «Seitenstruktur» (#60)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE regions (
                id UUID NOT NULL,
                slug VARCHAR(80) NOT NULL,
                name VARCHAR(100) NOT NULL,
                type VARCHAR(10) NOT NULL,
                parent_id UUID DEFAULT NULL,
                main_keyword VARCHAR(150) NOT NULL,
                is_lake BOOLEAN DEFAULT FALSE NOT NULL,
                stated BOOLEAN DEFAULT FALSE NOT NULL,
                rule JSONB NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_regions PRIMARY KEY (id),
                CONSTRAINT uk_regions_slug UNIQUE (slug),
                CONSTRAINT chk_regions_type CHECK (type IN ('hub', 'area')),
                CONSTRAINT chk_regions_slug CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
                CONSTRAINT chk_regions_parent CHECK (parent_id IS NULL OR (type = 'area' AND parent_id <> id)),
                CONSTRAINT chk_regions_rule CHECK (jsonb_typeof(rule -> 'cantons') = 'array' AND jsonb_typeof(rule -> 'municipalities') = 'array' AND jsonb_typeof(rule -> 'circles') = 'array'),
                CONSTRAINT fk_regions_parent_id FOREIGN KEY (parent_id) REFERENCES regions (id) ON DELETE RESTRICT
            )
            SQL);
        $this->addSql('CREATE INDEX idx_regions_parent_id ON regions (parent_id)');

        $this->addSql(<<<'SQL'
            CREATE TABLE venue_regions (
                venue_id UUID NOT NULL,
                region_id UUID NOT NULL,
                source VARCHAR(10) NOT NULL,
                is_primary BOOLEAN DEFAULT FALSE NOT NULL,
                primary_locked BOOLEAN DEFAULT FALSE NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_venue_regions PRIMARY KEY (venue_id, region_id),
                CONSTRAINT fk_venue_regions_venue_id FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE CASCADE,
                CONSTRAINT fk_venue_regions_region_id FOREIGN KEY (region_id) REFERENCES regions (id) ON DELETE RESTRICT,
                CONSTRAINT chk_venue_regions_source CHECK (source IN ('rule', 'stated')),
                CONSTRAINT chk_venue_regions_primary_locked CHECK (is_primary OR NOT primary_locked)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_venue_regions_venue_id ON venue_regions (venue_id)');
        $this->addSql('CREATE INDEX idx_venue_regions_region_id ON venue_regions (region_id)');
        $this->addSql('CREATE UNIQUE INDEX uk_venue_regions_venue_id_primary ON venue_regions (venue_id) WHERE is_primary');

        $this->addSql(<<<'SQL'
            INSERT INTO regions (id, slug, name, type, main_keyword, is_lake, stated, rule) VALUES
                (uuidv7(), 'vierwaldstaettersee', 'Vierwaldstättersee', 'hub', 'hochzeitslocation vierwaldstättersee', TRUE, TRUE, '{"cantons":["nw","ow","sz","ur","zg"],"municipalities":[1056,1058,1061,1063,1068,1069,1207,1211,1214,1215,1217,1311,1331,1364,1366,1401,1501,1502,1504,1505,1506,1507,1510],"circles":[{"label":"Greppen","lat":47.054945,"lng":8.430581,"km":10},{"label":"Horw","lat":47.018818,"lng":8.312267,"km":10},{"label":"Luzern","lat":47.048255,"lng":8.301126,"km":10},{"label":"Meggen","lat":47.048205,"lng":8.371864,"km":10},{"label":"Vitznau","lat":47.012668,"lng":8.482961,"km":10},{"label":"Weggis","lat":47.033003,"lng":8.433912,"km":10}]}'::jsonb),
                (uuidv7(), 'zuerich', 'Zürich', 'hub', 'hochzeitslocation zürich', FALSE, FALSE, '{"cantons":["zh"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'liechtenstein', 'Liechtenstein', 'hub', 'hochzeitslocation liechtenstein', FALSE, FALSE, '{"cantons":["li"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'bern', 'Bern', 'hub', 'hochzeitslocation bern', FALSE, FALSE, '{"cantons":["be","so"],"municipalities":[2138,2250,2258,2261,2262,2265,2266,2271,2274,2275,2276,2292,2293,2294,2295,2296,2299,2300,2301,2303,2304,2305,2306,2307,2308,2309],"circles":[]}'::jsonb),
                (uuidv7(), 'basel', 'Basel', 'hub', 'hochzeitslocation basel', FALSE, FALSE, '{"cantons":["bl","bs"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'ostschweiz', 'Ostschweiz', 'hub', 'hochzeitslocation ostschweiz', FALSE, FALSE, '{"cantons":["ai","ar","gl","sg","sh","tg"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'aargau', 'Aargau', 'hub', 'hochzeitslocation aargau', FALSE, FALSE, '{"cantons":["ag"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'tessin', 'Tessin', 'hub', 'hochzeitslocation tessin', FALSE, FALSE, '{"cantons":["ti"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'graubuenden', 'Graubünden', 'hub', 'hochzeitslocation graubünden', FALSE, FALSE, '{"cantons":["gr"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'wallis', 'Wallis', 'hub', 'hochzeitslocation wallis', FALSE, FALSE, '{"cantons":[],"municipalities":[6002,6004,6007,6008,6009,6010,6011,6052,6054,6056,6057,6058,6061,6076,6077,6101,6102,6104,6109,6110,6111,6112,6113,6116,6117,6118,6119,6172,6173,6177,6181,6191,6192,6193,6194,6195,6197,6198,6199,6201,6202,6203,6204,6205,6281,6282,6283,6285,6286,6287,6288,6289,6290,6291,6292,6293,6294,6295,6296,6297,6298,6299,6300],"circles":[]}'::jsonb),
                (uuidv7(), 'bodensee', 'Bodensee', 'area', 'hochzeitslocation bodensee', TRUE, TRUE, '{"cantons":[],"municipalities":[3213,3215,3216,3217,3237,4401,4411,4421,4426,4436,4441,4451,4641,4643,4646,4651,4656,4671,4691,4696,4801,4806,4826,4851,4864],"circles":[]}'::jsonb),
                (uuidv7(), 'luzern', 'Luzern', 'area', 'hochzeitslocation luzern', FALSE, FALSE, '{"cantons":["lu"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'baselland', 'Baselland', 'area', 'hochzeitslocation baselland', FALSE, FALSE, '{"cantons":["bl"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'solothurn', 'Solothurn', 'area', 'hochzeitslocation solothurn', FALSE, FALSE, '{"cantons":["so"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'thurgau', 'Thurgau', 'area', 'hochzeitslocation thurgau', FALSE, FALSE, '{"cantons":["tg"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'winterthur', 'Winterthur', 'area', 'hochzeitslocation winterthur', FALSE, FALSE, '{"cantons":[],"municipalities":[],"circles":[{"label":"Winterthur","lat":47.500748,"lng":8.725969,"km":20}]}'::jsonb),
                (uuidv7(), 'zuerichsee', 'Zürichsee', 'area', 'hochzeitslocation zürichsee', TRUE, TRUE, '{"cantons":[],"municipalities":[135,137,138,139,141,151,152,153,154,155,156,158,159,161,261,293,295,1322,1323,1341,1344,1347,1349,3338,3340],"circles":[]}'::jsonb),
                (uuidv7(), 'thun', 'Thun', 'area', 'hochzeitslocation thun', FALSE, FALSE, '{"cantons":[],"municipalities":[566,571,575,585,593,768,929,934,938,942],"circles":[{"label":"Thun","lat":46.754919,"lng":7.625918,"km":15}]}'::jsonb),
                (uuidv7(), 'am-rhein', 'Rhein', 'area', 'hochzeitslocation am rhein', FALSE, TRUE, '{"cantons":[],"municipalities":[23,25,27,28,29,34,35,38,55,57,58,61,102,2701,2703,2766,2770,2822,2831,2915,2933,2937,2938,2939,2962,2963,2964,4161,4169,4170,4176,4177,4184,4252,4254,4255,4258,4260,4261,4306,4307,4310,4311,4313,4314,4324,4545,4546,4871],"circles":[]}'::jsonb),
                (uuidv7(), 'emmental', 'Emmental', 'area', 'hochzeitslocation emmental', FALSE, TRUE, '{"cantons":[],"municipalities":[401,402,404,405,406,407,408,409,410,411,412,413,414,415,418,420,421,422,423,424,533,552,554,556,901,902,903,904,905,906,907,908,909,951,952,955,956,957,958],"circles":[]}'::jsonb),
                (uuidv7(), 'appenzell', 'Appenzell', 'area', 'hochzeitslocation appenzell', FALSE, FALSE, '{"cantons":["ai","ar"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'schwyz', 'Schwyz', 'area', 'hochzeitslocation schwyz', FALSE, FALSE, '{"cantons":["sz"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'schaffhausen', 'Schaffhausen', 'area', 'hochzeitslocation schaffhausen', FALSE, FALSE, '{"cantons":["sh"],"municipalities":[],"circles":[]}'::jsonb),
                (uuidv7(), 'aarau', 'Aarau', 'area', 'hochzeitslocation aarau', FALSE, FALSE, '{"cantons":[],"municipalities":[],"circles":[{"label":"Aarau","lat":47.389741,"lng":8.048179,"km":15}]}'::jsonb),
                (uuidv7(), 'interlaken', 'Interlaken', 'area', 'hochzeitslocation interlaken', FALSE, FALSE, '{"cantons":[],"municipalities":[561,562,563,564,565,566,567,571,572,573,574,575,576,577,578,579,580,581,582,584,585,586,587,588,589,590,591,592,593,594,761,762,763,766,768,769,782,783,784,785,786,791,792,793,794,841,842,843],"circles":[{"label":"Interlaken","lat":46.684732,"lng":7.860123,"km":20}]}'::jsonb),
                (uuidv7(), 'zuercher-oberland', 'Zürcher Oberland', 'area', 'hochzeitslocation zürich oberland', FALSE, TRUE, '{"cantons":[],"municipalities":[111,112,113,114,115,116,117,118,119,120,121,172,173,176,177,178,180,181,182,191,192,193,194,195,196,197,198,199,200,296,297],"circles":[]}'::jsonb),
                (uuidv7(), 'st-gallen', 'St. Gallen', 'area', 'hochzeitslocation st gallen', FALSE, FALSE, '{"cantons":[],"municipalities":[],"circles":[{"label":"St. Gallen","lat":47.423437,"lng":9.372801,"km":15}]}'::jsonb),
                (uuidv7(), 'seeland', 'Bielersee & Seeland', 'area', 'hochzeitslocation seeland', FALSE, TRUE, '{"cantons":[],"municipalities":[301,302,303,304,305,306,309,310,311,312,371,372,381,382,383,385,386,387,388,389,390,391,392,393,394,491,492,493,494,495,496,497,498,499,500,501,502,723,731,732,733,734,735,736,737,738,739,740,741,742,743,744,745,746,747,748,749,750,751,754,755,756],"circles":[]}'::jsonb),
                (uuidv7(), 'murtensee', 'Murtensee', 'area', 'hochzeitslocation murtensee', TRUE, TRUE, '{"cantons":[],"municipalities":[2261,2271,2274,2275,2284,5451,5458,5464],"circles":[]}'::jsonb),
                (uuidv7(), 'sempachersee', 'Sempachersee', 'area', 'hochzeitslocation sempachersee', TRUE, TRUE, '{"cantons":[],"municipalities":[1084,1093,1094,1095,1099,1102,1103],"circles":[]}'::jsonb),
                (uuidv7(), 'hallwilersee', 'Hallwilersee', 'area', 'hochzeitslocation hallwilersee', TRUE, TRUE, '{"cantons":[],"municipalities":[1021,1030,4131,4132,4192,4196,4202,4208],"circles":[]}'::jsonb),
                (uuidv7(), 'rheintal', 'Rheintal', 'area', 'hochzeitslocation rheintal', FALSE, TRUE, '{"cantons":[],"municipalities":[3231,3232,3233,3234,3235,3236,3238,3251,3252,3253,3254,3255,3256],"circles":[]}'::jsonb),
                (uuidv7(), 'rapperswil', 'Rapperswil', 'area', 'hochzeitslocation rapperswil', FALSE, FALSE, '{"cantons":[],"municipalities":[],"circles":[{"label":"Rapperswil SG","lat":47.228197,"lng":8.823352,"km":10}]}'::jsonb),
                (uuidv7(), 'chur', 'Chur', 'area', 'hochzeitslocation chur', FALSE, FALSE, '{"cantons":[],"municipalities":[],"circles":[{"label":"Chur","lat":46.856535,"lng":9.529309,"km":20}]}'::jsonb),
                (uuidv7(), 'lago-maggiore', 'Lago Maggiore', 'area', 'hochzeitslocation lago maggiore', TRUE, TRUE, '{"cantons":[],"municipalities":[5091,5097,5113,5118,5120,5125,5131,5398],"circles":[]}'::jsonb),
                (uuidv7(), 'fricktal', 'Fricktal', 'area', 'hochzeitslocation fricktal', FALSE, TRUE, '{"cantons":[],"municipalities":[4161,4163,4164,4165,4169,4170,4172,4173,4175,4176,4177,4181,4182,4183,4184,4185,4186,4251,4252,4253,4254,4255,4256,4257,4258,4259,4260,4261,4262,4263,4264],"circles":[]}'::jsonb),
                (uuidv7(), 'zug', 'Zug', 'area', 'hochzeitslocation zug', FALSE, FALSE, '{"cantons":["zg"],"municipalities":[],"circles":[]}'::jsonb)
            SQL);

        $this->addSql(<<<'SQL'
            UPDATE regions AS c SET parent_id = p.id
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
            JOIN regions p ON p.slug = m.parent
            WHERE c.slug = m.child
            SQL);

        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF (SELECT count(*) FROM regions) <> 37 OR (SELECT count(*) FROM regions WHERE parent_id IS NOT NULL) <> 26 THEN
                    RAISE EXCEPTION '#60 seed: expected 37 regions and 26 parents';
                END IF;
            END
            $$
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE venue_regions');
        $this->addSql('DROP TABLE regions');
    }
}
