<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEditWeddingPackage;
use App\Venues\ValueObject\PriceUnit;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One row of the Hochzeitspakete card (#70). A row with every field empty is no package; a filled row needs title,
 * price and price unit (plan P3); a row marked `remove` is dropped unchecked. The price is whole francs, capped as
 * chk_venue_wedding_packages_price caps it (per guest lower than flat).
 */
final class VenueWeddingPackageRowData
{
    public const int MAX_PER_GUEST_FRANCS = 10_000;
    public const int MAX_FLAT_FRANCS = 10_000_000;

    #[Assert\Range(notInRangeMessage: 'cms.venue.position.range', min: 1, max: 99)]
    public ?int $position = null;

    #[Assert\Length(max: 120, maxMessage: 'cms.venue.too_long')]
    public ?string $title = null;

    #[Assert\Range(notInRangeMessage: 'cms.venue.price.range', min: 0, max: self::MAX_FLAT_FRANCS)]
    public ?int $price = null;

    public ?PriceUnit $priceUnit = null;

    #[Assert\Length(max: 2000, maxMessage: 'cms.venue.too_long')]
    public ?string $content = null;

    #[Assert\Range(notInRangeMessage: 'cms.venue.min_guests.range', min: 1, max: 5000)]
    public ?int $minGuests = null;

    public bool $remove = false;

    public static function from(VenueEditWeddingPackage $package, int $position): self
    {
        $row = new self();
        $row->position = $position;
        $row->title = $package->title;
        $row->price = VenuePricesData::francs($package->priceRappen);
        $row->priceUnit = $package->priceUnit;
        $row->content = $package->content;
        $row->minGuests = $package->minGuests;

        return $row;
    }

    public static function blank(int $position): self
    {
        $row = new self();
        $row->position = $position;

        return $row;
    }

    public function isBlank(): bool
    {
        return null === self::text($this->title) && null === $this->price && null === $this->priceUnit
            && null === self::text($this->content) && null === $this->minGuests;
    }

    /**
     * Whether the row becomes a package: neither removed nor blank.
     */
    public function isKept(): bool
    {
        return !$this->remove && !$this->isBlank();
    }

    #[Assert\Callback]
    public function validateComplete(ExecutionContextInterface $context): void
    {
        if (!$this->isKept()) {
            return;
        }
        if (null === self::text($this->title)) {
            $context->buildViolation('cms.venue.wedding_package.title_required')->atPath('title')->addViolation();
        }
        if (null === $this->price) {
            $context->buildViolation('cms.venue.wedding_package.price_required')->atPath('price')->addViolation();
        } elseif (PriceUnit::PerGuest === $this->priceUnit && $this->price > self::MAX_PER_GUEST_FRANCS) {
            $context->buildViolation('cms.venue.wedding_package.per_guest_range')->atPath('price')->addViolation();
        }
        if (null === $this->priceUnit) {
            $context->buildViolation('cms.venue.wedding_package.unit_required')->atPath('priceUnit')->addViolation();
        }
    }

    /**
     * @return array{title: string, priceRappen: int, priceUnit: string, content: ?string, minGuests: ?int}
     */
    public function toArray(): array
    {
        $invalid = static fn (): never => throw new \LogicException('Validate the form before building its command.');

        return [
            'title' => self::text($this->title) ?? $invalid(),
            'priceRappen' => VenuePricesData::rappen($this->price) ?? $invalid(),
            'priceUnit' => ($this->priceUnit ?? $invalid())->value,
            'content' => self::text($this->content),
            'minGuests' => $this->minGuests,
        ];
    }

    private static function text(?string $value): ?string
    {
        $value = null === $value ? '' : trim($value);

        return '' === $value ? null : $value;
    }
}
