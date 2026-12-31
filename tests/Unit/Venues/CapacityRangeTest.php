<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues;

use App\Venues\CapacityRange;
use App\Venues\Exception\VenueRuleViolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CapacityRangeTest extends TestCase
{
    /**
     * @return iterable<string, array{int|null, int|null, int|null, int}>
     */
    public static function allowed(): iterable
    {
        yield 'no range' => [30, null, null, 150];
        yield 'a range inside minimum and maximum' => [30, 60, 90, 150];
        yield 'equal numbers' => [30, 80, 80, 150];
        yield 'the range is minimum to maximum' => [30, 30, 150, 150];
        yield 'no minimum' => [null, 60, 90, 150];
        yield 'minimum equals maximum' => [100, null, null, 100];
    }

    #[DataProvider('allowed')]
    public function test_an_allowed_range_passes(?int $min, ?int $idealMin, ?int $idealMax, int $max): void
    {
        $this->expectNotToPerformAssertions();

        CapacityRange::check($min, $idealMin, $idealMax, $max);
    }

    /**
     * @return iterable<string, array{int|null, int|null, int|null, int, VenueRuleViolation}>
     */
    public static function refused(): iterable
    {
        yield 'minimum above maximum' => [151, null, null, 150, VenueRuleViolation::capacityRange()];
        yield 'no end' => [30, 60, null, 150, VenueRuleViolation::capacityIdealIncomplete('capacityIdealMax')];
        yield 'no start' => [30, null, 90, 150, VenueRuleViolation::capacityIdealIncomplete('capacityIdealMin')];
        yield 'start above end' => [30, 100, 90, 150, VenueRuleViolation::capacityIdealRange()];
        yield 'start below the minimum' => [30, 20, 90, 150, VenueRuleViolation::capacityIdealOutside('capacityIdealMin')];
        yield 'end above the maximum' => [null, 10, 200, 150, VenueRuleViolation::capacityIdealOutside('capacityIdealMax')];
    }

    #[DataProvider('refused')]
    public function test_a_refusal_names_its_field(?int $min, ?int $idealMin, ?int $idealMax, int $max, VenueRuleViolation $expected): void
    {
        try {
            CapacityRange::check($min, $idealMin, $idealMax, $max);
            self::fail('The range should be refused.');
        } catch (VenueRuleViolation $violation) {
            self::assertSame([$expected->translationKey(), $expected->field], [$violation->translationKey(), $violation->field]);
        }
    }
}
