<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\ReadModel\RegionTown;
use App\Cms\ReadModel\RegionTownQuery;
use App\Tests\Integration\Geo\ImportsTownDataset;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * RegionTownQuery (#76) against the real towns.
 */
final class RegionTownQueryTest extends KernelTestCase
{
    use ImportsTownDataset;

    public function test_a_name_finds_the_town_with_its_bfs_number_and_centre(): void
    {
        $towns = $this->query()->search('Kriens');

        self::assertNotEmpty($towns);
        $kriens = $towns[0];
        self::assertSame($this->townId('Kriens', 'lu'), $kriens->id);
        self::assertSame('Kriens', $kriens->name);
        self::assertSame('6010 Kriens', $kriens->label());
        self::assertSame('lu', $kriens->cantonCode);
        self::assertSame(1059, $kriens->bfsNumber);
        self::assertEqualsWithDelta(47.03234, $kriens->lat, 0.000001);
        self::assertEqualsWithDelta(8.281898, $kriens->lng, 0.000001);
    }

    public function test_a_zip_prefix_finds_the_towns_of_that_zip(): void
    {
        $towns = $this->query()->search('6010');

        self::assertSame('6010 Kriens', $towns[0]->label());
        self::assertSame(1059, $towns[0]->bfsNumber);
    }

    public function test_an_umlaut_is_folded_and_at_most_eight_towns_come_back(): void
    {
        self::assertSame('8001 Zürich', $this->query()->search('zuerich')[0]->label());
        self::assertSame('8001 Zürich', $this->query()->search('zurich')[0]->label());
        self::assertCount(8, $this->query()->search('ba'));
    }

    public function test_less_than_two_characters_search_nothing(): void
    {
        self::assertSame([], $this->query()->search(''));
        self::assertSame([], $this->query()->search(' k '));
        self::assertSame([], $this->query()->search('8'));
    }

    public function test_by_ids_keys_the_known_towns_by_id(): void
    {
        $kriens = $this->townId('Kriens', 'lu');
        $meilen = $this->townId('Meilen', 'zh');

        $towns = $this->query()->byIds([$kriens, 'no-uuid', '019a0000-0000-7000-8000-0000000000ff', $meilen, $kriens]);

        self::assertEqualsCanonicalizing([$kriens, $meilen], array_keys($towns));
        self::assertInstanceOf(RegionTown::class, $towns[$meilen]);
        self::assertSame(156, $towns[$meilen]->bfsNumber);
        self::assertSame('8706 Meilen', $towns[$meilen]->label());
        self::assertSame([], $this->query()->byIds([]));
        self::assertSame([], $this->query()->byIds(['no-uuid']));
    }

    public function test_municipality_labels_name_every_locality_most_populous_first(): void
    {
        $labels = $this->query()->municipalityLabels([1059, 9999, 951]);

        self::assertSame([951, 1059], array_keys($labels));
        self::assertSame('Kriens, Obernau', $labels[1059]);
        self::assertSame($this->expectedLabel(951), $labels[951]);
        self::assertStringContainsString(', ', $labels[951]);
        self::assertSame([], $this->query()->municipalityLabels([]));
    }

    private function expectedLabel(int $number): string
    {
        $names = $this->connection()->fetchFirstColumn('SELECT name FROM towns WHERE bfs_number = :n ORDER BY population DESC, name', ['n' => $number]);

        return implode(', ', array_map(static fn (mixed $name): string => \is_string($name) ? $name : '', $names));
    }

    private function townId(string $name, string $canton): string
    {
        $id = $this->connection()->fetchOne('SELECT id FROM towns WHERE name = :name AND canton_code = :canton', ['name' => $name, 'canton' => $canton]);
        self::assertIsString($id);

        return $id;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function query(): RegionTownQuery
    {
        $query = self::getContainer()->get(RegionTownQuery::class);
        self::assertInstanceOf(RegionTownQuery::class, $query);

        return $query;
    }
}
