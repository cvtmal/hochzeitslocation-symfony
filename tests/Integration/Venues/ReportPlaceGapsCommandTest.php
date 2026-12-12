<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Entity\Canton;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\RelocateVenue;
use App\Venues\ValueObject\Tier;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;

/**
 * `app:venues:report-place-gaps` (#60) against app_test with the real towns, in a rolled-back transaction: the
 * three lists name published venues only and never fail the command; `--fill` saves the town centre through
 * the audited RelocateVenue, the regions follow, and a venue without a town is left alone.
 */
final class ReportPlaceGapsCommandTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_it_lists_a_venue_whose_pin_lies_in_another_canton(): void
    {
        $venue = DetailVenues::inCantonWithPin('46.948', '7.447', cantonCode: 'zh');

        $tester = $this->runCommand([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $line = $this->line($tester, \sprintf('  #%d Scheune Mit Pin: ', $venue->number()));
        self::assertStringContainsString('canton zh, nearest town', $line);
        self::assertStringContainsString('(be)', $line);
        self::assertMatchesRegularExpression('/, \d+\.\d km\z/', $line);
    }

    public function test_it_lists_venues_without_a_town_and_without_coordinates(): void
    {
        $placeless = DetailVenues::withoutPlace();
        $inKriens = $this->inKriensWithoutCoordinates();

        $tester = $this->runCommand([]);
        $output = $tester->getDisplay();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $output);
        self::assertMatchesRegularExpression(
            '/\APublished venues without a town: \d+\n(  #\d+ .+\n)+Published venues without coordinates: \d+\n(  #\d+ .+ \(.+\)\n)+Published venues with coordinates outside their canton: \d+\n/',
            $output,
        );
        self::assertStringContainsString(\sprintf("\n  #%d Wiesenhof Ohne Ort\n", $placeless->number()), $output);
        self::assertStringContainsString(\sprintf("\n  #%d Wiesenhof Ohne Ort (no town)\n", $placeless->number()), $output);
        self::assertStringContainsString(\sprintf("\n  #%d Seehaus Kriens (6010 Kriens)\n", $inKriens), $output);
        self::assertStringNotContainsString(\sprintf("\n  #%d Seehaus Kriens\n", $inKriens), $output);
        self::assertStringNotContainsString('Filled from the town centre', $output);
    }

    public function test_an_unpublished_venue_is_not_listed(): void
    {
        $placeless = VenueFactory::new()->withoutLocation()->create(['name' => 'Offline Ohne Ort', 'status' => VenueStatus::Unpublished]);
        VenueTranslationFactory::createOne(['venue' => $placeless, 'slug' => 'offline-ohne-ort']);
        $pinned = VenueFactory::new()->withoutLocation($this->canton('zh'))->create(['name' => 'Offline Mit Pin', 'status' => VenueStatus::Unpublished, 'lat' => '46.948', 'lng' => '7.447']);
        VenueTranslationFactory::createOne(['venue' => $pinned, 'slug' => 'offline-mit-pin']);

        $tester = $this->runCommand([]);
        $output = $tester->getDisplay();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $output);
        self::assertStringNotContainsString('Offline Ohne Ort', $output);
        self::assertStringNotContainsString('Offline Mit Pin', $output);
    }

    public function test_fill_sets_the_town_centre_and_assigns_the_regions(): void
    {
        $number = $this->inKriensWithoutCoordinates();

        $tester = $this->runCommand(['--fill' => true]);
        $output = $tester->getDisplay();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $output);
        self::assertStringContainsString(\sprintf("\n  #%d Seehaus Kriens (6010 Kriens)\n", $number), $output);
        self::assertStringEndsWith("\nFilled from the town centre: 1. Not fillable (no town): 0. Failed: 0.\n", $output);
        $row = $this->connection->fetchAssociative(
            'SELECT v.lat AS lat, v.lng AS lng, t.lat AS town_lat, t.lng AS town_lng, v.coordinates_from_town, v.cms_edited_at
             FROM venues v JOIN towns t ON t.id = v.town_id WHERE v.number = ?',
            [$number],
        );
        self::assertIsArray($row);
        self::assertNotNull($row['lat']);
        self::assertSame([(float) $row['town_lat'], (float) $row['town_lng']], [(float) $row['lat'], (float) $row['lng']]);
        self::assertTrue((bool) $row['coordinates_from_town']);
        self::assertNotNull($row['cms_edited_at'], 'a fill is a CMS save');
        self::assertSame(['luzern', 'vierwaldstaettersee'], $this->regionSlugs($number));
        self::assertSame(
            [['actor_type' => 'console', 'command' => RelocateVenue::class, 'changes' => ['changed' => ['lat', 'lng'], 'town_centre' => true]]],
            $this->auditRows($number),
        );
    }

    public function test_fill_leaves_a_venue_without_a_town_alone(): void
    {
        $number = DetailVenues::inCantonOnly()->number();

        $tester = $this->runCommand(['--fill' => true]);
        $output = $tester->getDisplay();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $output);
        self::assertStringContainsString(\sprintf("\n  #%d Scheune Nur Kanton (no town)\n", $number), $output);
        self::assertStringEndsWith("\nFilled from the town centre: 0. Not fillable (no town): 1. Failed: 0.\n", $output);
        self::assertNull($this->connection->fetchOne('SELECT lat FROM venues WHERE number = ?', [$number]));
        self::assertSame([], $this->auditRows($number));
    }

    public function test_without_fill_nothing_is_written(): void
    {
        $number = $this->inKriensWithoutCoordinates();
        $before = $this->connection->fetchAssociative('SELECT lat, lng, coordinates_from_town, cms_edited_at, updated_at FROM venues WHERE number = ?', [$number]);

        $tester = $this->runCommand([]);
        $output = $tester->getDisplay();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $output);
        self::assertStringContainsString(\sprintf("\n  #%d Seehaus Kriens (6010 Kriens)\n", $number), $output);
        self::assertStringNotContainsString('Filled from the town centre', $output);
        self::assertSame($before, $this->connection->fetchAssociative('SELECT lat, lng, coordinates_from_town, cms_edited_at, updated_at FROM venues WHERE number = ?', [$number]));
        self::assertSame([], $this->regionSlugs($number));
        self::assertSame([], $this->auditRows($number));
    }

    /**
     * A published venue in Kriens whose coordinates are gone, as a venue that got its town without a pin.
     */
    private function inKriensWithoutCoordinates(): int
    {
        $venue = VenueFactory::createOne([
            'name' => 'Seehaus Kriens',
            'tier' => Tier::Basic,
            'status' => VenueStatus::Published,
            'town' => DetailVenues::town('Kriens'),
            'capacityMin' => null,
            'capacityMax' => 80,
            'street' => null,
        ]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => 'seehaus-kriens', 'summary' => 'Ein Haus am See.']);
        $number = $venue->number();
        // Both at once, chk_venues_coordinates.
        $this->connection->executeStatement('UPDATE venues SET lat = NULL, lng = NULL WHERE number = ?', [$number]);
        $this->em->clear();

        return $number;
    }

    private function canton(string $code): Canton
    {
        $canton = $this->em->find(Canton::class, $code);
        self::assertInstanceOf(Canton::class, $canton);

        return $canton;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function runCommand(array $input): CommandTester
    {
        \assert(null !== self::$kernel);
        $tester = new CommandTester((new Application(self::$kernel))->find('app:venues:report-place-gaps'));
        $tester->execute($input);

        return $tester;
    }

    /**
     * The one output line that starts with this text.
     */
    private function line(CommandTester $tester, string $start): string
    {
        $lines = array_values(array_filter(
            explode("\n", $tester->getDisplay()),
            static fn (string $line): bool => str_starts_with($line, $start),
        ));
        self::assertCount(1, $lines, $tester->getDisplay());

        return $lines[0];
    }

    /**
     * @return list<string> the slugs of the venue's regions, in slug order
     */
    private function regionSlugs(int $number): array
    {
        /** @var list<string> $slugs */
        $slugs = $this->connection->fetchFirstColumn(
            'SELECT r.slug FROM venue_regions x JOIN regions r ON r.id = x.region_id JOIN venues v ON v.id = x.venue_id
             WHERE v.number = ? ORDER BY r.slug',
            [$number],
        );

        return $slugs;
    }

    /**
     * @return list<array{actor_type: string, command: string, changes: mixed}>
     */
    private function auditRows(int $number): array
    {
        return array_map(
            static fn (array $row): array => [
                'actor_type' => (string) $row['actor_type'],
                'command' => (string) $row['command'],
                'changes' => json_decode((string) $row['changes'], true, flags: \JSON_THROW_ON_ERROR),
            ],
            $this->connection->fetchAllAssociative(
                "SELECT actor_type, command, changes FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ? ORDER BY created_at, id",
                [(string) $number],
            ),
        );
    }
}
