<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\RemoveStoredFiles;
use App\Contributions\FileStore;
use App\Shared\Messenger\CommandHandlerInterface;

/**
 * Runs after the commit, so it never throws: a file left behind must not report the committed change as failed.
 */
final class RemoveStoredFilesHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly FileStore $store,
    ) {
    }

    public function __invoke(RemoveStoredFiles $command): void
    {
        if (null === $command->storedName) {
            $this->store->removeAll($command->invitationId);
        } else {
            $this->store->remove($command->invitationId, $command->storedName);
        }
    }
}
