<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenueWeddingPackages;
use App\Venues\WeddingPackageSet;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Hochzeitspakete (#70, R-12, research D7): the venue's packages, then blank rows, as `rowCount()` rows under
 * `rows[0…k-1]`; the type builds the same rows from the same `VenueEdit`. Positions are prefilled 1…k. The command
 * gets the rows that are neither removed nor blank, ordered by position, a tie by row order, and replaces the whole
 * list (`WeddingPackageSet`, at most its MAX).
 */
final class VenueWeddingPackagesData implements VenueCardData
{
    use CarriesLoadedAt;

    /** Blank rows offered below the venue's packages. */
    public const int BLANK_ROWS = 3;

    /** @var array<int, VenueWeddingPackageRowData> */
    #[Assert\Valid]
    public array $rows = [];

    public static function rowCount(VenueEdit $edit): int
    {
        return min(\count($edit->weddingPackages) + self::BLANK_ROWS, WeddingPackageSet::MAX);
    }

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        for ($index = 0, $count = self::rowCount($edit); $index < $count; ++$index) {
            $package = $edit->weddingPackages[$index] ?? null;
            $data->rows[$index] = null === $package
                ? VenueWeddingPackageRowData::blank($index + 1)
                : VenueWeddingPackageRowData::from($package, $index + 1);
        }

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenueWeddingPackages
    {
        return new ChangeVenueWeddingPackages(
            $venueNumber,
            $this->token(),
            $changedFields,
            array_map(static fn (VenueWeddingPackageRowData $row): array => $row->toArray(), $this->kept()),
        );
    }

    /**
     * @return list<VenueWeddingPackageRowData>
     */
    private function kept(): array
    {
        $kept = array_filter($this->rows, static fn (VenueWeddingPackageRowData $row): bool => $row->isKept());
        uksort($kept, static fn (int $a, int $b): int => [$kept[$a]->position ?? \PHP_INT_MAX, $a] <=> [$kept[$b]->position ?? \PHP_INT_MAX, $b]);

        return array_values($kept);
    }
}
