<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paket (#65, D5): what the venue bought and the award staff gave it, staff only. `ChangeVenuePackage` takes no
 * stale token, so `loadedAt` is checked for its shape alone; `VenueCardSaver` diffs the submission against the
 * venue as it is at the POST and dispatches nothing for the same pair.
 */
final class VenuePackageData implements VenueCardData
{
    use CarriesLoadedAt;

    #[Assert\NotNull(message: 'cms.venue.package.required')]
    public ?Package $package = null;

    public ?Award $award = null;

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        $data->package = $edit->header->package;
        $data->award = $edit->header->award;

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenuePackage
    {
        return new ChangeVenuePackage(
            $venueNumber,
            $this->package ?? throw new \LogicException('Validate the form before building its command.'),
            $this->award,
        );
    }
}
