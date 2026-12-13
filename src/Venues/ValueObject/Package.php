<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What a venue bought (S19, R-7): Gratis, Standard or Premium, cheapest first.
 *
 * The value is stored in `venues.package` (chk_venues_package); the database derives
 * `venues.package_rank` from it with the same ranks as rank(), so listings order by
 * package_rank (R-9). A deal sells only a paid one (chk_crm_deals_package).
 *
 * The package decides what the public profile shows (R-8, the table in `docs/scope.md`).
 * Every such rule is a method here, so no template or query compares a package value itself.
 * A limit of NULL means "all"; data above a limit is kept and only not shown.
 */
enum Package: string implements TranslatableInterface
{
    case Free = 'free';
    case Standard = 'standard';
    case Premium = 'premium';

    /**
     * 1 (best) … 3, equal to the generated column venues.package_rank.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Premium => 1,
            self::Standard => 2,
            self::Free => 3,
        };
    }

    public function isPaid(): bool
    {
        return self::Free !== $this;
    }

    /**
     * Lists show a badge for Premium only (R-9).
     */
    public function hasBadge(): bool
    {
        return self::Premium === $this;
    }

    public function photoLimit(): ?int
    {
        return match ($this) {
            self::Free => 1,
            self::Standard => 25,
            self::Premium => null,
        };
    }

    public function documentLimit(): ?int
    {
        return match ($this) {
            self::Free => 0,
            self::Standard => 3,
            self::Premium => null,
        };
    }

    public function weddingPackageLimit(): ?int
    {
        return match ($this) {
            self::Free => 0,
            self::Standard => 1,
            self::Premium => null,
        };
    }

    public function partnerLimit(): ?int
    {
        return match ($this) {
            self::Free => 0,
            self::Standard => 3,
            self::Premium => null,
        };
    }

    /**
     * Phone, e-mail, website and Instagram.
     */
    public function showsContact(): bool
    {
        return $this->isPaid();
    }

    /**
     * Whether the website link goes out without `nofollow`.
     */
    public function followsWebsiteLink(): bool
    {
        return $this->isPaid();
    }

    public function showsRooms(): bool
    {
        return $this->isPaid();
    }

    public function showsPrices(): bool
    {
        return $this->isPaid();
    }

    public function showsFaq(): bool
    {
        return $this->isPaid();
    }

    public function showsGoogleRating(): bool
    {
        return $this->isPaid();
    }

    /**
     * The fields marked "Standard" in «Ausstattung».
     */
    public function showsStandardFields(): bool
    {
        return $this->isPaid();
    }

    public function showsVideo(): bool
    {
        return self::Premium === $this;
    }

    public function highlightsWeddingPackages(): bool
    {
        return self::Premium === $this;
    }

    /**
     * "Ähnliche Locations" on the profile: only a Gratis profile points at other venues.
     */
    public function showsSimilar(): bool
    {
        return self::Free === $this;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('package.'.$this->value, [], 'venues', $locale);
    }
}
