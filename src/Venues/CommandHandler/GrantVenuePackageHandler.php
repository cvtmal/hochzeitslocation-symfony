<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\GrantVenuePackage;
use App\Venues\VenueEditing;

/**
 * A bought package always wins (issue #23): a venue that has one is left as it is. Otherwise the venue gets the
 * package as a granted one and keeps its award.
 *
 * Unlike `ChangeVenuePackage` it closes without stamping `cms_edited_at`: the grant is not staff work on the
 * content, and a stamp would shut the venue out of every later folder import. The import keeps the granted
 * package (`ImportVenueContentHandler`). It purges the venue's page only; the console command purges the listings
 * once after its run. Nobody fires `PaidPackageSet` for a grant, so no invoice task is written.
 */
final class GrantVenuePackageHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
    ) {
    }

    /**
     * @return bool whether the venue's package changed; false for a bought package and for the same grant again
     */
    public function __invoke(GrantVenuePackage $command): bool
    {
        if (!$command->package->isPaid()) {
            throw new \InvalidArgumentException('Only a paid package can be granted.');
        }

        $venue = $this->editing->lock($command->venueNumber);
        $bought = $venue->package()->isPaid() && !$venue->packageGranted();
        if ($bought || ($venue->packageGranted() && $command->package === $venue->package())) {
            return false;
        }

        $venue->changePackage($command->package, $venue->award(), granted: true);
        $this->editing->close($venue, purgeListings: false, markCmsEdited: false);

        return true;
    }
}
