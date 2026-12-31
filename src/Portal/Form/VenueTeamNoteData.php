<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\CarriesLoadedAt;
use App\Cms\Form\VenueCardData;
use App\Cms\ReadModel\VenueEdit;
use App\Venues\Command\ChangeVenueTeamNote;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The manager's note to our team (#96), internal and never on a public page. Staff only read it. The length is the
 * column's (`venues.team_note`).
 */
final class VenueTeamNoteData implements VenueCardData
{
    use CarriesLoadedAt;

    #[Assert\Length(max: 1000, maxMessage: 'cms.venue.too_long')]
    public ?string $teamNote = null;

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        $data->teamNote = $edit->teamNote;

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenueTeamNote
    {
        return new ChangeVenueTeamNote($venueNumber, $this->token(), $changedFields, $this->teamNote);
    }
}
