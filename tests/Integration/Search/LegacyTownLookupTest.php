<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Search\ReadModel\LegacyTownLookup;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * LegacyTownLookup against the imported towns of `app_test`: a town is found by its canton's slug
 * and its own, and only in its own canton.
 */
final class LegacyTownLookupTest extends KernelTestCase
{
    private Connection $connection;
    private LegacyTownLookup $lookup;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->lookup = new LegacyTownLookup($connection);
    }

    public function test_a_town_is_found_by_its_canton_and_its_slug(): void
    {
        $expected = $this->connection->fetchOne("SELECT id FROM towns WHERE canton_code = 'zh' AND slug = 'zuerich'");
        self::assertIsString($expected);

        self::assertSame($expected, $this->lookup->id('zuerich', 'zuerich'));
    }

    public function test_an_unknown_town_or_another_canton_is_null(): void
    {
        self::assertNull($this->lookup->id('zuerich', 'gibt-es-nicht'));
        self::assertNull($this->lookup->id('bern', 'zuerich'));
        self::assertNull($this->lookup->id('gibt-es-nicht', 'zuerich'));
    }
}
