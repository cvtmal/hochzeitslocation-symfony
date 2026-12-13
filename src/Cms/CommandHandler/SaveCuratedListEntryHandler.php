<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\Command\SaveCuratedListEntry;
use App\Cms\Exception\ContentTooLong;
use App\Cms\Exception\CuratedListEntryStale;
use App\Cms\Repository\CuratedListEntryRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PurgeListingsCache;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Rewrites the text of a curated list entry (#81). A save that carries `loadedAt` is refused
 * as stale when the entry's `updated_at` (Unix seconds) moved on since then.
 *
 * After the commit the listings are purged, the curated page with them.
 */
final class SaveCuratedListEntryHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CuratedListEntryRepository $entries,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(SaveCuratedListEntry $command): void
    {
        $text = trim($command->text);
        ContentTooLong::check($text, 'text', 'de', AddCuratedListEntryHandler::MAX_TEXT_LENGTH);

        $entry = $this->entries->get($command->id);
        if (null !== $command->loadedAt && $entry->updatedAt()->format('U') !== $command->loadedAt) {
            throw CuratedListEntryStale::forId($command->id);
        }
        $entry->rewrite($text);

        $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);
    }
}
