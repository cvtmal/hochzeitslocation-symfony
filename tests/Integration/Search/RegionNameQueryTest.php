<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Search\ReadModel\RegionNameQuery;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * RegionNameQuery against the regions the migration seeds; the rename runs in a rolled-back transaction.
 */
final class RegionNameQueryTest extends KernelTestCase
{
    private Connection $connection;
    private RegionNameQuery $query;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $this->query = new RegionNameQuery($connection);
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_names_a_seeded_region_by_its_slug(): void
    {
        self::assertSame('Zürich', $this->query->name('zuerich'));
    }

    public function test_an_unknown_slug_has_no_name(): void
    {
        self::assertNull($this->query->name('atlantis'));
    }

    public function test_names_several_regions_and_leaves_an_unknown_slug_out(): void
    {
        self::assertSame(
            ['zuerich' => 'Zürich', 'zuerichsee' => 'Zürichsee'],
            $this->query->names(['zuerich', 'atlantis', 'zuerichsee']),
        );
        self::assertSame([], $this->query->names(['atlantis']));
        self::assertSame([], $this->query->names([]));
    }

    public function test_names_and_name_share_the_memo(): void
    {
        $this->query->names(['zuerich', 'atlantis']);
        $this->connection->executeStatement("UPDATE regions SET name = 'Zürich und Umgebung' WHERE slug = 'zuerich'");

        self::assertSame('Zürich', $this->query->name('zuerich'));
        self::assertSame(['zuerich' => 'Zürich', 'luzern' => 'Luzern'], $this->query->names(['zuerich', 'luzern']));
    }

    public function test_is_memoized_per_slug_until_reset(): void
    {
        self::assertSame('Zürich', $this->query->name('zuerich'));
        self::assertNull($this->query->name('atlantis'));

        $this->connection->executeStatement("UPDATE regions SET name = 'Zürich und Umgebung' WHERE slug = 'zuerich'");
        $this->connection->executeStatement("UPDATE regions SET slug = 'atlantis' WHERE slug = 'zuerich'");

        self::assertSame('Zürich', $this->query->name('zuerich'));
        self::assertNull($this->query->name('atlantis'));

        $this->query->reset();
        self::assertNull($this->query->name('zuerich'));
        self::assertSame('Zürich und Umgebung', $this->query->name('atlantis'));
    }
}
