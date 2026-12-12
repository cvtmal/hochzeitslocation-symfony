<?php

declare(strict_types=1);

namespace App\Tests\Unit\Geo;

use App\Geo\Exception\InvalidRegionRule;
use App\Geo\ValueObject\RegionRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RegionRuleTest extends TestCase
{
    private const CIRCLE = ['label' => 'Thun', 'lat' => 46.754919, 'lng' => 7.625918, 'km' => 15];

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function refusals(): iterable
    {
        yield 'another key at the top level' => [['towns' => []], 'unknown key "towns"'];
        yield 'a list instead of the three keys' => [[['zh']], 'unknown key "0"'];
        yield 'another key in a circle' => [['circles' => [self::CIRCLE + ['radius' => 5]]], 'unknown key "circles.radius"'];

        yield 'a canton that does not exist' => [['cantons' => ['zh', 'xx']], 'unknown canton "xx"'];
        yield 'a canton in upper case' => [['cantons' => ['ZH']], 'unknown canton "ZH"'];
        yield 'a canton that is no string' => [['cantons' => [1]], 'unknown canton "int"'];
        yield 'cantons that are no list' => [['cantons' => 'zh'], 'unknown canton "string"'];
        yield 'cantons that are null' => [['cantons' => null], 'unknown canton "null"'];

        yield 'municipality zero' => [['municipalities' => [0]], 'municipality number "0"'];
        yield 'municipality above 9999' => [['municipalities' => [10000]], 'municipality number "10000"'];
        yield 'a municipality as a string' => [['municipalities' => ['261']], 'municipality number "261"'];
        yield 'a municipality as a float' => [['municipalities' => [261.0]], 'municipality number "261"'];
        yield 'a municipality that is a list' => [['municipalities' => [[261]]], 'municipality number "array"'];
        yield 'municipalities that are no list' => [['municipalities' => 261], 'municipality number "int"'];

        yield '301 municipalities' => [['municipalities' => range(1, 301)], 'more than 300 municipalities'];
        yield '11 circles' => [['circles' => array_fill(0, 11, self::CIRCLE)], 'more than 10 circles'];

        yield 'circles that are no list' => [['circles' => 'Thun'], 'the circles are not a list'];
        yield 'a circle that is no object' => [['circles' => ['Thun']], 'Circle 1 of the region rule is invalid: it is not an object'];
        yield 'a circle without a label' => [['circles' => [['lat' => 46.75, 'lng' => 7.62, 'km' => 15]]], 'the label must have 1 to 100 characters'];
        yield 'an empty label' => [['circles' => [['label' => ''] + self::CIRCLE]], 'the label must have 1 to 100 characters'];
        yield 'a label of 101 characters' => [['circles' => [['label' => str_repeat('ä', 101)] + self::CIRCLE]], 'the label must have 1 to 100 characters'];
        yield 'a label that is no string' => [['circles' => [['label' => 7] + self::CIRCLE]], 'the label must have 1 to 100 characters'];
        yield 'lat below 45.8' => [['circles' => [['lat' => 45.79] + self::CIRCLE]], 'lat must be a number from 45.8 to 47.9'];
        yield 'lat above 47.9' => [['circles' => [['lat' => 47.91] + self::CIRCLE]], 'lat must be a number from 45.8 to 47.9'];
        yield 'lat as a string' => [['circles' => [['lat' => '46.75'] + self::CIRCLE]], 'lat must be a number from 45.8 to 47.9'];
        yield 'lat missing' => [['circles' => [['label' => 'Thun', 'lng' => 7.62, 'km' => 15]]], 'lat must be a number from 45.8 to 47.9'];
        yield 'lng below 5.9' => [['circles' => [['lng' => 5.89] + self::CIRCLE]], 'lng must be a number from 5.9 to 10.6'];
        yield 'lng above 10.6' => [['circles' => [['lng' => 10.61] + self::CIRCLE]], 'lng must be a number from 5.9 to 10.6'];
        yield 'lng not a number' => [['circles' => [['lng' => \NAN] + self::CIRCLE]], 'lng must be a number from 5.9 to 10.6'];
        yield 'km zero' => [['circles' => [['km' => 0] + self::CIRCLE]], 'km must be a number above 0 and at most 50'];
        yield 'km negative' => [['circles' => [['km' => -1.5] + self::CIRCLE]], 'km must be a number above 0 and at most 50'];
        yield 'km above 50' => [['circles' => [['km' => 50.1] + self::CIRCLE]], 'km must be a number above 0 and at most 50'];
        yield 'km as a string' => [['circles' => [['km' => '15'] + self::CIRCLE]], 'km must be a number above 0 and at most 50'];
        yield 'the second circle' => [['circles' => [self::CIRCLE, ['km' => 51] + self::CIRCLE]], 'Circle 2 of the region rule is invalid'];
    }

    /**
     * @param array<mixed> $rule
     */
    #[DataProvider('refusals')]
    public function test_it_refuses(array $rule, string $message): void
    {
        $this->expectException(InvalidRegionRule::class);
        $this->expectExceptionMessage($message);

        RegionRule::fromArray($rule);
    }

    public function test_the_canonical_form_is_sorted_and_free_of_duplicates(): void
    {
        $rule = RegionRule::fromArray(['municipalities' => [5, 1, 5]]);

        self::assertSame([], $rule->cantons);
        self::assertSame([1, 5], $rule->municipalities);
        self::assertSame([], $rule->circles);
        self::assertSame(['cantons' => [], 'municipalities' => [1, 5], 'circles' => []], $rule->toArray());
    }

    public function test_cantons_are_sorted_and_free_of_duplicates(): void
    {
        self::assertSame(['be', 'zg', 'zh'], RegionRule::fromArray(['cantons' => ['zh', 'be', 'zh', 'zg']])->cantons);
    }

    public function test_liechtenstein_is_accepted(): void
    {
        self::assertSame(['li'], RegionRule::fromArray(['cantons' => ['li']])->cantons);
    }

    public function test_circles_keep_their_order_and_their_values(): void
    {
        $first = ['label' => 'Weggis', 'lat' => 47.033003, 'lng' => 8.433912, 'km' => 10];
        $second = ['label' => 'Greppen', 'lat' => 47, 'lng' => 8, 'km' => 7.5];

        $rule = RegionRule::fromArray(['circles' => [$first, $second, $first]]);

        self::assertSame(
            [$first, ['label' => 'Greppen', 'lat' => 47.0, 'lng' => 8.0, 'km' => 7.5], $first],
            $rule->circles,
        );
    }

    public function test_the_limits_themselves_are_accepted(): void
    {
        $rule = RegionRule::fromArray([
            'municipalities' => [...range(1, 300), 300, 1],
            'circles' => array_fill(0, 10, ['label' => str_repeat('ä', 100), 'lat' => 45.8, 'lng' => 10.6, 'km' => 50]),
        ]);

        self::assertCount(300, $rule->municipalities);
        self::assertCount(10, $rule->circles);
        self::assertSame([9999], RegionRule::fromArray(['municipalities' => [9999]])->municipalities);
    }

    public function test_the_empty_rule_is_valid(): void
    {
        self::assertEquals(RegionRule::empty(), RegionRule::fromArray([]));
        self::assertSame(['cantons' => [], 'municipalities' => [], 'circles' => []], RegionRule::empty()->toArray());
        self::assertEquals(RegionRule::empty(), RegionRule::fromArray(RegionRule::empty()->toArray()));
    }

    public function test_a_rule_survives_its_own_array_form(): void
    {
        $rule = RegionRule::fromArray([
            'circles' => [self::CIRCLE, ['label' => 'Horw', 'lat' => 47.018818, 'lng' => 8.312267, 'km' => 10]],
            'cantons' => ['zg', 'nw'],
            'municipalities' => [1061, 1056],
        ]);

        self::assertEquals($rule, RegionRule::fromArray($rule->toArray()));
        self::assertSame(['cantons', 'municipalities', 'circles'], array_keys($rule->toArray()));
    }
}
