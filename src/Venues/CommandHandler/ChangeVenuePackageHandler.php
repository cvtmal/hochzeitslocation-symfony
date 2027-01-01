<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\VenueEditing;

/**
 * `package_rank` orders the listings and a card shows the badges, so the listings are purged too. close() stamps
 * `cms_edited_at` on purpose: without it the next import would write over a package staff set.
 *
 * The answer says whether an invoice is due (G15): the package or its granted flag changed and the venue now has a
 * bought package, so Gratis → Standard, Standard ↔ Premium and a granted package that becomes a bought one count;
 * a return to Gratis, an award on its own and a package that is granted (issue #23) do not. The caller then fires
 * PaidPackageSet through VenueEvents, after the commit, because a handler cannot run code after its own. Only the
 * activation of a won deal does not: the win has written its invoice task.
 */
final class ChangeVenuePackageHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
    ) {
    }

    /**
     * @return bool whether the package changed to a bought one
     */
    public function __invoke(ChangeVenuePackage $command): bool
    {
        $venue = $this->editing->lock($command->venueNumber);
        $granted = $command->granted && $command->package->isPaid();
        $packageChanged = $command->package !== $venue->package() || $granted !== $venue->packageGranted();
        if (!$packageChanged && $command->award === $venue->award()) {
            return false;
        }

        $venue->changePackage($command->package, $command->award, $granted);
        $this->editing->close($venue);

        return $packageChanged && $command->package->isPaid() && !$granted;
    }
}
