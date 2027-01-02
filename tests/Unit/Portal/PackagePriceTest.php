<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Portal\ValueObject\PackagePrice;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PackagePriceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool, int, int}>
     */
    public static function days(): iterable
    {
        yield 'the last minute of the last day in Zurich' => ['2027-06-30 23:59:59 Europe/Zurich', true, 12500, 32500];
        yield 'the first minute after it' => ['2027-07-01 00:00:00 Europe/Zurich', false, 25000, 65000];
        yield 'UTC is still on the last day, Zurich is not' => ['2027-06-30 22:30:00 UTC', false, 25000, 65000];
    }

    #[DataProvider('days')]
    public function test_the_founding_offer_halves_the_first_year_up_to_its_last_day(string $at, bool $open, int $standard, int $premium): void
    {
        $day = new \DateTimeImmutable($at);

        self::assertSame($open, PackagePrice::foundingIsOpen($day));
        self::assertSame($standard, PackagePrice::firstYear(Package::Standard, $day));
        self::assertSame($premium, PackagePrice::firstYear(Package::Premium, $day));
        self::assertSame(0, PackagePrice::firstYear(Package::Free, $day));
    }

    public function test_it_knows_a_founding_price_of_its_own_package_only(): void
    {
        self::assertTrue(PackagePrice::isFounding(Package::Premium, 32500));
        self::assertFalse(PackagePrice::isFounding(Package::Premium, 65000));
        self::assertFalse(PackagePrice::isFounding(Package::Premium, 50000));
        self::assertFalse(PackagePrice::isFounding(Package::Standard, 32500));
        self::assertFalse(PackagePrice::isFounding(Package::Free, 0));
    }
}
