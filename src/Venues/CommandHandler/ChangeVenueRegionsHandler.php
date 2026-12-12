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
 * import can overwrite them. No listing shows them, so the listings keep their cache.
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
        if (!$change->changed) {
            return;
        }

        $this->editing->close($venue, purgeListings: false, markCmsEdited: false);
    }
}
