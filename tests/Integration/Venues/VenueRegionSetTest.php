<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\AssignVenueRegions;
use App\Venues\Command\ChangeVenueRegions;
use App\Venues\Command\RecomputeVenueRegions;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * A venue's rows in `venue_regions` (#60, S20) through command.bus against app_test in a rolled-back
 * transaction: the rules' matches, what the card states by hand, the one primary region with its lock,
 * and that a venue whose regions stay the same is not written. The regions are the seeded ones.
 */
final class VenueRegionSetTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use RollsBackDatabase;

    private const array RULE = ['source' => 'rule', 'primary' => false, 'locked' => false];
    private const array RULE_PRIMARY = ['source' => 'rule', 'primary' => true, 'locked' => false];
    private const array STATED = ['source' => 'stated', 'primary' => false, 'locked' => false];

    public function test_assigning_writes_the_matching_regions_with_one_primary(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'sz')->number();

        $this->dispatch(new AssignVenueRegions($number));

        self::assertSame(['schwyz' => self::RULE_PRIMARY, 'vierwaldstaettersee' => self::RULE, 'zentralschweiz' => self::RULE], $this->rows($number));
        $this->assertOnePrimaryPerVenue();
    }

    /**
     * Both hubs match by their canton list alone, so only the name decides: "Vierwaldstättersee"
     * sorts before "Zentralschweiz". Renaming either region would move these venues.
     */
    #[DataProvider('cantonsWithoutAnArea')]
    public function test_the_lake_stays_the_primary_region_where_no_area_matches(string $canton): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: $canton)->number();

        $this->dispatch(new AssignVenueRegions($number));

        self::assertSame(['vierwaldstaettersee' => self::RULE_PRIMARY, 'zentralschweiz' => self::RULE], $this->rows($number));
        $this->assertOnePrimaryPerVenue();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function cantonsWithoutAnArea(): iterable
    {
        yield 'Uri' => ['ur'];
        yield 'Obwalden' => ['ow'];
        yield 'Nidwalden' => ['nw'];
    }

    public function test_a_stated_region_survives_a_recomputation(): void
    {
        $number = DetailVenues::withoutPlace()->number();
        $this->state($number, ['emmental']);

        $this->dispatch(new AssignVenueRegions($number));
        $this->dispatch(new RecomputeVenueRegions());

        // A region that is only stated is a candidate for the primary region too.
        self::assertSame(['emmental' => ['source' => 'stated', 'primary' => true, 'locked' => false]], $this->rows($number));
        $this->assertOnePrimaryPerVenue();
    }

    public function test_a_stated_region_that_also_matches_keeps_the_source_stated_and_falls_back_to_rule_when_unstated(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'sz')->number();

        $this->state($number, ['vierwaldstaettersee']);
        $this->dispatch(new AssignVenueRegions($number));
        self::assertSame(['schwyz' => self::RULE_PRIMARY, 'vierwaldstaettersee' => self::STATED, 'zentralschweiz' => self::RULE], $this->rows($number));

        $this->state($number, []);
        self::assertSame(['schwyz' => self::RULE_PRIMARY, 'vierwaldstaettersee' => self::RULE, 'zentralschweiz' => self::RULE], $this->rows($number));
        $this->assertOnePrimaryPerVenue();
    }

    public function test_unstating_removes_a_region_the_rule_does_not_match(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'sz')->number();
        $this->state($number, ['emmental']);
        self::assertSame(['emmental', 'schwyz', 'vierwaldstaettersee', 'zentralschweiz'], array_keys($this->rows($number)));

        $this->state($number, []);

        self::assertSame(['schwyz' => self::RULE_PRIMARY, 'vierwaldstaettersee' => self::RULE, 'zentralschweiz' => self::RULE], $this->rows($number));
        $this->assertOnePrimaryPerVenue();
    }

    public function test_a_locked_primary_survives_and_an_unlocked_one_gives_way_to_the_proposal(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'sz')->number();
        $lake = $this->regionId('vierwaldstaettersee');

        $this->dispatch(new ChangeVenueRegions($number, $this->token($number), ['primary', 'primaryLocked'], [], $lake, true));
        $this->dispatch(new AssignVenueRegions($number));

        self::assertSame(
            ['schwyz' => self::RULE, 'vierwaldstaettersee' => ['source' => 'rule', 'primary' => true, 'locked' => true], 'zentralschweiz' => self::RULE],
            $this->rows($number),
        );

        $this->dispatch(new ChangeVenueRegions($number, $this->token($number), ['primaryLocked'], [], $lake, false));
        self::assertSame(['schwyz' => self::RULE, 'vierwaldstaettersee' => self::RULE_PRIMARY, 'zentralschweiz' => self::RULE], $this->rows($number));

        $this->dispatch(new AssignVenueRegions($number));
        self::assertSame(['schwyz' => self::RULE_PRIMARY, 'vierwaldstaettersee' => self::RULE, 'zentralschweiz' => self::RULE], $this->rows($number));
        $this->assertOnePrimaryPerVenue();
    }

    public function test_a_locked_primary_whose_region_no_longer_matches_gives_way_to_the_proposal(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'sz')->number();
        $this->dispatch(new ChangeVenueRegions($number, $this->token($number), ['primary', 'primaryLocked'], [], $this->regionId('schwyz'), true));
        self::assertSame(['source' => 'rule', 'primary' => true, 'locked' => true], $this->rows($number)['schwyz']);

        $this->connection->executeStatement("UPDATE venues SET canton_code = 'zh' WHERE number = ?", [$number]);
        $this->em->clear();
        $this->dispatch(new AssignVenueRegions($number));

        self::assertSame(['zuerich' => self::RULE_PRIMARY], $this->rows($number));
        $this->assertOnePrimaryPerVenue();
    }

    public function test_a_venue_without_a_place_has_no_rows(): void
    {
        $number = DetailVenues::withoutPlace()->number();

        $this->dispatch(new AssignVenueRegions($number));

        self::assertSame([], $this->rows($number));
        $this->assertOnePrimaryPerVenue();
    }

    public function test_a_venue_that_loses_every_region_has_no_rows(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'zh')->number();
        $this->dispatch(new AssignVenueRegions($number));
        self::assertSame(['zuerich' => self::RULE_PRIMARY], $this->rows($number));

        $this->connection->executeStatement('UPDATE venues SET canton_code = NULL WHERE number = ?', [$number]);
        $this->em->clear();
        $this->dispatch(new AssignVenueRegions($number));

        self::assertSame([], $this->rows($number));
        $this->assertOnePrimaryPerVenue();
    }

    public function test_an_unchanged_venue_is_not_rewritten(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'sz')->number();
        $this->dispatch(new AssignVenueRegions($number));
        // created_at is TIMESTAMP(0): without the ageing a rewrite in the same second would write the same value.
        $this->connection->executeStatement("UPDATE venue_regions SET created_at = '2026-01-01 00:00:00+00'");
        $this->em->clear();

        $this->dispatch(new AssignVenueRegions($number));
        $this->dispatch(new RecomputeVenueRegions());

        self::assertSame(3, (int) $this->connection->fetchOne('SELECT count(*) FROM venue_regions'));
        self::assertSame(0, (int) $this->connection->fetchOne("SELECT count(*) FROM venue_regions WHERE created_at <> '2026-01-01 00:00:00+00'"));
        $this->assertOnePrimaryPerVenue();
    }

    public function test_a_region_that_cannot_be_stated_is_refused(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'sz')->number();
        $token = $this->token($number);

        $unmarked = $this->violation(new ChangeVenueRegions($number, $token, ['stated'], [$this->regionId('luzern')], null, false));
        $unknown = $this->violation(new ChangeVenueRegions($number, $token, ['stated'], ['019a0000-0000-7000-8000-0000000000ff'], null, false));
        $noUuid = $this->violation(new ChangeVenueRegions($number, $token, ['stated'], ['luzern'], null, false));

        foreach ([$unmarked, $unknown, $noUuid] as $violation) {
            self::assertSame('venue.error.region_not_statable', $violation->translationKey());
            self::assertSame('stated', $violation->field);
        }
        self::assertSame([], $this->rows($number));
        $this->assertOnePrimaryPerVenue();
    }

    public function test_a_primary_outside_the_venues_regions_is_refused(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'sz')->number();
        $token = $this->token($number);

        $outside = $this->violation(new ChangeVenueRegions($number, $token, ['primary'], [], $this->regionId('zuerich'), false));
        $noUuid = $this->violation(new ChangeVenueRegions($number, $token, ['primary'], [], 'zuerich', false));
        $lockWithoutChoice = $this->violation(new ChangeVenueRegions($number, $token, ['primaryLocked'], [], null, true));

        foreach ([$outside, $noUuid, $lockWithoutChoice] as $violation) {
            self::assertSame('venue.error.primary_region_not_assigned', $violation->translationKey());
            self::assertSame('primary', $violation->field);
        }
        self::assertSame([], $this->rows($number));
        $this->assertOnePrimaryPerVenue();
    }

    public function test_the_card_save_stamps_no_cms_edit_and_writes_one_audit_row(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'sz')->number();

        $this->state($number, ['emmental']);

        self::assertNull($this->reload($number)->cmsEditedAt());
        self::assertSame([$number], $this->purger()->venues);
        // Schwyz lies at the Vierwaldstaettersee: the lake rule adds `setting.lake`, which the listings filter by (#68, D3).
        self::assertSame(1, $this->purger()->listings);
        self::assertEquals(
            [['command' => ChangeVenueRegions::class, 'changes' => ['changed' => ['stated']]]],
            $this->auditRows($number),
        );
        self::assertSame(
            ['emmental' => self::STATED, 'schwyz' => self::RULE_PRIMARY, 'vierwaldstaettersee' => self::RULE, 'zentralschweiz' => self::RULE],
            $this->rows($number),
        );
        $this->assertOnePrimaryPerVenue();
    }

    public function test_a_card_save_that_changes_the_set_purges_the_listings_without_a_lake(): void
    {
        $number = DetailVenues::inCantonOnly(cantonCode: 'zh')->number();

        $this->state($number, ['emmental']);

        // The landing pages select venues by region (#66).
        self::assertSame(1, $this->purger()->listings);
        self::assertSame(['emmental', 'zuerich'], array_keys($this->rows($number)));
    }

    /**
     * The card's save with these regions stated and the proposed primary.
     *
     * @param list<string> $slugs
     */
    private function state(int $number, array $slugs): void
    {
        $this->dispatch(new ChangeVenueRegions($number, $this->token($number), ['stated'], array_map($this->regionId(...), $slugs), null, false));
    }

    private function regionId(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM regions WHERE slug = ?', [$slug]);
        self::assertIsString($id);

        return $id;
    }

    /**
     * @return array<string, array{source: string, primary: bool, locked: bool}> the venue's rows by region slug, in slug order
     */
    private function rows(int $number): array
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
     * Every venue with a region has exactly one primary region.
     */
    private function assertOnePrimaryPerVenue(): void
    {
        self::assertSame(0, (int) $this->connection->fetchOne(
            'SELECT count(*) FROM (SELECT venue_id FROM venue_regions GROUP BY venue_id HAVING count(*) FILTER (WHERE is_primary) <> 1) x',
        ));
    }
}
