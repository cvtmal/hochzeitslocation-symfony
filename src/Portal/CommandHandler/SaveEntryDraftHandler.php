<?php

declare(strict_types=1);

namespace App\Portal\CommandHandler;

use App\Portal\Command\SaveEntryDraft;
use App\Portal\Exception\EntryDraftNotFound;
use App\Portal\Repository\EntryDraftRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class SaveEntryDraftHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly EntryDraftRepository $drafts,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(SaveEntryDraft $command): void
    {
        $draft = $this->drafts->lock($command->draftId, $command->portalUserId) ?? throw EntryDraftNotFound::forId($command->draftId);

        $draft->save($command->answers, $command->screen, $this->clock->now());
    }
}
