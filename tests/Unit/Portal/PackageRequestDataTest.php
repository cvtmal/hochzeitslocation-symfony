<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Portal\Form\PackageRequestData;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Yaml\Yaml;

final class PackageRequestDataTest extends TestCase
{
    private const CATALOGUE = __DIR__.'/../../../translations/portal+intl-icu.de.yaml';

    public function test_a_location_can_ask_only_for_the_paid_packages(): void
    {
        self::assertSame([Package::Standard, Package::Premium], PackageRequestData::requestable());
    }

    public function test_the_data_class_refuses_the_free_package_and_accepts_a_paid_one(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $free = $validator->validatePropertyValue(PackageRequestData::class, 'package', Package::Free);
        self::assertCount(1, $free);
        self::assertSame('package_request.package.required', $free->get(0)->getMessageTemplate());

        self::assertCount(0, $validator->validatePropertyValue(PackageRequestData::class, 'package', Package::Premium));
    }

    /**
     * The price page names the three packages from the portal catalogue (`site/offer/show.html.twig`).
     */
    public function test_the_catalogue_names_every_package(): void
    {
        $catalogue = Yaml::parseFile(self::CATALOGUE);
        self::assertIsArray($catalogue);
        self::assertIsArray($catalogue['offer'] ?? null);
        self::assertIsArray($catalogue['offer']['package'] ?? null);

        $packages = $catalogue['offer']['package'];
        foreach (Package::cases() as $package) {
            self::assertIsArray($packages[$package->value] ?? null, $package->value);
            self::assertIsString($packages[$package->value]['name'] ?? null, $package->value);
            self::assertNotSame('', trim($packages[$package->value]['name']), $package->value);
        }
    }
}
