<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenuePrices;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\VenueEditing;

/**
 * The prices of #70. A Saalmiete "bis" needs a "von" and may not be below it (chk_venues_room_rent_range
 * backs this). The price level feeds the listing filter, so the listings are purged too.
 */
final class ChangeVenuePricesHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
    ) {
    }

    public function __invoke(ChangeVenuePrices $command): void
    {
        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);

        $from = $command->roomRentFromRappen;
        $to = $command->roomRentToRappen;
        if (null !== $to && (null === $from || $to < $from)) {
            throw VenueRuleViolation::roomRentRange();
        }

        $venue->changePrices($from, $to, $command->menuFromRappen, $command->minimumSpendRappen, $command->priceLevel, $command->externalCatererFeeRappen);

        $this->editing->close($venue);
    }
}
