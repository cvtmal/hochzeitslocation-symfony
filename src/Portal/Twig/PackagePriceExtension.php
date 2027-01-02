<?php

declare(strict_types=1);

namespace App\Portal\Twig;

use App\Portal\ValueObject\PackagePrice;
use App\Venues\ValueObject\Package;
use Psr\Clock\ClockInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The prices of `PackagePrice` for a template, in whole francs.
 */
final class PackagePriceExtension
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    #[AsTwigFunction('package_price')]
    public function packagePrice(string $package): int
    {
        return intdiv(PackagePrice::regular(Package::from($package)), 100);
    }

    /**
     * The first year's price under the founding offer; null where there is none: Gratis, or a day after the last one.
     * `$day` is the first submission of an entry that has one, else today.
     */
    #[AsTwigFunction('founding_price')]
    public function foundingPrice(string $package, ?\DateTimeImmutable $day = null): ?int
    {
        $package = Package::from($package);
        $price = PackagePrice::firstYear($package, $day ?? $this->clock->now());

        return PackagePrice::isFounding($package, $price) ? intdiv($price, 100) : null;
    }

    #[AsTwigFunction('founding_is_open')]
    public function foundingIsOpen(): bool
    {
        return PackagePrice::foundingIsOpen($this->clock->now());
    }

    #[AsTwigFunction('founding_last_day')]
    public function foundingLastDay(): \DateTimeImmutable
    {
        return PackagePrice::foundingLastDay();
    }
}
