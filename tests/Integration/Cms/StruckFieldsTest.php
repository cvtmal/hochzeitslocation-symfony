<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Form\RoomData;
use App\Cms\Form\RoomType;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The Done-when test (a) of #83 (R-15): no field of the block «Gestrichen» of «Ausstattung» (the tab's lines
 * 100–114) is left. Per struck line: its terms are not in the vocabulary, a struck group is no `TermGroup` and
 * chk_taxonomy_terms_term_group refuses it, its columns are gone from the schema, and no card of either editor
 * (/admin and /konto) nor the rooms form has a child or a choice named after it. The last rows are what #83
 * removes besides the struck lines (G1 residue, rows 17 and 20), held to the same test.
 * Source of the lists: migrations/Version20261213180346.php (DELETED, MERGES, CATERING_TERMS, DROPPED_GROUPS,
 * DROPPED_COLUMNS).
 *
 * @phpstan-type StruckLine array{terms: list<string>, columns: list<string>, cardNames: list<string>, roomNames: list<string>}
 */
final class StruckFieldsTest extends KernelTestCase
{
    use BuildsEditorCardViews;
    use Factories;
    use ImportsTownDataset;

    private EntityManagerInterface $em;
    private Connection $connection;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $this->pushEditorRequest();
    }

    protected function tearDown(): void
    {
        $this->popEditorRequests();
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    /**
     * Each line: terms (`<group>` for a whole group, `<group>.<code>` for one term), dropped columns
     * (`<table>.<column>`), card children named after a dropped column, rooms form children.
     *
     * @return iterable<string, array{StruckLine}>
     */
    public static function struckLines(): iterable
    {
        yield 'line 100 Geeignet für: 21 Anlässe' => [self::line(['suitable_for'], [], [], [])];
        yield 'line 101 Gebäudeart (re-keyed by #59)' => [self::line(['building'], [], [], [])];
        yield 'line 102 Infrastruktur' => [self::line(['infrastructure.shower', 'infrastructure.backstage_rooms', 'infrastructure.lectern', 'infrastructure.heating_ventilation'], [], [], [])];
        yield 'line 103 Mobiliar: Flipchart, Magnetwand, Moderatorenkoffer' => [self::line(['furniture', 'furniture.flipchart', 'furniture.magnetic_board', 'furniture.moderation_kit'], [], [], [])];
        yield 'line 104 Mobiliar: Stühle, Tische (→ service.furniture_included)' => [self::line(['furniture.chairs', 'furniture.tables', 'vendor.furniture'], [], [], [])];
        yield 'line 105 Technik' => [self::line(['technology.interpreting_system', 'technology.tv_screens'], [], [], [])];
        yield 'line 106 Umgebung: Golf, Spa & Wellness' => [self::line(['surroundings.golf', 'surroundings.spa_wellness'], [], [], [])];
        yield 'line 107 Umgebung: Grill (→ dining.grill)' => [self::line(['surroundings.barbecue'], [], [], [])];
        yield 'line 108 Geeignet für: Party, Feier und Party' => [self::line(['suitable_for.party_celebration', 'suitable_for.party'], [], [], [])];
        yield 'line 109 Parkbereich (→ amenity.parking)' => [self::line(['amenity.parking_area'], [], [], [])];
        yield 'line 110 Eigene Küche, Catering möglich, Externe Caterer, Eigenes Catering (→ catering)' => [self::line(
            ['amenity.own_kitchen', 'amenity.catering_available', 'amenity.external_caterers'],
            ['venues.own_catering'],
            ['ownCatering'],
            [],
        )];
        // Bio and Diabetiker came back with R-68 (#90); «Alles möglich» is a button there, never a stored code.
        yield 'line 111 Essen: Alles möglich' => [self::line(['dining.anything_possible'], [], [], [])];
        yield 'line 112 Räume: Seminar, Konzert, Raumhöhe, Bodenbelag' => [self::line(
            [],
            ['rooms.capacity_seminar_min', 'rooms.capacity_seminar_max', 'rooms.capacity_concert_min', 'rooms.capacity_concert_max', 'rooms.height_m', 'rooms.floor_material', 'venues.max_room_height_m'],
            ['maxRoomHeightM', 'heightM', 'floorMaterial'],
            ['seating.seminar', 'seating.concert', 'heightM', 'floorMaterial'],
        )];
        yield 'line 113 Sprachen: sieben' => [self::line(['language.es', 'language.pt', 'language.nl', 'language.cs', 'language.ru', 'language.hu', 'language.ro'], [], [], [])];
        yield 'line 114 Öffnungszeiten (→ Beschreibung)' => [self::line([], ['venue_translations.opening_hours'], ['openingHours'], [])];
        yield 'G1 residue: Küche zur Nutzung, Dienstleister-Häkchen, Hinweis Kapazität' => [self::line(
            ['infrastructure.kitchen', 'vendor', 'vendor.flowers_decor', 'vendor.photography', 'vendor.videography', 'vendor.officiant', 'vendor.dj', 'vendor.musicians', 'vendor.wedding_planner'],
            ['venue_translations.capacity_note'],
            ['capacityNote'],
            [],
        )];
        yield 'row 17 Gäste Bankett max. (sitzend → capacity_max)' => [self::line([], ['venues.capacity_seated'], ['capacitySeated'], [])];
        yield 'row 20 Räume: Tageslicht per room, own min/max and apéro min' => [self::line(
            [],
            ['venues.daylight', 'rooms.capacity_min', 'rooms.capacity_max', 'rooms.capacity_apero_min'],
            ['daylight'],
            ['capacityMin', 'capacityMax', 'seating.apero.min'],
        )];
    }

    /**
     * @param StruckLine $line
     */
    #[DataProvider('struckLines')]
    public function test_no_struck_term_or_group_is_left_in_the_vocabulary(array $line): void
    {
        foreach ($line['terms'] as $term) {
            [$group, $code] = self::split($term);
            $count = null === $code
                ? $this->connection->fetchOne('SELECT count(*) FROM taxonomy_terms WHERE term_group = ?', [$group])
                : $this->connection->fetchOne('SELECT count(*) FROM taxonomy_terms WHERE term_group = ? AND code = ?', [$group, $code]);
            self::assertSame(0, (int) $count, $term);

            if (null !== $code) {
                continue;
            }
            self::assertNull(TermGroup::tryFrom($group), $group);
            self::assertStringContainsString('chk_taxonomy_terms_term_group', $this->refusal(
                \sprintf("INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('%s', 'probe', 1)", $group),
            ), $group);
        }
    }

    /**
     * @param StruckLine $line
     */
    #[DataProvider('struckLines')]
    public function test_no_dropped_column_is_left_in_the_schema(array $line): void
    {
        self::assertSame([], array_values(array_filter($line['columns'], $this->hasColumn(...))));
    }

    /**
     * @param StruckLine $line
     */
    #[DataProvider('struckLines')]
    public function test_no_editor_form_has_a_struck_field_or_choice(array $line): void
    {
        $groups = [];
        $codes = [];
        foreach ($line['terms'] as $term) {
            [$group, $code] = self::split($term);
            if (null === $code) {
                $groups[] = $group;
            } else {
                $codes[$group][] = $code;
            }
        }
        $names = [...$groups, ...$line['cardNames']];

        $found = [];
        foreach ($this->editorCardViews($this->em) as $editor => $views) {
            foreach ($views as $card => $view) {
                $found = [...$found, ...self::struckIn(self::cardFields($view), $names, $codes, $editor.' '.$card)];
            }
        }
        $room = $this->forms()->create(RoomType::class, new RoomData(), ['with_token' => true])->createView();
        $roomFields = self::cardFields($room);
        $found = [...$found, ...self::struckIn($roomFields, $groups, $codes, 'rooms')];
        foreach ($line['roomNames'] as $path) {
            foreach (array_keys($roomFields) as $field) {
                if ($field === $path || str_starts_with($field, $path.'.')) {
                    $found[] = 'rooms '.$field;
                }
            }
        }

        self::assertSame([], $found);
        self::assertNotSame([], $roomFields);
    }

    /**
     * Fields named after a struck name (any segment of the path) and choices that offer a struck code of a group
     * (the field's last segment is the group, as `TermChoices` names its chips).
     *
     * @param array<string, ?list<string>> $fields
     * @param list<string>                 $names
     * @param array<string, list<string>>  $codes  group → struck codes
     *
     * @return list<string>
     */
    private static function struckIn(array $fields, array $names, array $codes, string $where): array
    {
        $found = [];
        foreach ($fields as $path => $choices) {
            $segments = explode('.', $path);
            foreach (array_intersect($segments, $names) as $name) {
                $found[] = \sprintf('%s %s (%s)', $where, $path, $name);
            }
            $group = end($segments);
            foreach (array_intersect($choices ?? [], $codes[$group] ?? []) as $code) {
                $found[] = \sprintf('%s %s:%s', $where, $path, $code);
            }
        }

        return $found;
    }

    /**
     * @param list<string> $terms
     * @param list<string> $columns
     * @param list<string> $cardNames
     * @param list<string> $roomNames
     *
     * @return StruckLine
     */
    private static function line(array $terms, array $columns, array $cardNames, array $roomNames): array
    {
        return ['terms' => $terms, 'columns' => $columns, 'cardNames' => $cardNames, 'roomNames' => $roomNames];
    }

    /**
     * @return array{string, ?string} `<group>` or `<group>.<code>` → group and code (null for a whole group)
     */
    private static function split(string $term): array
    {
        $parts = explode('.', $term, 2);

        return [$parts[0], $parts[1] ?? null];
    }

    private function refusal(string $sql): string
    {
        $this->connection->createSavepoint('struck_probe');
        try {
            $this->connection->executeStatement($sql);
        } catch (DbalException $exception) {
            $this->connection->rollbackSavepoint('struck_probe');

            return $exception->getMessage();
        }
        self::fail('Not refused: '.$sql);
    }

    private function hasColumn(string $tableDotColumn): bool
    {
        [$table, $column] = explode('.', $tableDotColumn);

        return 1 === (int) $this->connection->fetchOne(
            'SELECT count(*) FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?',
            [$table, $column],
        );
    }

    private function forms(): FormFactoryInterface
    {
        $forms = self::getContainer()->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $forms);

        return $forms;
    }
}
