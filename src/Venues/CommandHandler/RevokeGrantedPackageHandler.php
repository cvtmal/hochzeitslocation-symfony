<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\RevokeGrantedPackage;
use App\Venues\ValueObject\Package;
use App\Venues\VenueEditing;

/**
 * The way back from `GrantVenuePackage` (issue #23): only a granted package falls to Gratis, a bought one stays.
 * Like the grant it stamps no `cms_edited_at` and leaves the listings' purge to the console command.
 */
final class RevokeGrantedPackageHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
    ) {
    }

    /**
     * @return bool whether a granted package was taken back
     */
    public function __invoke(RevokeGrantedPackage $command): bool
    {
        $venue = $this->editing->lock($command->venueNumber);
        if (!$venue->packageGranted()) {
            return false;
        }

        $venue->changePackage(Package::Free, $venue->award());
        $this->editing->close($venue, purgeListings: false, markCmsEdited: false);

        return true;
    }
}
