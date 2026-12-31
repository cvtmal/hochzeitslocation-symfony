<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geo;

use App\Geo\ReadModel\RegionList;
use App\Geo\ReadModel\RegionOption;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * RegionList against the 38 seeded regions (#60, #93), 13 of them stated and 11 hubs.
 */
final class RegionListTest extends KernelTestCase
{
    public function test_the_stated_regions_are_listed(): void
    {
        // Not wired anywhere yet, so the container has removed the service.
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        $options = new RegionList($connection)->stated();
        $slugs = array_map(static fn (RegionOption $option): string => $option->slug, $options);

        self::assertCount(13, $options);
        self::assertNotContains('luzern', $slugs);
        self::assertNotContains('wallis', $slugs);
        self::assertContains('vierwaldstaettersee', $slugs);
        self::assertContains('emmental', $slugs);
    }

    public function test_the_hubs_are_listed_by_name(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        $slugs = array_map(static fn (RegionOption $option): string => $option->slug, new RegionList($connection)->hubs());

        self::assertSame(
            ['aargau', 'basel', 'bern', 'graubuenden', 'liechtenstein', 'ostschweiz', 'tessin', 'vierwaldstaettersee', 'wallis', 'zentralschweiz', 'zuerich'],
            $slugs,
        );
    }
}
