<?php

declare(strict_types=1);

namespace App\Tests\Unit\Search;

use App\Search\HomeSearchTarget;
use App\Search\ReadModel\WhereSuggestion;
use App\Search\ValueObject\GuestBand;
use App\Venues\ValueObject\VenueKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HomeSearchTargetTest extends TestCase
{
    private const string TOWN_ID = '0193d4a0-0000-7000-8000-000000000001';

    /**
     * @param array{route: string, parameters: array<string, mixed>, slug: ?string} $expected
     */
    #[DataProvider('cases')]
    public function test_the_target_follows_the_rules_in_order(?WhereSuggestion $where, string $text, ?VenueKind $kind, ?GuestBand $guests, bool $hallCombo, array $expected): void
    {
        self::assertSame($expected, HomeSearchTarget::for($where, $text, $kind, $guests, $hallCombo));
    }

    /**
     * @param array{route: string, parameters: array<string, mixed>, slug: ?string} $expected
     */
    #[DataProvider('topicCases')]
    public function test_a_topic_is_a_filter_beside_every_where(?WhereSuggestion $where, string $text, ?VenueKind $kind, array $expected): void
    {
        self::assertSame($expected, HomeSearchTarget::for($where, $text, $kind, null, true, ['setting' => ['lake']]));
    }

    /**
     * @return iterable<string, array{?WhereSuggestion, string, ?VenueKind, array{route: string, parameters: array<string, mixed>, slug: ?string}}>
     */
    public static function topicCases(): iterable
    {
        $zuerich = WhereSuggestion::region('zuerich', 'zuerich', 'Zürich', false);

        yield 'region: not its landing page' => [$zuerich, '', null, self::listing(['region' => 'zuerich', 'setting' => ['lake']])];
        yield 'region and hall: not the combo page' => [$zuerich, '', VenueKind::Hall, self::listing(['region' => 'zuerich', 'kind' => ['hall'], 'setting' => ['lake']])];
        yield 'town' => [WhereSuggestion::town(self::TOWN_ID, 'Kriens', '6010'), '', null, self::listing(['place' => self::TOWN_ID, 'setting' => ['lake']])];
        yield 'text' => [null, 'Seeblick', null, self::listing(['q' => 'Seeblick', 'setting' => ['lake']])];
        yield 'alone' => [null, '', null, self::listing(['setting' => ['lake']])];
    }

    /**
     * @return iterable<string, array{?WhereSuggestion, string, ?VenueKind, ?GuestBand, bool, array{route: string, parameters: array<string, mixed>, slug: ?string}}>
     */
    public static function cases(): iterable
    {
        $zuerich = WhereSuggestion::region('zuerich', 'zuerich', 'Zürich', false);
        $lake = WhereSuggestion::region('vierwaldstaettersee', 'vierwaldstaettersee', 'Vierwaldstättersee', true);
        $kriens = WhereSuggestion::town(self::TOWN_ID, 'Kriens', '6010');

        yield '1 region alone' => [$zuerich, 'Zürich', null, null, false, self::landing('zuerich')];
        yield '1 lake alone' => [$lake, '', null, null, true, self::landing('vierwaldstaettersee')];
        yield '2 region, hall, combo' => [$zuerich, '', VenueKind::Hall, null, true, self::landing('zuerich/hochzeitssaal')];
        yield '3 region, hall, guests' => [$zuerich, '', VenueKind::Hall, GuestBand::UpTo100, true, self::listing(['region' => 'zuerich', 'kind' => ['hall'], 'guests' => '100'])];
        yield '3 region, hall, no combo' => [$zuerich, '', VenueKind::Hall, null, false, self::listing(['region' => 'zuerich', 'kind' => ['hall']])];
        yield '3 region, castle' => [$zuerich, '', VenueKind::Castle, null, true, self::listing(['region' => 'zuerich', 'kind' => ['castle']])];
        yield '3 region, guests' => [$zuerich, '', null, GuestBand::Over150, false, self::listing(['region' => 'zuerich', 'guests' => '151'])];
        yield '4 town' => [$kriens, '6010', null, null, false, self::listing(['place' => self::TOWN_ID])];
        yield '4 town, guests' => [$kriens, '', null, GuestBand::UpTo50, false, self::listing(['place' => self::TOWN_ID, 'guests' => '50'])];
        yield '4 town, hall' => [$kriens, '', VenueKind::Hall, null, true, self::listing(['place' => self::TOWN_ID, 'kind' => ['hall']])];
        yield '5 text' => [null, '  Qxzqxz ', null, null, false, self::listing(['q' => 'Qxzqxz'])];
        yield '5 text, kind' => [null, 'Seeblick', VenueKind::Winery, null, false, self::listing(['q' => 'Seeblick', 'kind' => ['winery']])];
        yield '6 nothing' => [null, '', null, null, false, self::listing([])];
        yield '6 spaces only' => [null, '   ', null, null, false, self::listing([])];
        yield '6 kind and guests' => [null, '', VenueKind::Castle, GuestBand::UpTo150, false, self::listing(['kind' => ['castle'], 'guests' => '150'])];
    }

    /**
     * @return array{route: string, parameters: array<string, mixed>, slug: ?string}
     */
    private static function landing(string $slug): array
    {
        return ['route' => HomeSearchTarget::LANDING, 'parameters' => [], 'slug' => $slug];
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array{route: string, parameters: array<string, mixed>, slug: ?string}
     */
    private static function listing(array $parameters): array
    {
        return ['route' => 'listing', 'parameters' => $parameters, 'slug' => null];
    }
}
