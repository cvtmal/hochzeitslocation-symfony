<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Routing;

use App\Shared\Routing\ReservedPaths;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * ReservedPaths against the app's own router: every existing first path segment is taken.
 */
final class ReservedPathsRouterTest extends KernelTestCase
{
    public function test_the_first_segments_of_the_apps_routes_are_reserved(): void
    {
        $reserved = $this->reservedPaths();

        foreach (['admin', 'angebot', 'konto', 'merkliste', 'impressum', 'datenschutz', 'health', 'locations', 'in-meiner-naehe', 'hochzeitslocation', 'hochzeitslocations'] as $segment) {
            self::assertTrue($reserved->isReserved($segment), $segment);
        }
    }

    public function test_no_entry_is_empty_or_a_placeholder(): void
    {
        $all = $this->reservedPaths()->all();

        self::assertNotSame([], $all);
        foreach ($all as $segment) {
            self::assertNotSame('', $segment);
            self::assertStringNotContainsString('{', $segment);
        }
    }

    public function test_every_directory_under_public_is_reserved(): void
    {
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        self::assertIsString($projectDir);
        $reserved = $this->reservedPaths();

        $directories = 0;
        foreach (new \DirectoryIterator($projectDir.'/public') as $entry) {
            if ($entry->isDot() || !$entry->isDir() || str_starts_with($entry->getFilename(), '.')) {
                continue;
            }
            ++$directories;
            self::assertTrue($reserved->isReserved($entry->getFilename()), $entry->getFilename());
        }
        self::assertGreaterThan(0, $directories);
    }

    private function reservedPaths(): ReservedPaths
    {
        $reserved = self::getContainer()->get(ReservedPaths::class);
        self::assertInstanceOf(ReservedPaths::class, $reserved);

        return $reserved;
    }
}
