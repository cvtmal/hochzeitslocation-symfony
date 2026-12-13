<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenueFaqEntries;
use App\Venues\FaqEntrySet;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * «Häufige Fragen» (#83, tab row 96), the shape of `VenuePartnersData`: the venue's entries, then blank rows, as
 * `rowCount()` rows under `rows[0…k-1]` with positions 1…k; the command gets the kept rows by position and replaces
 * the whole list (`FaqEntrySet`, at most its MAX).
 */
final class VenueFaqEntriesData implements VenueCardData
{
    use CarriesLoadedAt;

    /** Blank rows offered below the venue's entries. */
    public const int BLANK_ROWS = 3;

    /** @var array<int, VenueFaqEntryRowData> */
    #[Assert\Valid]
    public array $rows = [];

    public static function rowCount(VenueEdit $edit): int
    {
        return min(\count($edit->faqEntries) + self::BLANK_ROWS, FaqEntrySet::MAX);
    }

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        for ($index = 0, $count = self::rowCount($edit); $index < $count; ++$index) {
            $entry = $edit->faqEntries[$index] ?? null;
            $data->rows[$index] = null === $entry
                ? VenueFaqEntryRowData::blank($index + 1)
                : VenueFaqEntryRowData::from($entry, $index + 1);
        }

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenueFaqEntries
    {
        return new ChangeVenueFaqEntries(
            $venueNumber,
            $this->token(),
            $changedFields,
            array_map(static fn (VenueFaqEntryRowData $row): array => $row->toArray(), $this->kept()),
        );
    }

    /**
     * @return list<VenueFaqEntryRowData>
     */
    private function kept(): array
    {
        $kept = array_filter($this->rows, static fn (VenueFaqEntryRowData $row): bool => $row->isKept());
        uksort($kept, static fn (int $a, int $b): int => [$kept[$a]->position ?? \PHP_INT_MAX, $a] <=> [$kept[$b]->position ?? \PHP_INT_MAX, $b]);

        return array_values($kept);
    }
}
