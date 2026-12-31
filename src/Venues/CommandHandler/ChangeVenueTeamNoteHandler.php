<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenueTeamNote;
use App\Venues\VenueEditing;

/**
 * The note to the team of #96. No public page shows it, so no listing is purged; the venue
 * purge of `close()` stays, as for every CMS write.
 */
final class ChangeVenueTeamNoteHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
    ) {
    }

    public function __invoke(ChangeVenueTeamNote $command): void
    {
        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);

        $venue->changeTeamNote($command->teamNote);

        $this->editing->close($venue, purgeListings: false);
    }
}
