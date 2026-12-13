<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenuePrices;
use App\Venues\ValueObject\PriceLevel;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Preise (#70, R-12): Saalmiete von–bis, Menü ab pro Gast and Mindestumsatz in whole francs (the venue stores
 * Rappen, `* 100` / `intdiv(…, 100)`; the content format and the import only know whole francs), and the hand-set
 * price level, which `Venue::changePrices()` overrides while there is a menu price. The limits are the CHECKs'.
 * #79 added the fee for an external caterer («Gebühr für eigenen Caterer», whole francs, empty = none).
 */
final class VenuePricesData implements VenueCardData
{
    use CarriesLoadedAt;

    /** chk_venues_room_rent_from, _to, chk_venues_minimum_spend, chk_venues_external_caterer_fee: at most 1'000'000'000 Rappen. */
    public const int MAX_FRANCS = 10_000_000;
    /** chk_venues_menu_from: at most 1'000'000 Rappen per guest. */
    public const int MAX_MENU_FRANCS = 10_000;

    #[Assert\Range(notInRangeMessage: 'cms.venue.price.range', min: 0, max: self::MAX_FRANCS)]
    public ?int $roomRentFrom = null;

    #[Assert\Range(notInRangeMessage: 'cms.venue.price.range', min: 0, max: self::MAX_FRANCS)]
    public ?int $roomRentTo = null;

    #[Assert\Range(notInRangeMessage: 'cms.venue.price.menu_range', min: 0, max: self::MAX_MENU_FRANCS)]
    public ?int $menuFrom = null;

    #[Assert\Range(notInRangeMessage: 'cms.venue.price.range', min: 0, max: self::MAX_FRANCS)]
    public ?int $minimumSpend = null;

    #[Assert\Range(notInRangeMessage: 'cms.venue.price.range', min: 0, max: self::MAX_FRANCS)]
    public ?int $externalCatererFee = null;

    public ?PriceLevel $priceLevel = null;

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        $data->roomRentFrom = self::francs($edit->roomRentFromRappen);
        $data->roomRentTo = self::francs($edit->roomRentToRappen);
        $data->menuFrom = self::francs($edit->menuFromRappen);
        $data->minimumSpend = self::francs($edit->minimumSpendRappen);
        $data->externalCatererFee = self::francs($edit->externalCatererFeeRappen);
        $data->priceLevel = $edit->priceLevel;

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenuePrices
    {
        return new ChangeVenuePrices(
            $venueNumber,
            $this->token(),
            $changedFields,
            self::rappen($this->roomRentFrom),
            self::rappen($this->roomRentTo),
            self::rappen($this->menuFrom),
            self::rappen($this->minimumSpend),
            $this->priceLevel,
            self::rappen($this->externalCatererFee),
        );
    }

    /**
     * chk_venues_room_rent_range: «bis» needs «von» and is not below it.
     */
    #[Assert\Callback]
    public function validateRoomRent(ExecutionContextInterface $context): void
    {
        if (null === $this->roomRentTo) {
            return;
        }
        if (null === $this->roomRentFrom || $this->roomRentTo < $this->roomRentFrom) {
            $context->buildViolation('cms.venue.room_rent.range')->atPath('roomRentTo')->addViolation();
        }
    }

    public static function francs(?int $rappen): ?int
    {
        return null === $rappen ? null : intdiv($rappen, 100);
    }

    public static function rappen(?int $francs): ?int
    {
        return null === $francs ? null : $francs * 100;
    }
}
