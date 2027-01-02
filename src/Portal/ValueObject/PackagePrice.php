<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use App\Venues\ValueObject\Package;

/**
 * What a package costs a year, in Rappen and before VAT (#131): the one place with a price, for the page that shows it,
 * the order that quotes it and the invoice the CRM drafts from it. The founding offer halves the first year of an entry
 * that was first submitted on or before its last day; the day is the one in Zurich.
 */
final readonly class PackagePrice
{
    public const int STANDARD = 25000;
    public const int PREMIUM = 65000;
    public const string FOUNDING_LAST_DAY = '2027-06-30';

    private const string TIMEZONE = 'Europe/Zurich';

    public static function regular(Package $package): int
    {
        return match ($package) {
            Package::Free => 0,
            Package::Standard => self::STANDARD,
            Package::Premium => self::PREMIUM,
        };
    }

    public static function firstYear(Package $package, \DateTimeImmutable $day): int
    {
        return self::foundingIsOpen($day) ? self::founding($package) : self::regular($package);
    }

    public static function foundingIsOpen(\DateTimeImmutable $now): bool
    {
        return $now->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d') <= self::FOUNDING_LAST_DAY;
    }

    public static function isFounding(Package $package, int $rappen): bool
    {
        return Package::Free !== $package && self::founding($package) === $rappen;
    }

    /**
     * A timestamp for a text's `{until, date, …}`: the ICU formatter refuses a date object that a text does not use.
     * Noon, so that the day reads the same in whatever time zone it is formatted.
     */
    public static function foundingLastDay(): int
    {
        return new \DateTimeImmutable(self::FOUNDING_LAST_DAY.' 12:00', new \DateTimeZone(self::TIMEZONE))->getTimestamp();
    }

    private static function founding(Package $package): int
    {
        return intdiv(self::regular($package), 2);
    }
}
