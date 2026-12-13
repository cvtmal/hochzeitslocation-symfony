<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cms;

use App\Cms\Exception\InvalidGuide;
use App\Cms\ValueObject\StoredCriteria;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StoredCriteriaTest extends TestCase
{
    public function test_a_pasted_address_keeps_its_query_without_the_page(): void
    {
        self::assertSame(
            ['ceremony' => ['free_ceremony']],
            StoredCriteria::fromInput('  https://hochzeitslocation.ch/locations?ceremony[]=free_ceremony&page=3#results '),
        );
    }

    public function test_a_bare_query_is_read_as_well(): void
    {
        self::assertSame(
            ['kind' => ['castle', 'barn'], 'capacity_min' => '80', 'q' => 'see sicht'],
            StoredCriteria::fromInput('kind%5B%5D=castle&kind[]=barn&capacity_min=80&q=see+sicht'),
        );
        self::assertSame(['canton' => 'zh'], StoredCriteria::fromInput('?canton=zh'));
    }

    public function test_nothing_and_an_address_without_a_query_are_no_criteria(): void
    {
        self::assertSame([], StoredCriteria::fromInput(''));
        self::assertSame([], StoredCriteria::fromInput('   '));
        self::assertSame([], StoredCriteria::fromInput('https://hochzeitslocation.ch/locations'));
        self::assertSame([], StoredCriteria::fromInput('/locations?page=2'));
    }

    public function test_empty_filters_are_dropped(): void
    {
        self::assertSame(['kind' => ['castle']], StoredCriteria::fromInput('/locations?q=&kind[]=&kind[]=castle&ceremony[]='));
    }

    #[DataProvider('nestedQueries')]
    public function test_a_parameter_nested_deeper_than_a_list_is_refused(string $input): void
    {
        $this->expectExceptionObject(InvalidGuide::criteriaShape());

        StoredCriteria::fromInput($input);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nestedQueries(): iterable
    {
        yield 'a list in a list' => ['/locations?kind[][]=castle'];
        yield 'named keys' => ['/locations?kind[a]=castle'];
        yield 'a map below a list' => ['kind[a][]=castle'];
        yield 'invalid UTF-8' => ['q=%FF'];
        yield 'a NUL' => ['q=a%00b'];
    }

    /**
     * @param array<mixed> $criteria
     */
    #[DataProvider('wrongShapes')]
    public function test_checked_refuses_a_wrong_shape(array $criteria): void
    {
        $this->expectExceptionObject(InvalidGuide::criteriaShape());

        StoredCriteria::checked($criteria);
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function wrongShapes(): iterable
    {
        yield 'a list key' => [['castle']];
        yield 'an empty value' => [['kind' => '']];
        yield 'an empty list' => [['kind' => []]];
        yield 'a number' => [['capacity_min' => 80]];
        yield 'an empty item' => [['kind' => ['castle', '']]];
        yield 'a map' => [['kind' => ['a' => 'castle']]];
    }

    public function test_the_query_string_reads_back_to_the_same_criteria(): void
    {
        $criteria = ['ceremony' => ['free_ceremony'], 'kind' => ['castle', 'barn'], 'q' => 'See & Sicht', 'capacity_min' => '80'];

        $query = StoredCriteria::toQueryString($criteria);

        self::assertSame('ceremony[]=free_ceremony&kind[]=castle&kind[]=barn&q=See%20%26%20Sicht&capacity_min=80', $query);
        self::assertSame($criteria, StoredCriteria::fromInput($query));
        self::assertSame('', StoredCriteria::toQueryString([]));
    }
}
