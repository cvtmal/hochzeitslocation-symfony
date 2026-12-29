<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Paket (#65, D5): what the venue bought and the award staff gave it, staff only. `ChangeVenuePackage` takes no
 * stale token, so `loadedAt` is checked for its shape alone; `VenueCardSaver` diffs the submission against the
 * venue as it is at the POST and dispatches nothing for the same values.
 *
 * `granted` (issue #23) marks a package the venue was given, not sold. Gratis is never granted: the tick with
 * Gratis is refused here, because the command would drop it and still leave an audit row.
 */
final class VenuePackageData implements VenueCardData
{
    use CarriesLoadedAt;

    #[Assert\NotNull(message: 'cms.venue.package.required')]
    public ?Package $package = null;

    public ?Award $award = null;

    public bool $granted = false;

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        $data->package = $edit->header->package;
        $data->award = $edit->header->award;
        $data->granted = $edit->header->packageGranted;

        return $data;
    }

    #[Assert\Callback]
    public function validateGranted(ExecutionContextInterface $context): void
    {
        if ($this->granted && false === $this->package?->isPaid()) {
            $context->buildViolation('cms.venue.package.granted_needs_paid')->atPath('granted')->addViolation();
        }
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenuePackage
    {
        return new ChangeVenuePackage(
            $venueNumber,
            $this->package ?? throw new \LogicException('Validate the form before building its command.'),
            $this->award,
            $this->granted,
        );
    }
}
