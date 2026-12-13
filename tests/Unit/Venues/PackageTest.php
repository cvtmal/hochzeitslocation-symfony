<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues;

use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Package enum (#65, S19): its order, its ranks and every rule of R-8's table in
 * `docs/scope.md`, one row per package. A limit of null means "all".
 */
final class PackageTest extends TestCase
{
    /**
     * @return iterable<string, array{Package, array<string, int|bool|null>}>
     */
    public static function rules(): iterable
    {
        yield 'free' => [Package::Free, [
            'rank' => 3,
            'isPaid' => false,
            'hasBadge' => false,
            'photoLimit' => 1,
            'documentLimit' => 0,
            'weddingPackageLimit' => 0,
            'partnerLimit' => 0,
            'showsContact' => false,
            'followsWebsiteLink' => false,
            'showsRooms' => false,
            'showsPrices' => false,
            'showsFaq' => false,
            'showsGoogleRating' => false,
            'showsStandardFields' => false,
            'showsVideo' => false,
            'highlightsWeddingPackages' => false,
            'showsSimilar' => true,
        ]];
        yield 'standard' => [Package::Standard, [
            'rank' => 2,
            'isPaid' => true,
            'hasBadge' => false,
            'photoLimit' => 25,
            'documentLimit' => 3,
            'weddingPackageLimit' => 1,
            'partnerLimit' => 3,
            'showsContact' => true,
            'followsWebsiteLink' => true,
            'showsRooms' => true,
            'showsPrices' => true,
            'showsFaq' => true,
            'showsGoogleRating' => true,
            'showsStandardFields' => true,
            'showsVideo' => false,
            'highlightsWeddingPackages' => false,
            'showsSimilar' => false,
        ]];
        yield 'premium' => [Package::Premium, [
            'rank' => 1,
            'isPaid' => true,
            'hasBadge' => true,
            'photoLimit' => null,
            'documentLimit' => null,
            'weddingPackageLimit' => null,
            'partnerLimit' => null,
            'showsContact' => true,
            'followsWebsiteLink' => true,
            'showsRooms' => true,
            'showsPrices' => true,
            'showsFaq' => true,
            'showsGoogleRating' => true,
            'showsStandardFields' => true,
            'showsVideo' => true,
            'highlightsWeddingPackages' => true,
            'showsSimilar' => false,
        ]];
    }

    /**
     * @param array<string, int|bool|null> $expected
     */
    #[DataProvider('rules')]
    public function test_every_rule_follows_the_scope_table(Package $package, array $expected): void
    {
        self::assertSame($expected, [
            'rank' => $package->rank(),
            'isPaid' => $package->isPaid(),
            'hasBadge' => $package->hasBadge(),
            'photoLimit' => $package->photoLimit(),
            'documentLimit' => $package->documentLimit(),
            'weddingPackageLimit' => $package->weddingPackageLimit(),
            'partnerLimit' => $package->partnerLimit(),
            'showsContact' => $package->showsContact(),
            'followsWebsiteLink' => $package->followsWebsiteLink(),
            'showsRooms' => $package->showsRooms(),
            'showsPrices' => $package->showsPrices(),
            'showsFaq' => $package->showsFaq(),
            'showsGoogleRating' => $package->showsGoogleRating(),
            'showsStandardFields' => $package->showsStandardFields(),
            'showsVideo' => $package->showsVideo(),
            'highlightsWeddingPackages' => $package->highlightsWeddingPackages(),
            'showsSimilar' => $package->showsSimilar(),
        ]);
    }

    public function test_the_table_has_one_row_per_case_in_the_order_of_the_check(): void
    {
        self::assertSame(['free', 'standard', 'premium'], array_map(static fn (Package $package): string => $package->value, Package::cases()));
        self::assertSame(
            Package::cases(),
            array_values(array_map(static fn (array $row): Package => $row[0], iterator_to_array(self::rules()))),
        );
    }

    public function test_a_package_translates_through_the_venues_domain(): void
    {
        $translator = new RecordingTranslator();

        self::assertSame('label', Package::Standard->trans($translator, 'de'));
        self::assertSame([['package.standard', [], 'venues', 'de']], $translator->calls);
    }
}
