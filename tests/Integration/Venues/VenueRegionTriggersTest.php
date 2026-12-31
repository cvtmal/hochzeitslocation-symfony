<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\CreateVenue;
use App\Venues\Command\RelocateVenue;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The CMS writes that give a venue its place also give it its regions (#60, D4): the address
 * card and "Neue Location" dispatch AssignVenueRegions inside their own transaction. The towns
 * are the real dataset, the regions the seeded ones.
 */
final class VenueRegionTriggersTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    private const string AGED = '2026-01-01 00:00:00+00';

    public function test_relocating_assigns_the_regions_of_the_new_place(): void
    {
        $venue = $this->venueWithoutAddress();

        $this->relocate($venue, town: '6010 Kriens', useTownCentre: true);

        self::assertSame(
            [
                'luzern' => ['source' => 'rule', 'primary' => true, 'locked' => false],
                'vierwaldstaettersee' => ['source' => 'rule', 'primary' => false, 'locked' => false],
                'zentralschweiz' => ['source' => 'rule', 'primary' => false, 'locked' => false],
            ],
            $this->regionRows($venue->number()),
        );
        $this->assertOnePrimary($venue->number());

        $this->relocate($venue, town: '8706 Meilen', lat: 47.27, lng: 8.64);

        $slugs = $this->regionSlugs($venue->number());
        self::assertContains('zuerich', $slugs);
        self::assertNotContains('luzern', $slugs);
        self::assertNotContains('vierwaldstaettersee', $slugs);
        $this->assertOnePrimary($venue->number());
    }

    public function test_an_unchanged_relocation_leaves_the_rows_alone(): void
    {
        $venue = $this->venueWithoutAddress();
        $this->relocate($venue, town: '6010 Kriens', street: 'Dorfstrasse 1', useTownCentre: true);
        // created_at is TIMESTAMP(0): without the ageing a rewrite in the same second would write the same value.
        $this->connection->executeStatement('UPDATE venue_regions SET created_at = ?', [self::AGED]);
        $this->em->clear();

        // The idle press: the handler returns before it reaches the trigger.
        $this->relocate($venue, changed: [], town: '6010 Kriens', street: 'Dorfstrasse 1', useTownCentre: true);
        self::assertSame(0, $this->rewrittenRows($venue->number()));
        $this->em->clear();

        // Another street at the same place: the trigger runs and finds the regions as they are.
        $this->relocate($venue, changed: ['street'], town: '6010 Kriens', street: 'Dorfstrasse 2', useTownCentre: true);

        self::assertSame('Dorfstrasse 2', $this->reload($venue)->street());
        self::assertSame(['luzern', 'vierwaldstaettersee', 'zentralschweiz'], $this->regionSlugs($venue->number()));
        self::assertSame(0, $this->rewrittenRows($venue->number()));
    }

    public function test_a_created_venue_has_no_region(): void
    {
        $number = $this->dispatch(new CreateVenue('Neue Scheune', 80));
        self::assertIsInt($number);

        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM venues WHERE number = ?', [$number]));
        self::assertSame([], $this->regionSlugs($number));
    }

    private function venueWithoutAddress(): Venue
    {
        $venue = VenueFactory::new()->withoutLocation()->create(['status' => VenueStatus::Unpublished]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => 'ohne-adresse-'.$venue->number()]);

        return $venue;
    }

    /**
     * @param list<string> $changed
     */
    private function relocate(
        Venue $venue,
        array $changed = ['town'],
        ?string $town = null,
        ?string $street = null,
        ?float $lat = null,
        ?float $lng = null,
        bool $useTownCentre = false,
    ): void {
        $this->dispatch(new RelocateVenue(
            $venue->number(),
            $this->token($venue),
            $changed,
            $town,
            null,
            $street,
            $lat,
            $lng,
            null,
            null,
            null,
            null,
            null,
            null,
            [],
            $useTownCentre,
            false,
        ));
    }

    /**
     * @return array<string, array{source: string, primary: bool, locked: bool}> the venue's rows by region slug, in slug order
     */
    private function regionRows(int $number): array
    {
        $rows = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT r.slug, x.source, x.is_primary, x.primary_locked
             FROM venue_regions x JOIN regions r ON r.id = x.region_id JOIN venues v ON v.id = x.venue_id
             WHERE v.number = ? ORDER BY r.slug',
            [$number],
        ) as $row) {
            $rows[(string) $row['slug']] = ['source' => (string) $row['source'], 'primary' => (bool) $row['is_primary'], 'locked' => (bool) $row['primary_locked']];
        }

        return $rows;
    }

    /**
     * @return list<string> the slugs of the venue's regions, in slug order
     */
    private function regionSlugs(int $number): array
    {
        return array_keys($this->regionRows($number));
    }

    /**
     * The venue's rows written since the ageing.
     */
    private function rewrittenRows(int $number): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT count(*) FROM venue_regions x JOIN venues v ON v.id = x.venue_id WHERE v.number = ? AND x.created_at <> ?',
            [$number, self::AGED],
        );
    }

    private function assertOnePrimary(int $number): void
    {
        self::assertSame(1, (int) $this->connection->fetchOne(
            'SELECT count(*) FROM venue_regions x JOIN venues v ON v.id = x.venue_id WHERE v.number = ? AND x.is_primary',
            [$number],
        ));
    }
}
