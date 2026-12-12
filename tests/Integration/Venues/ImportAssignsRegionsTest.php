<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;

/**
 * The content import gives a venue its regions in the transaction that writes its place
 * (#60, D4), and an import that moves nothing does not write them again.
 */
final class ImportAssignsRegionsTest extends KernelTestCase
{
    use RunsContentImport;

    private const array LIECHTENSTEIN = [
        'address' => ['street' => null, 'zip' => null, 'town' => null, 'canton' => 'li'],
        'geo' => ['lat' => 47.141, 'lng' => 9.521],
    ];
    private const string AGED = '2026-01-01 00:00:00+00';

    public function test_an_imported_liechtenstein_folder_is_in_the_region_liechtenstein(): void
    {
        $this->content->venue('a-venue', self::LIECHTENSTEIN);

        self::assertSame(Command::SUCCESS, $this->import(), $this->display());

        self::assertSame(
            [['slug' => 'liechtenstein', 'source' => 'rule', 'is_primary' => true, 'primary_locked' => false]],
            $this->regionRows('a-venue'),
        );
    }

    public function test_a_second_import_leaves_the_rows_alone(): void
    {
        $this->content->venue('a-venue', self::LIECHTENSTEIN);
        self::assertSame(Command::SUCCESS, $this->import(), $this->display());
        // created_at is TIMESTAMP(0): without the ageing a rewrite in the same second would write the same value.
        $this->connection->executeStatement('UPDATE venue_regions SET created_at = ?', [self::AGED]);

        // Unchanged content is skipped before the trigger.
        $this->import();
        self::assertStringContainsString('Venues: 1 seen, 0 created, 0 updated, 1 unchanged, 0 failed', $this->display());
        self::assertSame(0, $this->rows('venue_regions WHERE created_at <> ?', [self::AGED]));

        // A forced import writes the venue again, reaches the trigger, and the regions are as they were.
        self::assertSame(Command::SUCCESS, $this->import(['--force' => true]), $this->display());
        self::assertStringContainsString('Venues: 1 seen, 0 created, 1 updated, 0 unchanged, 0 failed', $this->display());

        self::assertSame(1, $this->rows('venue_regions WHERE venue_id = ?', [$this->venueId('a-venue')]));
        self::assertSame(0, $this->rows('venue_regions WHERE venue_id = ? AND created_at <> ?', [$this->venueId('a-venue'), self::AGED]));
    }

    /**
     * @return list<array<string, mixed>> the venue's rows with their region's slug, in slug order
     */
    private function regionRows(string $key): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT r.slug, x.source, x.is_primary, x.primary_locked
             FROM venue_regions x JOIN regions r ON r.id = x.region_id
             WHERE x.venue_id = ? ORDER BY r.slug',
            [$this->venueId($key)],
        );
    }
}
