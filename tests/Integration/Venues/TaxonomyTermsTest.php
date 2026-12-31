<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Venues\Repository\TaxonomyTermRepository;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The 91 taxonomy_terms rows the migrations leave (149 before #83's form cleanup, 92 before #85): counts,
 * order, no primary position since #59, and a catalogue label for every row (and a row for
 * every label).
 */
final class TaxonomyTermsTest extends KernelTestCase
{
    private const CATALOGUE = __DIR__.'/../../../translations/venues+intl-icu.de.yaml';

    private const COUNTS = [
        'setting' => 6,
        'kind' => 13,
        'style' => 9,
        'infrastructure' => 5,
        'technology' => 4,
        'surroundings' => 4,
        'ceremony' => 7,
        'amenity' => 14,
        'dining' => 19,
        'usage' => 3,
        'language' => 5,
        'table_shape' => 3,
        'rules' => 4,
        'service' => 4,
    ];

    private Connection $connection;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
    }

    public function test_every_group_has_its_terms_at_positions_one_to_n(): void
    {
        self::assertSame(100, (int) $this->connection->fetchOne('SELECT count(*) FROM taxonomy_terms'));
        self::assertSame(array_map(static fn (TermGroup $group): string => $group->value, TermGroup::cases()), array_keys(self::COUNTS));

        foreach (self::COUNTS as $group => $count) {
            $positions = $this->connection->fetchFirstColumn('SELECT position FROM taxonomy_terms WHERE term_group = ? ORDER BY position', [$group]);

            self::assertSame(range(1, $count), array_map('intval', $positions), $group);
        }
    }

    /** The column stays (#59, P8); the only rows that had a value went with the old Gebäude-Art group. */
    public function test_no_term_has_a_primary_position(): void
    {
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM taxonomy_terms WHERE primary_position IS NOT NULL'));
    }

    public function test_the_tables_and_chairs_come_last_in_service(): void
    {
        self::assertSame('furniture_included', $this->connection->fetchOne("SELECT code FROM taxonomy_terms WHERE term_group = 'service' AND position = 4"));
    }

    public function test_every_row_has_a_label_and_every_label_a_row(): void
    {
        $rows = array_map(
            static fn (array $row): string => $row['term_group'].'.'.$row['code'],
            $this->connection->fetchAllAssociative('SELECT term_group, code FROM taxonomy_terms'),
        );

        $catalogue = Yaml::parseFile(self::CATALOGUE);
        self::assertIsArray($catalogue);
        self::assertIsArray($catalogue['term']);
        // Other forms of two groups (#89), not groups of their own: the same codes, each with a text.
        foreach (['kind_singular' => 'kind', 'setting_locative' => 'setting'] as $form => $group) {
            $forms = $catalogue['term'][$form];
            self::assertIsArray($forms);
            self::assertIsArray($catalogue['term'][$group]);
            self::assertSame(array_keys($catalogue['term'][$group]), array_keys($forms));
            self::assertNotContains('', array_map(static fn (mixed $text): string => trim((string) $text), $forms));
            unset($catalogue['term'][$form]);
        }
        $labels = [];
        foreach ($catalogue['term'] as $group => $terms) {
            self::assertIsArray($terms);
            foreach ($terms as $code => $label) {
                self::assertIsString($label);
                self::assertNotSame('', trim($label));
                $labels[] = $group.'.'.$code;
            }
        }

        self::assertEqualsCanonicalizing($rows, $labels);
    }

    public function test_repository_returns_a_group_in_position_order(): void
    {
        $repository = self::getContainer()->get(TaxonomyTermRepository::class);
        self::assertInstanceOf(TaxonomyTermRepository::class, $repository);

        $settings = $repository->byGroup(TermGroup::Setting);

        self::assertSame(['river', 'lake', 'countryside', 'mountains', 'city', 'forest'], array_map(static fn ($term): string => $term->code(), $settings));
        self::assertSame(TermGroup::Setting, $settings[0]->termGroup());
        self::assertSame('term.setting.river', 'term.'.$settings[0]->term()->group->value.'.'.$settings[0]->term()->code);
        self::assertCount(13, $repository->byGroup(TermGroup::Kind));
    }
}
