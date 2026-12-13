<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenueRegions;
use App\Venues\VenueEditing;
use App\Venues\VenueRegionSet;

/**
 * Saves the CMS card "Regionen" (#60). It closes without stamping `cms_edited_at`, as the
 * Google place card does (see VenueEditing): regions are outside the content format, so no
 * import can overwrite them. It purges the listings: the landing pages select venues by region
 * (#66), and the listings filter by the `setting.lake` the lake rule may add (#68, D3). That
 * addition is a change too, so a save that leaves the rows alone still closes then.
 */
final class ChangeVenueRegionsHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
        private readonly VenueRegionSet $regions,
    ) {
    }

    public function __invoke(ChangeVenueRegions $command): void
    {
        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);

        $change = $this->regions->change($venue, $command->statedRegionIds, $command->primaryRegionId, $command->primaryLocked);
        if (!$change->changed && !$change->lakeAdded) {
            return;
        }

        $this->editing->close($venue, markCmsEdited: false);
    }
}
