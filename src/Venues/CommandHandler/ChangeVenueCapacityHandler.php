<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\CapacityRange;
use App\Venues\Command\ChangeVenueCapacity;
use App\Venues\VenueEditing;

/**
 * Sets minimum, ideal range and maximum. Numbers that do not fit each other are refused (CapacityRange), never
 * cleared: the manager has a field for each of them.
 */
final class ChangeVenueCapacityHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
    ) {
    }

    public function __invoke(ChangeVenueCapacity $command): void
    {
        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);
        CapacityRange::check($command->capacityMin, $command->capacityIdealMin, $command->capacityIdealMax, $command->capacityMax);

        $venue->changeCapacity($command->capacityMax, $command->capacityMin, $command->capacityIdealMin, $command->capacityIdealMax);

        $this->editing->close($venue);
    }
}
