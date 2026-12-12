<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues;

use App\Geo\ValueObject\RegionRulePart;
use App\Geo\ValueObject\RegionType;
use App\Venues\ValueObject\RegionCandidate;
use PHPUnit\Framework\TestCase;

/**
 * The order RegionCandidate::propose() picks a venue's primary region by (#60, S20): one case
 * per level, each with the candidates in both orders.
 */
final class RegionCandidateTest extends TestCase
{
    public function test_an_area_beats_a_hub(): void
    {
        self::assertWinner('schwyz', [
            self::candidate('vierwaldstaettersee', RegionType::Hub, RegionRulePart::CantonList),
            self::candidate('schwyz', RegionType::Area, RegionRulePart::CantonList),
        ]);
    }

    public function test_the_type_is_compared_before_the_part(): void
    {
        self::assertWinner('emmental', [
            self::candidate('vierwaldstaettersee', RegionType::Hub, RegionRulePart::TownList, 2.0),
            self::candidate('emmental', RegionType::Area, null),
        ]);
    }

    public function test_a_town_list_beats_a_circle_beats_a_canton_list_beats_a_stated_only_region(): void
    {
        $townList = self::candidate('by-town-list', RegionType::Area, RegionRulePart::TownList);
        $circle = self::candidate('by-circle', RegionType::Area, RegionRulePart::Circle, 1.0);
        $cantonList = self::candidate('by-canton-list', RegionType::Area, RegionRulePart::CantonList);
        $statedOnly = self::candidate('stated-only', RegionType::Area, null);

        self::assertWinner('by-town-list', [$statedOnly, $cantonList, $circle, $townList]);
        self::assertWinner('by-circle', [$statedOnly, $cantonList, $circle]);
        self::assertWinner('by-canton-list', [$statedOnly, $cantonList]);
        self::assertWinner('stated-only', [$statedOnly]);
    }

    public function test_of_two_areas_matched_by_a_circle_the_nearer_centre_wins(): void
    {
        self::assertWinner('thun', [
            self::candidate('interlaken', RegionType::Area, RegionRulePart::Circle, 19.5),
            self::candidate('thun', RegionType::Area, RegionRulePart::Circle, 0.0),
        ]);
    }

    public function test_of_two_areas_matched_by_their_town_lists_the_nearer_circle_wins_and_no_circle_comes_last(): void
    {
        // Spiez is in the town lists of both Thun and Interlaken.
        $thun = self::candidate('thun', RegionType::Area, RegionRulePart::TownList, 10.0);
        $interlaken = self::candidate('interlaken', RegionType::Area, RegionRulePart::TownList, 16.0);
        $withoutCircle = self::candidate('berner-oberland', RegionType::Area, RegionRulePart::TownList);

        self::assertWinner('thun', [$withoutCircle, $interlaken, $thun]);
        self::assertWinner('interlaken', [$withoutCircle, $interlaken]);
    }

    public function test_candidates_equal_up_to_the_name_are_decided_by_the_name(): void
    {
        self::assertWinner('zz-slug', [
            new RegionCandidate('id-bern', RegionType::Area, RegionRulePart::CantonList, null, 'Bern', 'aa-slug'),
            new RegionCandidate('id-aarau', RegionType::Area, RegionRulePart::CantonList, null, 'Aarau', 'zz-slug'),
        ]);
    }

    public function test_candidates_with_the_same_name_are_decided_by_the_slug(): void
    {
        self::assertWinner('seeland-1', [
            new RegionCandidate('id-seeland-2', RegionType::Area, RegionRulePart::CantonList, null, 'Seeland', 'seeland-2'),
            new RegionCandidate('id-seeland-1', RegionType::Area, RegionRulePart::CantonList, null, 'Seeland', 'seeland-1'),
        ]);
    }

    public function test_an_empty_list_proposes_nothing(): void
    {
        self::assertNull(RegionCandidate::propose([]));
    }

    /**
     * The winner by slug, whatever the order of the candidates.
     *
     * @param list<RegionCandidate> $candidates
     */
    private static function assertWinner(string $slug, array $candidates): void
    {
        $winner = null;
        foreach ($candidates as $candidate) {
            if ($candidate->slug === $slug) {
                $winner = $candidate->regionId;
            }
        }
        self::assertNotNull($winner);

        self::assertSame($winner, RegionCandidate::propose($candidates));
        self::assertSame($winner, RegionCandidate::propose(array_reverse($candidates)));
    }

    private static function candidate(string $slug, RegionType $type, ?RegionRulePart $part, ?float $distanceKm = null): RegionCandidate
    {
        return new RegionCandidate('id-'.$slug, $type, $part, $distanceKm, ucfirst($slug), $slug);
    }
}
