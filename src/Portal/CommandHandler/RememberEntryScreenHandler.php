<?php

declare(strict_types=1);

namespace App\Portal\CommandHandler;

use App\Portal\Command\RememberEntryScreen;
use App\Portal\Repository\SubmissionRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Exception\VenueNotFound;
use App\Venues\Repository\VenueRepository;

/**
 * A claimed location has no submission before its first review, so there is nothing to remember its screen in.
 */
final class RememberEntryScreenHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueRepository $venues,
        private readonly SubmissionRepository $submissions,
    ) {
    }

    public function __invoke(RememberEntryScreen $command): void
    {
        $venueId = $this->venues->idByNumber($command->venueNumber) ?? throw VenueNotFound::forNumber($command->venueNumber);

        $this->submissions->ofVenue($venueId)?->rememberScreen($command->screen);
    }
}
