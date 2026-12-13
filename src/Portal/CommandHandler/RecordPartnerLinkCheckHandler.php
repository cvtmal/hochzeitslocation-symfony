<?php

declare(strict_types=1);

namespace App\Portal\CommandHandler;

use App\Portal\Command\RecordPartnerLinkCheck;
use App\Portal\Repository\PartnerSubmissionRepository;
use App\Shared\Messenger\CommandHandlerInterface;

/**
 * Stores the state and the time on the row. No purge: /partner does not show the link state.
 */
final class RecordPartnerLinkCheckHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly PartnerSubmissionRepository $submissions,
    ) {
    }

    public function __invoke(RecordPartnerLinkCheck $command): void
    {
        $this->submissions->get($command->id)->recordLinkCheck($command->state, $command->checkedAt);
    }
}
