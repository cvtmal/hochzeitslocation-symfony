<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Portal\ValueObject\RequestedPackage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class RequestedPackageTest extends TestCase
{
    private const CATALOGUE = __DIR__.'/../../../translations/portal+intl-icu.de.yaml';

    public function test_the_codes_are_exactly_standard_and_premium(): void
    {
        self::assertSame(
            ['standard', 'premium'],
            array_map(static fn (RequestedPackage $package): string => $package->value, RequestedPackage::cases()),
        );
    }

    public function test_label_is_a_key_of_the_portal_catalogue(): void
    {
        self::assertSame('offer.package.premium.name', RequestedPackage::Premium->label()->getMessage());
        self::assertSame('portal', RequestedPackage::Premium->label()->getDomain());
    }

    /**
     * The keys are built at runtime, so `debug:translation` cannot see a missing one.
     */
    public function test_the_catalogue_names_every_package_and_the_free_one(): void
    {
        $catalogue = Yaml::parseFile(self::CATALOGUE);
        self::assertIsArray($catalogue);
        self::assertIsArray($catalogue['offer'] ?? null);
        self::assertIsArray($catalogue['offer']['package'] ?? null);

        $packages = $catalogue['offer']['package'];
        $codes = array_map(static fn (RequestedPackage $package): string => $package->value, RequestedPackage::cases());
        foreach ([...$codes, 'free'] as $code) {
            self::assertIsArray($packages[$code] ?? null, $code);
            self::assertIsString($packages[$code]['name'] ?? null, $code);
            self::assertNotSame('', trim($packages[$code]['name']), $code);
        }
    }
}
