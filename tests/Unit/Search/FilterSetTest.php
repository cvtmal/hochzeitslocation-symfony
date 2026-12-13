<?php

declare(strict_types=1);

namespace App\Tests\Unit\Search;

use App\Search\ReadModel\KnownTerms;
use App\Search\ReadModel\SearchCriteria;
use App\Search\ValueObject\FilterSet;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * Holds the listing's filters to column E «Suchfilter» of the workbook «Ausstattung» (#78).
 * The fixture is the sheet's header (line 3 of `docs/harness/workbook/Ausstattung.csv`) and
 * every row of lines 7–84 whose column E is neither empty nor "nein", copied verbatim.
 */
final class FilterSetTest extends TestCase
{
    private const string FIXTURE = __DIR__.'/../../Fixtures/Search/ausstattung-suchfilter.csv';
    private const string TOWN = '0198a3c4-6b1e-7f3a-9c2d-1e4f5a6b7c8d';

    public function test_the_filter_fields_are_exactly_the_sheets_column_e(): void
    {
        $fields = $this->sheetFields();
        $mapped = array_keys(FilterSet::FIELDS);

        self::assertSame([], array_values(array_intersect($mapped, FilterSet::MISSING)), 'a field is both mapped and missing');
        $expected = array_merge($mapped, FilterSet::MISSING);
        sort($expected);
        sort($fields);
        self::assertSame($fields, $expected);
    }

    public function test_the_codec_writes_exactly_the_parameters_of_the_filter_set(): void
    {
        $named = array_merge($this->fieldParams(), FilterSet::NON_FIELD);
        $query = [
            'canton' => 'zh', 'place' => self::TOWN, 'radius' => '10', 'guests' => '100', 'region' => 'zuerich',
            'capacity_min' => '80', 'q' => 'Schloss', 'curfew' => 'none', 'party' => '1', 'kids' => '1', 'menu' => '120',
            'page' => '2',
            // Removed with #78: the codec must not write them back.
            'infra' => ['wifi'], 'furniture' => ['chairs'], 'tech' => ['projector_screen'],
            'rooms' => '2', 'area' => '100', 'height' => '3.5',
        ];
        /** @var array<string, list<string>> $lists */
        $lists = ['setting' => ['lake'], 'kind' => ['castle'], 'style' => ['rustic']];
        foreach (FilterSet::FIELDS as $keys) {
            foreach ($keys as $key) {
                if (str_contains($key, '=')) {
                    [$param, $code] = explode('=', $key, 2);
                    $lists[$param][] = $code;
                }
            }
        }
        /** @var InputBag<string> $bag */
        $bag = new InputBag($lists + $query);

        $written = array_keys(SearchCriteria::fromQuery($bag, $this->known())->toQuery());

        sort($written);
        $named = array_values(array_unique($named));
        sort($named);
        self::assertSame($named, $written);
    }

    public function test_every_filter_code_is_one_of_the_filter_set_and_back(): void
    {
        $codes = [];
        foreach (FilterSet::FIELDS as $keys) {
            foreach ($keys as $key) {
                if (str_contains($key, '=')) {
                    $codes[] = $key;
                }
            }
        }

        $offered = [];
        foreach (SearchCriteria::FILTER_CODES as $param => $groupCodes) {
            foreach ($groupCodes as $code) {
                $offered[] = $param.'='.$code;
            }
        }
        foreach (SearchCriteria::ACCESS as $access) {
            $offered[] = 'access='.$access->value;
        }
        foreach (SearchCriteria::PRICES as $price) {
            $offered[] = 'price='.$price->value;
        }

        sort($codes);
        sort($offered);
        self::assertSame($offered, $codes);
        // A term group FILTER_CODES does not list filters on all its codes: the sheet names it whole.
        foreach (SearchCriteria::PARAMS as $param => $group) {
            if (!isset(SearchCriteria::FILTER_CODES[$group->value])) {
                self::assertContains($param, $this->fieldParams(), $param);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function sheetFields(): array
    {
        $handle = fopen(self::FIXTURE, 'r');
        self::assertNotFalse($handle);
        $header = fgetcsv($handle, escape: '');
        self::assertSame(['Bereich', 'Feld', 'Typ', 'Werte / Optionen', 'Suchfilter'], \array_slice((array) $header, 0, 5));

        $fields = [];
        while (false !== ($row = fgetcsv($handle, escape: ''))) {
            self::assertIsString($row[1] ?? null);
            self::assertIsString($row[4] ?? null);
            self::assertNotSame('', trim($row[4]));
            self::assertStringStartsNotWith('nein', $row[4]);
            $fields[] = rtrim($row[1], '*');
        }
        fclose($handle);

        return $fields;
    }

    /**
     * @return list<string>
     */
    private function fieldParams(): array
    {
        $params = [];
        foreach (FilterSet::FIELDS as $keys) {
            foreach ($keys as $key) {
                $params[] = explode('=', $key, 2)[0];
            }
        }

        return array_values(array_unique($params));
    }

    private function known(): KnownTerms
    {
        return KnownTerms::of([
            'setting' => ['lake'],
            'kind' => ['castle'],
            'style' => ['rustic'],
            'infrastructure' => ['wifi'],
            'technology' => ['projector_screen'],
            'surroundings' => ['garden'],
            'ceremony' => ['civil_ceremony', 'free_ceremony', 'free_ceremony_outdoor', 'registry_office', 'chapel'],
            // external_caterers has no vocabulary row since #83: an alias (SearchCriteria::ALIAS_CODES).
            'amenity' => ['overnight', 'dance_floor', 'lake_view', 'outdoor_dining', 'wheelchair_access', 'dogs_allowed'],
            'usage' => ['exclusive'],
            'dining' => ['vegan', 'halal', 'kosher'],
        ]);
    }
}
