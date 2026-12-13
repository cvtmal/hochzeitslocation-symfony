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
 * The answer says whether an invoice is due (G15): the package changed and the new one is paid, so Gratis → Standard
 * and Standard ↔ Premium count, a return to Gratis and an award on its own do not. The caller then fires
 * PaidPackageSet through VenueEvents, after the commit, because a handler cannot run code after its own.
 */
final class ChangeVenuePackageHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
    ) {
    }

    /**
     * @return bool whether the package changed to a paid one
     */
    public function __invoke(ChangeVenuePackage $command): bool
    {
        $venue = $this->editing->lock($command->venueNumber);
        $packageChanged = $command->package !== $venue->package();
        if (!$packageChanged && $command->award === $venue->award()) {
            return false;
        }

        $venue->changePackage($command->package, $command->award);
        $this->editing->close($venue);

        return $packageChanged && $command->package->isPaid();
    }
}
