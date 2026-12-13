<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inquiries;

use App\Inquiries\ValueObject\VenueSelection;
use PHPUnit\Framework\TestCase;

final class VenueSelectionTest extends TestCase
{
    public function test_it_keeps_first_seen_order_drops_duplicates_and_flags_invalid_values(): void
    {
        $selection = VenueSelection::fromRaw(['3', '3', 'x', '12']);

        self::assertSame([3, 12], $selection->numbers());
        self::assertTrue($selection->hasInvalid());
        self::assertFalse($selection->isEmpty());
        self::assertFalse($selection->isOverLimit());
    }

    public function test_valid_numbers_are_not_flagged(): void
    {
        $selection = VenueSelection::fromRaw(['7', 5]);

        self::assertSame([7, 5], $selection->numbers());
        self::assertFalse($selection->hasInvalid());
    }

    public function test_zero_leading_zeros_negatives_too_long_above_integer_and_non_scalars_are_invalid(): void
    {
        $selection = VenueSelection::fromRaw(['0', '07', '-3', '12345678901', '2147483648', ['4'], null, 1.5]);

        self::assertSame([], $selection->numbers());
        self::assertTrue($selection->hasInvalid());
        self::assertTrue($selection->isEmpty());
    }

    public function test_more_than_the_maximum_is_over_the_limit(): void
    {
        self::assertTrue(VenueSelection::fromRaw(array_map(strval(...), range(1, VenueSelection::MAX + 1)))->isOverLimit());
        self::assertFalse(VenueSelection::fromRaw(array_map(strval(...), range(1, VenueSelection::MAX)))->isOverLimit());
    }

    public function test_an_empty_array_is_empty_and_valid(): void
    {
        $selection = VenueSelection::fromRaw([]);

        self::assertTrue($selection->isEmpty());
        self::assertFalse($selection->hasInvalid());
        self::assertSame([], $selection->numbers());
    }

    public function test_a_non_array_is_an_empty_selection(): void
    {
        $selection = VenueSelection::fromRaw('5');

        self::assertTrue($selection->isEmpty());
        self::assertTrue($selection->hasInvalid());

        self::assertFalse(VenueSelection::fromRaw(null)->hasInvalid());
        self::assertTrue(VenueSelection::fromRaw(null)->isEmpty());
    }
}
