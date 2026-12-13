<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenuePartners;
use App\Venues\PartnerSet;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Partner-Dienstleister (#70, R-13), the shape of `VenueWeddingPackagesData`: the venue's partners, then blank
 * rows, as `rowCount()` rows under `rows[0…k-1]` with positions 1…k; the command gets the kept rows by position
 * and replaces the whole list (`PartnerSet`, at most its MAX).
 */
final class VenuePartnersData implements VenueCardData
{
    use CarriesLoadedAt;

    /** Blank rows offered below the venue's partners. */
    public const int BLANK_ROWS = 3;

    /** @var array<int, VenuePartnerRowData> */
    #[Assert\Valid]
    public array $rows = [];

    public static function rowCount(VenueEdit $edit): int
    {
        return min(\count($edit->partners) + self::BLANK_ROWS, PartnerSet::MAX);
    }

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        for ($index = 0, $count = self::rowCount($edit); $index < $count; ++$index) {
            $partner = $edit->partners[$index] ?? null;
            $data->rows[$index] = null === $partner
                ? VenuePartnerRowData::blank($index + 1)
                : VenuePartnerRowData::from($partner, $index + 1);
        }

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenuePartners
    {
        return new ChangeVenuePartners(
            $venueNumber,
            $this->token(),
            $changedFields,
            array_map(static fn (VenuePartnerRowData $row): array => $row->toArray(), $this->kept()),
        );
    }

    /**
     * @return list<VenuePartnerRowData>
     */
    private function kept(): array
    {
        $kept = array_filter($this->rows, static fn (VenuePartnerRowData $row): bool => $row->isKept());
        uksort($kept, static fn (int $a, int $b): int => [$kept[$a]->position ?? \PHP_INT_MAX, $a] <=> [$kept[$b]->position ?? \PHP_INT_MAX, $b]);

        return array_values($kept);
    }
}
