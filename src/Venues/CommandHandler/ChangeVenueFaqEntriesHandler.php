<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenueFaqEntries;
use App\Venues\FaqEntrySet;
use App\Venues\VenueEditing;

/**
 * Replaces the «Häufige Fragen» of #83 through FaqEntrySet, which refuses more than its MAX and an entry without
 * question or answer or longer than its column. The entries show on the detail page only, so the listings stay
 * cached.
 */
final class ChangeVenueFaqEntriesHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
        private readonly FaqEntrySet $entries,
    ) {
    }

    public function __invoke(ChangeVenueFaqEntries $command): void
    {
        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);

        $this->entries->replace($venue, $command->entries);

        $this->editing->close($venue, purgeListings: false);
    }
}
