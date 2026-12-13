<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Venues\Repository\TaxonomyTermRepository;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The 149 taxonomy_terms rows the migrations seed: counts, order, no primary position since
 * #59, and a catalogue label for every row (and a row for every label).
 */
final class TaxonomyTermsTest extends KernelTestCase
{
    private const CATALOGUE = __DIR__.'/../../../translations/venues+intl-icu.de.yaml';

    private const COUNTS = [
        'setting' => 6,
        'kind' => 13,
        'style' => 9,
        'suitable_for' => 21,
        'infrastructure' => 9,
        'furniture' => 5,
        'technology' => 6,
        'surroundings' => 7,
        'ceremony' => 7,
        'amenity' => 19,
        'dining' => 14,
        'vendor' => 8,
        'usage' => 3,
        'language' => 12,
        'table_shape' => 3,
        'rules' => 4,
        'service' => 3,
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
        self::assertSame(149, (int) $this->connection->fetchOne('SELECT count(*) FROM taxonomy_terms'));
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

    public function test_wedding_comes_first_in_suitable_for(): void
    {
        self::assertSame('wedding', $this->connection->fetchOne("SELECT code FROM taxonomy_terms WHERE term_group = 'suitable_for' AND position = 1"));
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
