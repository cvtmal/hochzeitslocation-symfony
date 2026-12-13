<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Form cleanup (#83, R-15): every struck «Ausstattung» field leaves the schema and the vocabulary; its data is
 * deleted, re-keyed or merged as the cycle decided, so that Grill, Party, Mobiliar, Catering and Parkplätze exist
 * once. One transaction; any RAISE rolls the whole migration back and the deploy stops with the app unchanged
 * (runbook: docs/operations.md "Form cleanup (#83)").
 *
 * Rules, in order:
 * 1. The tables of the migration are locked against writers, then every count is read and printed (`#83 pre:`).
 *    No precondition guard: every step below is total (P-3).
 * 2. `venues.legal_name` is filled from the linked `crm_companies.legal_name` (1:1 by `venue_id`) where the venue's
 *    is NULL and the CRM value, trimmed, is not blank and fits 150 characters.
 * 3. `venue_translations.opening_hours` and `capacity_note`, where not blank, are appended to `description` of the
 *    same row as final paragraphs with a lead-in per locale (de, fr, it, en; another locale gets the German one),
 *    separated by a blank line; a blank description becomes the text alone. Both columns are dropped.
 * 4. `capacity_seated` wins where set: `capacity_max := capacity_seated`, `capacity_min := LEAST(capacity_min,
 *    capacity_seated)` (a NULL `capacity_min` stays NULL). The column is dropped.
 * 5. `venues.catering` (in_house, in_house_or_own, own_only, fixed_partner) from `own_catering` and the amenity
 *    ticks own_kitchen, catering_available, external_caterers, in the order of CATERING; `own_catering` is dropped.
 * 6. `rooms.daylight` takes `venues.daylight` for every room of the venue; `venues.daylight` is dropped.
 * 7. A room's own `capacity_min`/`capacity_max` fill `capacity_banquet_min`/`_max` where those are NULL and the
 *    pair stays min <= max (P-1); then the struck room columns and `venues.max_room_height_m` are dropped.
 * 8. New columns: `venues.corkage_rappen`, `overnight_rooms`, `parking_spaces`, `parking_free` (G2).
 * 9. New term `service.furniture_included`; merges in MERGES, `ON CONFLICT DO NOTHING`.
 * 10. Usage is a single choice: a venue keeps its usage term of the lowest position; a partial unique index
 *     enforces one from now on.
 * 11. The struck codes leave `venue_terms`, then `taxonomy_terms`; the groups suitable_for, furniture and vendor
 *     leave chk_taxonomy_terms_term_group.
 * 12. Positions of the touched groups are renumbered 1..n in their old order (P-4).
 * 13. Postconditions, with exact pre/post arithmetic, abort the same way.
 *
 * `updated_at` stays on every row (the pages change with the deploy, not with this row).
 *
 * Not additive: the old code reads the dropped columns and codes in the seconds between this migration and the
 * rsync (deploy-window exception, see the runbook).
 *
 * down() is best effort. It restores the schema, the vocabulary with its old positions (OLD_POSITIONS) and the
 * CHECKs; `catering` goes back to `own_catering` plus the ticks external_caterers / catering_available where the
 * value says so, `service.furniture_included` to `vendor.furniture`, `venues.daylight` to bool_or() of its rooms.
 * It cannot restore: the deleted terms (every code of DELETED and the whole groups), barbecue next to grill,
 * parking_area next to parking, furniture.chairs/tables, own_kitchen, the usage terms after the first,
 * `capacity_seated` and the capacity values it replaced, opening_hours and capacity_note (their text stays in
 * `description`), the rooms' own min/max capacity (copied values stay in banquet), seminar and concert
 * capacities, apéro min, height, floor material, `max_room_height_m`, and which legal names came from the CRM.
 * The exact old data comes only from the Neon restore. up() after down() runs again and changes nothing more.
 */
final class Version20261213180346 extends AbstractMigration
{
    private const RUNBOOK = 'See docs/operations.md "Form cleanup (#83)".';

    /**
     * Every table the migration reads and writes; locked against writers for the migration's transaction.
     * `crm_companies` is only read (rule 2), locked so its count and its fill agree.
     */
    public const array LOCKED = ['venues', 'venue_terms', 'taxonomy_terms', 'rooms', 'venue_translations', 'crm_companies'];

    /** Codes deleted with their venues' terms, nothing carried (one `#83 pre: delete <group>.<code>` line each). */
    private const DELETED = [
        'suitable_for' => ['wedding', 'family_celebration', 'birthday', 'club_event', 'party_celebration', 'class_reunion', 'private_event', 'meeting', 'conference', 'congress', 'corporate_event', 'general_assembly', 'apero', 'team_event', 'christmas_party', 'concert', 'theatre', 'party', 'sports_event', 'trade_fair', 'public_event'],
        'infrastructure' => ['shower', 'heating_ventilation', 'kitchen', 'backstage_rooms', 'lectern'],
        'furniture' => ['flipchart', 'magnetic_board', 'moderation_kit'],
        'technology' => ['interpreting_system', 'tv_screens'],
        'surroundings' => ['spa_wellness', 'golf'],
        'dining' => ['organic', 'diabetic', 'anything_possible'],
        'language' => ['es', 'pt', 'nl', 'cs', 'ru', 'hu', 'ro'],
        'vendor' => ['flowers_decor', 'photography', 'videography', 'officiant', 'dj', 'musicians', 'wedding_planner'],
    ];

    /** Target `group.code` => its source terms; a venue with any source gets the target. */
    private const MERGES = [
        'dining.grill' => [['surroundings', 'barbecue']],
        'amenity.parking' => [['amenity', 'parking_area']],
        'service.furniture_included' => [['furniture', 'chairs'], ['furniture', 'tables'], ['vendor', 'furniture']],
    ];

    /** The amenity ticks rule 5 reads; they leave the vocabulary with the merges' sources. */
    private const CATERING_TERMS = [['amenity', 'own_kitchen'], ['amenity', 'catering_available'], ['amenity', 'external_caterers']];

    /** Groups that leave the vocabulary and chk_taxonomy_terms_term_group whole. */
    private const DROPPED_GROUPS = ['suitable_for', 'furniture', 'vendor'];

    /** chk_taxonomy_terms_term_group before (in App\Venues\ValueObject\TermGroup case order at HEAD e432e67). */
    private const OLD_GROUPS = ['setting', 'kind', 'style', 'suitable_for', 'infrastructure', 'furniture', 'technology', 'surroundings', 'ceremony', 'amenity', 'dining', 'vendor', 'usage', 'language', 'table_shape', 'rules', 'service'];

    /**
     * Every group this migration changes, its codes in their `position` order (1..n) at HEAD e432e67, read from the
     * lane database before writing (.rpi-tracking/implement/vocab-head.txt). up() renumbers these groups; down()
     * puts every code back at its position here.
     */
    private const OLD_POSITIONS = [
        'suitable_for' => ['wedding', 'family_celebration', 'birthday', 'club_event', 'party_celebration', 'class_reunion', 'private_event', 'meeting', 'conference', 'congress', 'corporate_event', 'general_assembly', 'apero', 'team_event', 'christmas_party', 'concert', 'theatre', 'party', 'sports_event', 'trade_fair', 'public_event'],
        'infrastructure' => ['wifi', 'air_conditioning', 'stage', 'shower', 'cloakroom', 'heating_ventilation', 'kitchen', 'backstage_rooms', 'lectern'],
        'furniture' => ['flipchart', 'magnetic_board', 'moderation_kit', 'chairs', 'tables'],
        'technology' => ['sound_system', 'projector_screen', 'interpreting_system', 'lighting_system', 'tv_screens', 'microphone'],
        'surroundings' => ['garden', 'spa_wellness', 'terrace', 'playground', 'barbecue', 'golf', 'outdoor_apero'],
        'amenity' => ['overnight', 'panorama', 'lake_view', 'dance_floor', 'kids_room', 'outdoor_dining', 'parking', 'parking_area', 'own_kitchen', 'catering_available', 'external_caterers', 'corkage', 'wheelchair_access', 'public_transport', 'tent', 'dogs_allowed', 'wedding_suite', 'childcare', 'shuttle'],
        'dining' => ['vegetarian', 'vegan', 'gluten_free', 'organic', 'allergy_friendly', 'diabetic', 'halal', 'kosher', 'kids_menu', 'wedding_cake', 'buffet', 'grill', 'anything_possible', 'drinks_flat_rate'],
        'vendor' => ['flowers_decor', 'photography', 'videography', 'officiant', 'dj', 'musicians', 'furniture', 'wedding_planner'],
        'language' => ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl', 'cs', 'ru', 'hu', 'gsw', 'ro'],
        'service' => ['changing_room', 'coordinator', 'decoration_included'],
    ];

    /**
     * Rule 5 on venue `v`, first match wins. `{own}`: own_catering allowed or the tick external_caterers;
     * `{in_house}`: the tick catering_available or own_kitchen.
     */
    private const CATERING = [
        'fixed_partner' => "v.own_catering = 'fixed_caterer'",
        'in_house_or_own' => '{own} AND {in_house}',
        'own_only' => '{own}',
        'in_house' => '{in_house}',
    ];

    /** Rule 7 on a room: its banquet pair after the fill, min <= max kept. */
    private const BANQUET_MAX = 'COALESCE(capacity_banquet_max, CASE WHEN capacity_banquet_min IS NULL OR capacity_max >= capacity_banquet_min THEN capacity_max END)';
    private const BANQUET_MIN = 'COALESCE(capacity_banquet_min, CASE WHEN {banquet_max} IS NULL OR capacity_min <= {banquet_max} THEN capacity_min END)';

    /** Columns rule 3, 4, 5, 6 and 7 drop: table => columns. */
    private const DROPPED_COLUMNS = [
        'venue_translations' => ['opening_hours', 'capacity_note'],
        'venues' => ['capacity_seated', 'own_catering', 'daylight', 'max_room_height_m'],
        'rooms' => ['capacity_min', 'capacity_max', 'capacity_apero_min', 'capacity_seminar_min', 'capacity_seminar_max', 'capacity_concert_min', 'capacity_concert_max', 'height_m', 'floor_material'],
    ];

    /** Rule 3: locale => [opening hours lead-in, capacity lead-in]; any other locale gets `de`. */
    private const LEAD_INS = [
        'de' => ['Öffnungszeiten:', 'Kapazität:'],
        'fr' => ['Heures d\'ouverture :', 'Capacité :'],
        'it' => ['Orari di apertura:', 'Capacità:'],
        'en' => ['Opening hours:', 'Capacity:'],
    ];

    public function getDescription(): string
    {
        return 'form-cleanup: struck Ausstattung fields removed, their data deleted, re-keyed or merged (#83)';
    }

    public function up(Schema $schema): void
    {
        // Doctrine opened the transaction before up(). The lock comes before the first count, so the counts and the
        // postconditions see the same data: SHARE ROW EXCLUSIVE lets reads through and makes writers wait; the later
        // ALTER TABLEs take ACCESS EXCLUSIVE, so readers wait too from there. lock_timeout turns a long wait into a
        // rollback instead of a hung deploy.
        $this->connection->executeStatement("SET LOCAL lock_timeout = '15s'");
        $this->connection->executeStatement('LOCK TABLE '.implode(', ', self::LOCKED).' IN SHARE ROW EXCLUSIVE MODE');

        $pre = [];
        foreach ($this->preCounts() as $label => $sql) {
            $pre[$label] = (int) $this->connection->fetchOne($sql);
            $this->write(\sprintf('#83 pre: %s = %d', $label, $pre[$label]));
        }

        // Rule 2.
        $this->addSql(<<<'SQL'
            UPDATE venues v SET legal_name = btrim(c.legal_name)
            FROM crm_companies c
            WHERE c.venue_id = v.id AND v.legal_name IS NULL AND btrim(c.legal_name) <> '' AND char_length(btrim(c.legal_name)) <= 150
            SQL);

        // Rule 3.
        $this->addSql(\sprintf(<<<'SQL'
            UPDATE venue_translations SET description = array_to_string(ARRAY[
                NULLIF(rtrim(description, E' \t\r\n'), ''),
                CASE WHEN btrim(opening_hours) <> '' THEN %s || ' ' || btrim(opening_hours) END,
                CASE WHEN btrim(capacity_note) <> '' THEN %s || ' ' || btrim(capacity_note) END
            ], E'\n\n')
            WHERE btrim(opening_hours) <> '' OR btrim(capacity_note) <> ''
            SQL, $this->leadIn(0), $this->leadIn(1)));
        $this->addSql('ALTER TABLE venue_translations DROP COLUMN opening_hours, DROP COLUMN capacity_note');

        // Rule 4. LEAST() skips NULL, so a NULL capacity_min is kept NULL explicitly.
        $this->addSql(<<<'SQL'
            UPDATE venues SET capacity_max = capacity_seated,
                capacity_min = CASE WHEN capacity_min IS NULL THEN NULL ELSE LEAST(capacity_min, capacity_seated) END
            WHERE capacity_seated IS NOT NULL
            SQL);
        $this->addSql('ALTER TABLE venues DROP CONSTRAINT chk_venues_capacity_seated, DROP COLUMN capacity_seated');

        // Rule 5.
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN catering VARCHAR(20) DEFAULT NULL,
                ADD CONSTRAINT chk_venues_catering CHECK (catering IN ('in_house', 'in_house_or_own', 'own_only', 'fixed_partner'))
            SQL);
        $this->addSql(\sprintf('UPDATE venues v SET catering = %s WHERE %s', $this->cateringCase(), $this->cateringSignal()));
        $this->addSql('ALTER TABLE venues DROP CONSTRAINT chk_venues_own_catering, DROP COLUMN own_catering');

        // Rule 6.
        $this->addSql('ALTER TABLE rooms ADD COLUMN daylight BOOLEAN DEFAULT NULL');
        $this->addSql('UPDATE rooms r SET daylight = v.daylight FROM venues v WHERE v.id = r.venue_id AND v.daylight IS NOT NULL');
        $this->addSql('ALTER TABLE venues DROP COLUMN daylight');

        // Rule 7. Both SET expressions read the row before the update.
        $this->addSql(\sprintf(
            'UPDATE rooms SET capacity_banquet_max = %s, capacity_banquet_min = %s WHERE %s',
            self::BANQUET_MAX,
            $this->banquetMin(),
            $this->banquetFilled(),
        ));
        // Dropping a column drops every CHECK naming it; chk_rooms_capacity_apero names apéro min too, so it is
        // dropped by hand and re-added for apéro max alone.
        $this->addSql(<<<'SQL'
            ALTER TABLE rooms
                DROP CONSTRAINT chk_rooms_capacity,
                DROP CONSTRAINT chk_rooms_capacity_apero,
                DROP CONSTRAINT chk_rooms_capacity_seminar,
                DROP CONSTRAINT chk_rooms_capacity_concert,
                DROP CONSTRAINT chk_rooms_height_m,
                DROP CONSTRAINT chk_rooms_floor_material,
                DROP COLUMN capacity_min,
                DROP COLUMN capacity_max,
                DROP COLUMN capacity_apero_min,
                DROP COLUMN capacity_seminar_min,
                DROP COLUMN capacity_seminar_max,
                DROP COLUMN capacity_concert_min,
                DROP COLUMN capacity_concert_max,
                DROP COLUMN height_m,
                DROP COLUMN floor_material,
                ADD CONSTRAINT chk_rooms_capacity_apero CHECK (capacity_apero_max BETWEEN 1 AND 50000)
            SQL);
        $this->addSql('ALTER TABLE venues DROP CONSTRAINT chk_venues_max_room_height_m, DROP COLUMN max_room_height_m');

        // Rule 8.
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN corkage_rappen BIGINT DEFAULT NULL,
                ADD COLUMN overnight_rooms INTEGER DEFAULT NULL,
                ADD COLUMN parking_spaces INTEGER DEFAULT NULL,
                ADD COLUMN parking_free BOOLEAN DEFAULT NULL,
                ADD CONSTRAINT chk_venues_corkage CHECK (corkage_rappen BETWEEN 0 AND 1000000000),
                ADD CONSTRAINT chk_venues_overnight_rooms CHECK (overnight_rooms BETWEEN 1 AND 5000),
                ADD CONSTRAINT chk_venues_parking_spaces CHECK (parking_spaces BETWEEN 1 AND 100000)
            SQL);

        // Rule 9.
        $this->addSql("INSERT INTO taxonomy_terms (term_group, code, position, primary_position) VALUES ('service', 'furniture_included', 4, NULL)");
        foreach (self::MERGES as $target => $sources) {
            [$group, $code] = explode('.', $target);
            $this->addSql(\sprintf(
                "INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) SELECT DISTINCT venue_id, '%s', '%s', FALSE FROM venue_terms WHERE (term_group, term_code) IN (%s) ON CONFLICT (venue_id, term_group, term_code) DO NOTHING",
                $group,
                $code,
                $this->pairs($sources),
            ));
        }

        // Rule 10.
        $this->addSql(<<<'SQL'
            DELETE FROM venue_terms vt
            USING (
                SELECT x.venue_id, x.term_code, row_number() OVER (PARTITION BY x.venue_id ORDER BY t.position, x.term_code) AS place
                FROM venue_terms x
                JOIN taxonomy_terms t ON t.term_group = x.term_group AND t.code = x.term_code
                WHERE x.term_group = 'usage'
            ) r
            WHERE vt.term_group = 'usage' AND vt.venue_id = r.venue_id AND vt.term_code = r.term_code AND r.place > 1
            SQL);
        $this->addSql("CREATE UNIQUE INDEX uk_venue_terms_venue_id_usage ON venue_terms (venue_id) WHERE term_group = 'usage'");

        // Rule 11. fk_venue_terms_term is ON DELETE RESTRICT, so the venues' terms go first.
        $removed = \sprintf('term_group IN (%s) OR (term_group, %%s) IN (%s)', $this->list(self::DROPPED_GROUPS), $this->pairs($this->removedPairs()));
        $this->addSql('DELETE FROM venue_terms WHERE '.\sprintf($removed, 'term_code'));
        $this->addSql('DELETE FROM taxonomy_terms WHERE '.\sprintf($removed, 'code'));
        $this->addSql('ALTER TABLE taxonomy_terms DROP CONSTRAINT chk_taxonomy_terms_term_group');
        $this->addSql(\sprintf(
            'ALTER TABLE taxonomy_terms ADD CONSTRAINT chk_taxonomy_terms_term_group CHECK (term_group IN (%s))',
            $this->list(array_values(array_diff(self::OLD_GROUPS, self::DROPPED_GROUPS))),
        ));

        // Rule 12. position is unique per group, so the rows step aside first.
        $renumbered = $this->list(array_values(array_diff(array_keys(self::OLD_POSITIONS), self::DROPPED_GROUPS)));
        $this->addSql(\sprintf('UPDATE taxonomy_terms SET position = position + 1000 WHERE term_group IN (%s)', $renumbered));
        $this->addSql(\sprintf(
            'UPDATE taxonomy_terms t SET position = r.place FROM (SELECT term_group, code, row_number() OVER (PARTITION BY term_group ORDER BY position) AS place FROM taxonomy_terms WHERE term_group IN (%s)) r WHERE t.term_group = r.term_group AND t.code = r.code',
            $renumbered,
        ));

        $this->addSql($this->postconditions($pre));
    }

    public function down(Schema $schema): void
    {
        // Not complete (see the class comment): schema and vocabulary come back exactly, the data only where a new
        // value names an old one. The exact old data comes only from the Neon restore.
        $this->addSql('DROP INDEX uk_venue_terms_venue_id_usage');

        $this->addSql('ALTER TABLE taxonomy_terms DROP CONSTRAINT chk_taxonomy_terms_term_group');
        $this->addSql(\sprintf('ALTER TABLE taxonomy_terms ADD CONSTRAINT chk_taxonomy_terms_term_group CHECK (term_group IN (%s))', $this->list(self::OLD_GROUPS)));
        $groups = $this->list(array_keys(self::OLD_POSITIONS));
        $this->addSql(\sprintf('UPDATE taxonomy_terms SET position = position + 1000 WHERE term_group IN (%s)', $groups));
        $this->addSql(\sprintf(
            'INSERT INTO taxonomy_terms (term_group, code, position, primary_position) SELECT o.term_group, o.code, o.position, NULL FROM %s WHERE NOT EXISTS (SELECT 1 FROM taxonomy_terms t WHERE t.term_group = o.term_group AND t.code = o.code)',
            $this->oldPositions(),
        ));
        $this->addSql(\sprintf(
            'UPDATE taxonomy_terms t SET position = o.position FROM %s WHERE t.term_group = o.term_group AND t.code = o.code AND t.position > 1000',
            $this->oldPositions(),
        ));

        $this->addSql("INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) SELECT venue_id, 'vendor', 'furniture', FALSE FROM venue_terms WHERE term_group = 'service' AND term_code = 'furniture_included' ON CONFLICT (venue_id, term_group, term_code) DO NOTHING");
        $this->addSql("DELETE FROM venue_terms WHERE term_group = 'service' AND term_code = 'furniture_included'");
        $this->addSql("DELETE FROM taxonomy_terms WHERE term_group = 'service' AND code = 'furniture_included'");

        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                ADD COLUMN own_catering VARCHAR(20) DEFAULT NULL,
                ADD COLUMN daylight BOOLEAN DEFAULT NULL,
                ADD COLUMN max_room_height_m NUMERIC(4, 2) DEFAULT NULL,
                ADD COLUMN capacity_seated INTEGER DEFAULT NULL,
                ADD CONSTRAINT chk_venues_own_catering CHECK (own_catering IN ('allowed', 'fixed_caterer')),
                ADD CONSTRAINT chk_venues_max_room_height_m CHECK (max_room_height_m > 0 AND max_room_height_m <= 30),
                ADD CONSTRAINT chk_venues_capacity_seated CHECK (capacity_seated BETWEEN 1 AND 50000)
            SQL);
        $this->addSql("UPDATE venues SET own_catering = CASE catering WHEN 'fixed_partner' THEN 'fixed_caterer' ELSE 'allowed' END WHERE catering IN ('fixed_partner', 'in_house_or_own', 'own_only')");
        $this->addSql("INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) SELECT id, 'amenity', 'external_caterers', FALSE FROM venues WHERE catering IN ('in_house_or_own', 'own_only')");
        $this->addSql("INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) SELECT id, 'amenity', 'catering_available', FALSE FROM venues WHERE catering IN ('in_house_or_own', 'in_house')");
        $this->addSql('UPDATE venues v SET daylight = d.daylight FROM (SELECT venue_id, bool_or(daylight) AS daylight FROM rooms WHERE daylight IS NOT NULL GROUP BY venue_id) d WHERE v.id = d.venue_id');
        $this->addSql(<<<'SQL'
            ALTER TABLE venues
                DROP CONSTRAINT chk_venues_catering,
                DROP CONSTRAINT chk_venues_corkage,
                DROP CONSTRAINT chk_venues_overnight_rooms,
                DROP CONSTRAINT chk_venues_parking_spaces,
                DROP COLUMN catering,
                DROP COLUMN corkage_rappen,
                DROP COLUMN overnight_rooms,
                DROP COLUMN parking_spaces,
                DROP COLUMN parking_free
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE rooms
                DROP CONSTRAINT chk_rooms_capacity_apero,
                DROP COLUMN daylight,
                ADD COLUMN capacity_min INTEGER DEFAULT NULL,
                ADD COLUMN capacity_max INTEGER DEFAULT NULL,
                ADD COLUMN height_m NUMERIC(4, 2) DEFAULT NULL,
                ADD COLUMN floor_material VARCHAR(20) DEFAULT NULL,
                ADD COLUMN capacity_seminar_min INTEGER DEFAULT NULL,
                ADD COLUMN capacity_seminar_max INTEGER DEFAULT NULL,
                ADD COLUMN capacity_apero_min INTEGER DEFAULT NULL,
                ADD COLUMN capacity_concert_min INTEGER DEFAULT NULL,
                ADD COLUMN capacity_concert_max INTEGER DEFAULT NULL,
                ADD CONSTRAINT chk_rooms_capacity CHECK ((capacity_min IS NULL OR capacity_min BETWEEN 1 AND 50000) AND (capacity_max IS NULL OR capacity_max BETWEEN 1 AND 50000) AND (capacity_min IS NULL OR capacity_max IS NULL OR capacity_min <= capacity_max)),
                ADD CONSTRAINT chk_rooms_height_m CHECK (height_m > 0 AND height_m <= 30),
                ADD CONSTRAINT chk_rooms_floor_material CHECK (floor_material IN ('various', 'parquet', 'carpet', 'stone', 'wood')),
                ADD CONSTRAINT chk_rooms_capacity_seminar CHECK ((capacity_seminar_min IS NULL OR capacity_seminar_min BETWEEN 1 AND 50000) AND (capacity_seminar_max IS NULL OR capacity_seminar_max BETWEEN 1 AND 50000) AND (capacity_seminar_min IS NULL OR capacity_seminar_max IS NULL OR capacity_seminar_min <= capacity_seminar_max)),
                ADD CONSTRAINT chk_rooms_capacity_apero CHECK ((capacity_apero_min IS NULL OR capacity_apero_min BETWEEN 1 AND 50000) AND (capacity_apero_max IS NULL OR capacity_apero_max BETWEEN 1 AND 50000) AND (capacity_apero_min IS NULL OR capacity_apero_max IS NULL OR capacity_apero_min <= capacity_apero_max)),
                ADD CONSTRAINT chk_rooms_capacity_concert CHECK ((capacity_concert_min IS NULL OR capacity_concert_min BETWEEN 1 AND 50000) AND (capacity_concert_max IS NULL OR capacity_concert_max BETWEEN 1 AND 50000) AND (capacity_concert_min IS NULL OR capacity_concert_max IS NULL OR capacity_concert_min <= capacity_concert_max))
            SQL);

        $this->addSql('ALTER TABLE venue_translations ADD COLUMN capacity_note VARCHAR(250) DEFAULT NULL, ADD COLUMN opening_hours VARCHAR(250) DEFAULT NULL');
    }

    /**
     * Label => count query, in the order of the rules; each label is a `#83 pre:` line and a row of the runbook's
     * read-only query.
     *
     * @return array<string, string>
     */
    private function preCounts(): array
    {
        $tick = static fn (string $group, string $code): string => \sprintf(
            "EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = '%s' AND x.term_code = '%s')",
            $group,
            $code,
        );
        $blankDescription = "(description IS NULL OR btrim(description) = '')";
        $textMoved = "(btrim(opening_hours) <> '' OR btrim(capacity_note) <> '')";
        $roomCapacityLost = \sprintf(
            '(capacity_min IS NOT NULL AND %s IS DISTINCT FROM capacity_min) OR (capacity_max IS NOT NULL AND %s IS DISTINCT FROM capacity_max)',
            $this->banquetMin(),
            self::BANQUET_MAX,
        );

        $counts = [
            'venues' => 'SELECT count(*) FROM venues',
            'legal_name set' => 'SELECT count(*) FROM venues WHERE legal_name IS NOT NULL',
            'legal_name fill from crm' => "SELECT count(*) FROM venues v JOIN crm_companies c ON c.venue_id = v.id WHERE v.legal_name IS NULL AND btrim(c.legal_name) <> '' AND char_length(btrim(c.legal_name)) <= 150",
            'legal_name conflict' => 'SELECT count(*) FROM venues v JOIN crm_companies c ON c.venue_id = v.id WHERE v.legal_name IS NOT NULL AND btrim(c.legal_name) <> v.legal_name AND btrim(c.legal_name) <> \'\'',
            'legal_name crm too long' => 'SELECT count(*) FROM venues v JOIN crm_companies c ON c.venue_id = v.id WHERE v.legal_name IS NULL AND char_length(btrim(c.legal_name)) > 150',
            'opening_hours set' => "SELECT count(*) FROM venue_translations WHERE btrim(opening_hours) <> ''",
            'capacity_note set' => "SELECT count(*) FROM venue_translations WHERE btrim(capacity_note) <> ''",
            'description empty' => 'SELECT count(*) FROM venue_translations WHERE '.$blankDescription,
            'description empty, text moved' => \sprintf('SELECT count(*) FROM venue_translations WHERE %s AND %s', $blankDescription, $textMoved),
            'capacity_seated set' => 'SELECT count(*) FROM venues WHERE capacity_seated IS NOT NULL',
            'capacity_seated <> max' => 'SELECT count(*) FROM venues WHERE capacity_seated <> capacity_max',
            'capacity_seated < max' => 'SELECT count(*) FROM venues WHERE capacity_seated < capacity_max',
            'capacity_seated < min' => 'SELECT count(*) FROM venues WHERE capacity_seated < capacity_min',
            'catering signal' => 'SELECT count(*) FROM venues v WHERE '.$this->cateringSignal(),
        ];
        foreach (array_keys(self::CATERING) as $value) {
            $counts['catering '.$value] = \sprintf("SELECT count(*) FROM venues v WHERE %s = '%s'", $this->cateringCase(), $value);
        }
        $counts += [
            'daylight set' => 'SELECT count(*) FROM venues WHERE daylight IS NOT NULL',
            'daylight set, no room' => 'SELECT count(*) FROM venues v WHERE v.daylight IS NOT NULL AND NOT EXISTS (SELECT 1 FROM rooms r WHERE r.venue_id = v.id)',
            'rooms of daylight venues' => 'SELECT count(*) FROM rooms r JOIN venues v ON v.id = r.venue_id WHERE v.daylight IS NOT NULL',
            'rooms capacity set' => 'SELECT count(*) FROM rooms WHERE capacity_min IS NOT NULL OR capacity_max IS NOT NULL',
            'rooms banquet filled' => 'SELECT count(*) FROM rooms WHERE '.$this->banquetFilled(),
            'rooms capacity not carried' => 'SELECT count(*) FROM rooms WHERE '.$roomCapacityLost,
            'rooms struck data' => 'SELECT count(*) FROM rooms WHERE capacity_apero_min IS NOT NULL OR capacity_seminar_min IS NOT NULL OR capacity_seminar_max IS NOT NULL OR capacity_concert_min IS NOT NULL OR capacity_concert_max IS NOT NULL OR height_m IS NOT NULL OR floor_material IS NOT NULL',
            'max_room_height set' => 'SELECT count(*) FROM venues WHERE max_room_height_m IS NOT NULL',
        ];
        foreach (self::MERGES as $target => $sources) {
            [$group, $code] = explode('.', $target);
            $hasSource = \sprintf('EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND (x.term_group, x.term_code) IN (%s))', $this->pairs($sources));
            $counts['merge '.$target.' sources'] = 'SELECT count(*) FROM venues v WHERE '.$hasSource;
            $counts['merge '.$target.' already'] = \sprintf('SELECT count(*) FROM venues v WHERE %s AND %s', $hasSource, $tick($group, $code));
            $counts['merge '.$target.' after'] = \sprintf('SELECT count(*) FROM venues v WHERE %s OR %s', $hasSource, $tick($group, $code));
        }
        $counts += [
            'usage > 1' => "SELECT count(*) FROM (SELECT venue_id FROM venue_terms WHERE term_group = 'usage' GROUP BY venue_id HAVING count(*) > 1) x",
            'usage rows removed' => "SELECT COALESCE(sum(n - 1), 0) FROM (SELECT count(*) AS n FROM venue_terms WHERE term_group = 'usage' GROUP BY venue_id) x",
        ];
        foreach (self::DELETED as $group => $codes) {
            foreach ($codes as $code) {
                $counts[\sprintf('delete %s.%s', $group, $code)] = \sprintf("SELECT count(*) FROM venue_terms WHERE term_group = '%s' AND term_code = '%s'", $group, $code);
            }
        }
        $counts += [
            'vendor ticks, no partner' => "SELECT count(*) FROM venues v WHERE EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'vendor' AND x.term_code <> 'furniture') AND NOT EXISTS (SELECT 1 FROM venue_partners p WHERE p.venue_id = v.id)",
            'summary > 160' => 'SELECT count(*) FROM venue_translations WHERE char_length(summary) > 160',
        ];

        return $counts;
    }

    /**
     * Evaluated when the SQL runs, after every step. One RAISE names every failing check as
     * `<code>: expected <n>, got <m>`.
     *
     * @param array<string, int> $pre
     */
    private function postconditions(array $pre): string
    {
        $checks = [
            'P-venues' => [$pre['venues'], 'SELECT count(*) FROM venues'],
            'P-legal-name' => [$pre['legal_name set'] + $pre['legal_name fill from crm'], 'SELECT count(*) FROM venues WHERE legal_name IS NOT NULL'],
            'P-description' => [$pre['description empty'] - $pre['description empty, text moved'], "SELECT count(*) FROM venue_translations WHERE description IS NULL OR btrim(description) = ''"],
            'P-catering' => [$pre['catering signal'], 'SELECT count(*) FROM venues WHERE catering IS NOT NULL'],
        ];
        foreach (array_keys(self::CATERING) as $value) {
            $checks['P-catering-'.$value] = [$pre['catering '.$value], \sprintf("SELECT count(*) FROM venues WHERE catering = '%s'", $value)];
        }
        $checks['P-daylight'] = [$pre['rooms of daylight venues'], 'SELECT count(*) FROM rooms WHERE daylight IS NOT NULL'];
        foreach (array_keys(self::MERGES) as $target) {
            [$group, $code] = explode('.', $target);
            $checks['P-merge-'.$target] = [$pre['merge '.$target.' after'], \sprintf("SELECT count(*) FROM venue_terms WHERE term_group = '%s' AND term_code = '%s'", $group, $code)];
        }

        $removed = \sprintf('term_group IN (%s) OR (term_group, %%s) IN (%s)', $this->list(self::DROPPED_GROUPS), $this->pairs($this->removedPairs()));
        $checks += [
            'P-usage' => [0, "SELECT count(*) FROM (SELECT venue_id FROM venue_terms WHERE term_group = 'usage' GROUP BY venue_id HAVING count(*) > 1) x"],
            'P-venue-terms' => [0, 'SELECT count(*) FROM venue_terms WHERE '.\sprintf($removed, 'term_code')],
            'P-terms' => [0, 'SELECT count(*) FROM taxonomy_terms WHERE '.\sprintf($removed, 'code')],
            'P-positions' => [0, 'SELECT count(*) FROM (SELECT term_group FROM taxonomy_terms GROUP BY term_group HAVING min(position) <> 1 OR max(position) <> count(*)) x'],
            'P-columns' => [0, \sprintf('SELECT count(*) FROM information_schema.columns WHERE table_schema = current_schema() AND (table_name, column_name) IN (%s)', $this->droppedColumns())],
        ];

        $body = '';
        foreach ($checks as $code => [$expected, $sql]) {
            $body .= \sprintf(
                "    n := (%s);\n    IF n <> %d THEN failed := array_append(failed, format('%%s: expected %%s, got %%s', %s, %d, n)); END IF;\n",
                $sql,
                $expected,
                $this->connection->quote($code),
                $expected,
            );
        }

        return \sprintf(<<<'SQL'
            DO $$
            DECLARE
                n bigint;
                failed text[] := '{}';
            BEGIN
            %s
                IF cardinality(failed) > 0 THEN
                    RAISE EXCEPTION '#83 postcondition failed: %%. Nothing was changed. %s', array_to_string(failed, '; ');
                END IF;
            END
            $$
            SQL, $body, self::RUNBOOK);
    }

    /** Rule 5 as a CASE on venue `v`; NULL when no signal is set. */
    private function cateringCase(): string
    {
        $own = "(COALESCE(v.own_catering = 'allowed', FALSE) OR EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'amenity' AND x.term_code = 'external_caterers'))";
        $inHouse = "EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'amenity' AND x.term_code IN ('catering_available', 'own_kitchen'))";

        $case = 'CASE';
        foreach (self::CATERING as $value => $condition) {
            $case .= \sprintf(" WHEN %s THEN '%s'", strtr($condition, ['{own}' => $own, '{in_house}' => $inHouse]), $value);
        }

        return $case.' END';
    }

    /** Venue `v` has own_catering or one of CATERING_TERMS. */
    private function cateringSignal(): string
    {
        return \sprintf(
            '(v.own_catering IS NOT NULL OR EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND (x.term_group, x.term_code) IN (%s)))',
            $this->pairs(self::CATERING_TERMS),
        );
    }

    private function banquetMin(): string
    {
        return strtr(self::BANQUET_MIN, ['{banquet_max}' => self::BANQUET_MAX]);
    }

    /** A room whose banquet pair rule 7 changes. */
    private function banquetFilled(): string
    {
        return \sprintf('(%s IS DISTINCT FROM capacity_banquet_min OR %s IS DISTINCT FROM capacity_banquet_max)', $this->banquetMin(), self::BANQUET_MAX);
    }

    /** Rule 3's lead-in (0 opening hours, 1 capacity) as a CASE on `locale`. */
    private function leadIn(int $which): string
    {
        $case = 'CASE locale';
        foreach (self::LEAD_INS as $locale => $leadIns) {
            if ('de' !== $locale) {
                $case .= \sprintf(' WHEN %s THEN %s', $this->connection->quote($locale), $this->connection->quote($leadIns[$which]));
            }
        }

        return \sprintf('(%s ELSE %s END)', $case, $this->connection->quote(self::LEAD_INS['de'][$which]));
    }

    /**
     * Every (group, code) rule 11 removes outside the dropped groups: DELETED, the merges' sources, CATERING_TERMS.
     *
     * @return list<array{string, string}>
     */
    private function removedPairs(): array
    {
        $pairs = [];
        foreach (self::DELETED as $group => $codes) {
            foreach ($codes as $code) {
                $pairs[] = [$group, $code];
            }
        }
        foreach (self::MERGES as $sources) {
            array_push($pairs, ...$sources);
        }
        array_push($pairs, ...self::CATERING_TERMS);

        return array_values(array_filter($pairs, static fn (array $pair): bool => !\in_array($pair[0], self::DROPPED_GROUPS, true)));
    }

    /** @param list<array{string, string}> $pairs */
    private function pairs(array $pairs): string
    {
        return implode(', ', array_map(static fn (array $pair): string => \sprintf("('%s', '%s')", $pair[0], $pair[1]), $pairs));
    }

    /** @param list<string> $values */
    private function list(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));
    }

    private function droppedColumns(): string
    {
        $pairs = [];
        foreach (self::DROPPED_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $pairs[] = [$table, $column];
            }
        }

        return $this->pairs($pairs);
    }

    /** OLD_POSITIONS as a table expression `o (term_group, code, position)`. */
    private function oldPositions(): string
    {
        $rows = [];
        foreach (self::OLD_POSITIONS as $group => $codes) {
            foreach ($codes as $index => $code) {
                $rows[] = \sprintf("('%s', '%s', %d)", $group, $code, $index + 1);
            }
        }

        return '(VALUES '.implode(', ', $rows).') o (term_group, code, position)';
    }
}
