<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues;

use App\Venues\ValueObject\PriceLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceLevelTest extends TestCase
{
    /**
     * @return iterable<string, array{int, PriceLevel}>
     */
    public static function menuPrices(): iterable
    {
        yield 'CHF 0' => [0, PriceLevel::Moderate];
        yield 'CHF 119.99' => [11_999, PriceLevel::Moderate];
        yield 'CHF 120.00 is medium' => [12_000, PriceLevel::Medium];
        yield 'CHF 200.00 is medium' => [20_000, PriceLevel::Medium];
        yield 'CHF 200.01' => [20_001, PriceLevel::Exclusive];
    }

    #[DataProvider('menuPrices')]
    public function test_a_menu_price_per_guest_gives_its_band(int $rappen, PriceLevel $level): void
    {
        self::assertSame($level, PriceLevel::forMenuPrice($rappen));
    }
}
