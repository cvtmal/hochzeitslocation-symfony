<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Portal\ValueObject\PartnerCategory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class PartnerCategoryTest extends TestCase
{
    private const CATALOGUE = __DIR__.'/../../../translations/portal+intl-icu.de.yaml';

    public function test_the_codes_are_the_nine_categories_in_order(): void
    {
        self::assertSame(
            ['location', 'fotograf', 'floristik', 'dj_musik', 'catering', 'planung', 'trauredner', 'mode_beauty', 'sonstiges'],
            array_map(static fn (PartnerCategory $category): string => $category->value, PartnerCategory::cases()),
        );
    }

    public function test_services_are_all_but_the_location_in_enum_order(): void
    {
        self::assertSame(
            ['fotograf', 'floristik', 'dj_musik', 'catering', 'planung', 'trauredner', 'mode_beauty', 'sonstiges'],
            array_map(static fn (PartnerCategory $category): string => $category->value, PartnerCategory::services()),
        );
    }

    /**
     * The keys are built at runtime (`trans()`), so `debug:translation` cannot see a missing one.
     */
    public function test_the_catalogue_names_every_category(): void
    {
        $catalogue = Yaml::parseFile(self::CATALOGUE);
        self::assertIsArray($catalogue);
        self::assertIsArray($catalogue['partner'] ?? null);
        self::assertIsArray($catalogue['partner']['category'] ?? null);

        $labels = $catalogue['partner']['category'];
        foreach (PartnerCategory::cases() as $category) {
            self::assertIsString($labels[$category->value] ?? null, $category->value);
            self::assertNotSame('', trim($labels[$category->value]), $category->value);
        }
        self::assertCount(\count(PartnerCategory::cases()), $labels);
    }
}
