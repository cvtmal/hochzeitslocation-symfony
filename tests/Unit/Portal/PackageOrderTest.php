<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Portal\ValueObject\PackageOrder;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\TestCase;

final class PackageOrderTest extends TestCase
{
    public function test_an_order_under_the_founding_offer_names_both_prices(): void
    {
        $order = PackageOrder::of(Package::Premium, null, new \DateTimeImmutable('2027-01-15'));

        self::assertSame([Package::Premium, 32500, 325, 650], [$order->package, $order->amountRappen, $order->francs(), $order->laterFrancs()]);
    }

    public function test_the_first_submission_sets_the_price(): void
    {
        $early = PackageOrder::of(Package::Standard, new \DateTimeImmutable('2027-06-01'), new \DateTimeImmutable('2027-08-01'));
        $late = PackageOrder::of(Package::Standard, null, new \DateTimeImmutable('2027-08-01'));

        self::assertSame([12500, 250], [$early->amountRappen, $early->laterFrancs()]);
        self::assertSame([25000, null], [$late->amountRappen, $late->laterFrancs()]);
    }

    public function test_only_a_submission_with_a_first_day_placed_an_order(): void
    {
        $placed = PackageOrder::placed(Package::Premium, new \DateTimeImmutable('2027-07-05'));
        $asked = PackageOrder::placed(Package::Premium, null);

        self::assertSame([Package::Premium, 65000], [$placed->package, $placed->amountRappen]);
        self::assertSame([null, null], [$asked->package, $asked->amountRappen]);
    }

    public function test_gratis_is_no_order(): void
    {
        foreach ([null, Package::Free] as $wish) {
            $order = PackageOrder::of($wish, null, new \DateTimeImmutable('2027-01-15'));

            self::assertSame([null, null, 0, null], [$order->package, $order->amountRappen, $order->francs(), $order->laterFrancs()]);
        }
    }
}
