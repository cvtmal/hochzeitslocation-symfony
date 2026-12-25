<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\ReadModel\ListedVenue;
use App\Crm\ReadModel\ListedVenueQuery;
use App\Crm\ReadModel\ZipTown;
use App\Crm\ReadModel\ZipTownQuery;
use App\Tests\Integration\Venues\RunsContentImport;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;

/**
 * The two reads of the listings export against app_test: every venue with what the matcher compares, and
 * the towns of a ZIP.
 */
final class ListedVenueQueryTest extends KernelTestCase
{
    use RunsContentImport;

    public function test_every_venue_comes_with_its_folded_name_its_towns_zips_and_its_contact_keys(): void
    {
        $this->content->venue('gasthof-baeren-1a2b3c4d', ['contact' => ['inquiry_email' => 'Info@Baeren.example.test', 'website' => 'https://www.baeren.example.test/feiern'], 'status' => 'unpublished'], 'Gasthof Bären');
        $this->content->venue('ohne-ort-2b3c4d5e', ['address' => ['street' => null, 'zip' => null, 'town' => null, 'canton' => 'be'], 'geo' => null]);
        self::assertSame(Command::SUCCESS, $this->import(), $this->display());

        $venues = [];
        foreach ($this->query(ListedVenueQuery::class)->all() as $venue) {
            self::assertInstanceOf(ListedVenue::class, $venue);
            $venues[(string) $venue->contentKey] = $venue;
        }

        $baeren = $venues['gasthof-baeren-1a2b3c4d'];
        self::assertSame('gasthof baeren', $baeren->nameKey);
        self::assertContains('8001', $baeren->zips);
        self::assertSame(['info@baeren.example.test', 'https://www.baeren.example.test/feiern'], [$baeren->email, $baeren->website]);
        self::assertSame([47.37, 8.54], [$baeren->lat, $baeren->lng]);
        self::assertSame((int) $this->connection->fetchOne("SELECT number FROM venues WHERE content_key = 'gasthof-baeren-1a2b3c4d'"), $baeren->number);

        $nowhere = $venues['ohne-ort-2b3c4d5e'];
        self::assertSame([[], null, null, null], [$nowhere->zips, $nowhere->email, $nowhere->lat, $nowhere->lng]);
    }

    public function test_the_towns_of_a_zip_carry_the_folded_name_and_the_canton(): void
    {
        $towns = $this->query(ZipTownQuery::class)->byZip(['8001', '8001', '0000']);

        self::assertSame([8001], array_keys($towns));
        self::assertEquals([new ZipTown('Zürich', 'zuerich', 'zh')], $towns[8001] ?? null);
        self::assertSame([], $this->query(ZipTownQuery::class)->byZip([]));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function query(string $class): object
    {
        $query = self::getContainer()->get($class);
        self::assertInstanceOf($class, $query);

        return $query;
    }
}
