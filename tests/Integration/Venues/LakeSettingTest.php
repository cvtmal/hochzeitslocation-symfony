<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\AssignVenueRegions;
use App\Venues\Command\ChangeVenueRegions;
use App\Venues\Command\RecomputeVenueRegions;
use App\Venues\Command\RelocateVenue;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\RecomputeRegionsResult;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The lake rule (#68, R-2, D1–D3): a venue in a region with `is_lake`, by rule or stated, gets
 * `setting.lake` on every region assignment; the rule only ever adds it. Against app_test in a
 * rolled-back transaction, with the seeded regions (Kriens lies in `vierwaldstaettersee`).
 */
final class LakeSettingTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_a_venue_in_kriens_gets_lake_by_rule(): void
    {
        $number = $this->venueInKriens()->number();

        $this->dispatch(new AssignVenueRegions($number));

        self::assertSame(['vierwaldstaettersee' => true], array_filter($this->regionLakes($number)));
        self::assertSame(['lake*'], $this->settings($number));
    }

    public function test_a_venue_in_no_lake_region_gets_no_lake(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'zh')->number();

        $this->dispatch(new AssignVenueRegions($number));

        self::assertSame(['zuerich' => false], $this->regionLakes($number));
        self::assertSame([], $this->settings($number));
    }

    public function test_a_stated_lake_region_gives_lake_and_purges_the_listings(): void
    {
        $number = DetailVenues::withoutPlace()->number();
        $bodensee = $this->connection->fetchOne("SELECT id FROM regions WHERE slug = 'bodensee'");
        self::assertIsString($bodensee);

        $this->dispatch(new ChangeVenueRegions($number, $this->token($number), ['stated'], [$bodensee], null, false));

        self::assertSame(['bodensee' => true], $this->regionLakes($number));
        self::assertSame(['lake*'], $this->settings($number));
        self::assertSame(1, $this->purger()->listings);
    }

    public function test_a_card_save_that_changes_no_region_still_adds_lake(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'sz')->number();
        $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source, is_primary, primary_locked)
             SELECT v.id, r.id, 'rule', r.slug = 'schwyz', FALSE FROM venues v, regions r
             WHERE v.number = ? AND r.slug IN ('schwyz', 'vierwaldstaettersee', 'zentralschweiz')",
            [$number],
        );

        $this->dispatch(new ChangeVenueRegions($number, $this->token($number), ['stated'], [], null, false));

        self::assertSame(['lake*'], $this->settings($number));
        self::assertSame(1, $this->purger()->listings);
    }

    public function test_a_manual_lake_outside_a_lake_region_is_kept(): void
    {
        $venue = DetailVenues::inCantonOnly(cantonCode: 'zh');
        VenueTermFactory::new()->term(TermGroup::Setting, 'lake')->create(['venue' => $venue, 'isMain' => true]);
        VenueTermFactory::new()->term(TermGroup::Setting, 'city')->create(['venue' => $venue, 'isMain' => false]);

        $result = $this->recompute();

        self::assertSame(0, $result->lakeAdded);
        self::assertSame(['city', 'lake*'], $this->settings($venue->number()));
    }

    public function test_a_second_recompute_adds_nothing(): void
    {
        $venue = $this->venueInKriens();
        VenueTermFactory::new()->term(TermGroup::Setting, 'city')->create(['venue' => $venue, 'isMain' => true]);
        $number = $venue->number();

        self::assertSame(1, $this->recompute()->lakeAdded);
        $second = $this->recompute();

        self::assertSame(0, $second->lakeAdded);
        self::assertSame(0, $second->changed);
        self::assertSame(['city*', 'lake'], $this->settings($number));
    }

    public function test_a_dry_run_counts_the_lake_and_writes_no_term(): void
    {
        $number = $this->venueInKriens()->number();

        $result = $this->recompute(dryRun: true);

        self::assertSame(1, $result->lakeAdded);
        self::assertSame([], $this->settings($number));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM venue_regions'));
    }

    public function test_relocating_a_venue_into_kriens_gives_lake(): void
    {
        $venue = VenueFactory::new()->withoutLocation()->create(['status' => VenueStatus::Unpublished]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => 'ohne-adresse-'.$venue->number()]);
        $this->em->flush();
        $town = $this->connection->fetchAssociative("SELECT lat, lng FROM towns WHERE zip = '6010' AND name = 'Kriens'");
        self::assertIsArray($town);

        $this->dispatch(new RelocateVenue(
            $venue->number(),
            $this->token($venue),
            ['town'],
            '6010 Kriens',
            null,
            null,
            (float) $town['lat'],
            (float) $town['lng'],
            null,
            null,
            null,
            null,
            null,
            null,
            [],
        ));

        self::assertSame(['lake*'], $this->settings($venue->number()));
    }

    private function venueInKriens(): Venue
    {
        $venue = VenueFactory::createOne([
            'status' => VenueStatus::Published,
            'town' => DetailVenues::town('Kriens'),
        ]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => 'festsaal-am-see-'.$venue->number()]);

        return $venue;
    }

    private function recompute(bool $dryRun = false): RecomputeRegionsResult
    {
        $result = $this->dispatch(new RecomputeVenueRegions($dryRun));
        self::assertInstanceOf(RecomputeRegionsResult::class, $result);

        return $result;
    }

    /**
     * @return array<string, bool> the venue's regions by slug → is_lake, in slug order
     */
    private function regionLakes(int $number): array
    {
        /** @var array<string, bool> $rows */
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT r.slug, r.is_lake FROM venue_regions x JOIN regions r ON r.id = x.region_id JOIN venues v ON v.id = x.venue_id
             WHERE v.number = ? ORDER BY r.slug',
            [$number],
        );

        return $rows;
    }

    /**
     * @return list<string> the venue's setting codes, `*` for the main one, sorted
     */
    private function settings(int $number): array
    {
        /** @var list<string> $codes */
        $codes = $this->connection->fetchFirstColumn(
            "SELECT x.term_code || CASE WHEN x.is_main THEN '*' ELSE '' END
             FROM venue_terms x JOIN venues v ON v.id = x.venue_id
             WHERE v.number = ? AND x.term_group = 'setting' ORDER BY 1",
            [$number],
        );

        return $codes;
    }
}
