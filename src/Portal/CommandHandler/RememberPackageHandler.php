<?php

declare(strict_types=1);

namespace App\Portal\CommandHandler;

use App\Portal\Command\RememberPackage;
use App\Portal\Repository\SubmissionRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Exception\VenueNotFound;
use App\Venues\Repository\VenueRepository;

/**
 * Updates a submission and never creates one: a claimed location has none before its first review, and a row made here
 * would turn it into a draft. Its wish is not remembered (D-059).
 */
final class RememberPackageHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueRepository $venues,
        private readonly SubmissionRepository $submissions,
    ) {
    }

    public function __invoke(RememberPackage $command): void
    {
        $venueId = $this->venues->idByNumber($command->venueNumber) ?? throw VenueNotFound::forNumber($command->venueNumber);

        $this->submissions->ofVenue($venueId)?->rememberPackage($command->package);
    }
}
