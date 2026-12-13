<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenueRegions;
use App\Venues\ValueObject\VenueRegionSource;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Regionen (#60, D6): the regions stated for the venue by hand, its primary region and the lock that keeps the
 * primary over a recompute. `stated` and `primary` are region ids. A null primary is the proposal, which
 * cannot be locked; the handler refuses a region that cannot be stated and a primary the venue is not in.
 * `from()` loads the primary only when it is locked (#69, research D6): an unlocked primary is the proposal, so the
 * select shows the placeholder and an untouched card keeps the proposal. Otherwise a stated, unlocked primary could
 * never be unticked, because the card would send it back as the primary of a venue no longer in it.
 */
final class VenueRegionsData implements VenueCardData
{
    use CarriesLoadedAt;

    /** @var array<int, string> region ids; the form writes the array, so `toCommand()` makes it a list */
    public array $stated = [];

    public ?string $primary = null;

    public bool $primaryLocked = false;

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        foreach ($edit->regions as $region) {
            if (VenueRegionSource::Stated->value === $region->source) {
                $data->stated[] = $region->id;
            }
            if ($region->isPrimary && $region->primaryLocked) {
                $data->primary = $region->id;
                $data->primaryLocked = true;
            }
        }
        sort($data->stated);

        return $data;
    }

    #[Assert\IsTrue(message: 'cms.venue.regions.lock_needs_primary')]
    public function isLockWithPrimary(): bool
    {
        return !$this->primaryLocked || null !== $this->primary;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenueRegions
    {
        return new ChangeVenueRegions($venueNumber, $this->token(), $changedFields, array_values($this->stated), $this->primary, $this->primaryLocked);
    }
}
