<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\Command\RemoveCuratedListEntry;
use App\Cms\Repository\CuratedListEntryRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PurgeListingsCache;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Takes an entry out of the curated list (#81). The others keep their positions (P10): a gap
 * is harmless, the next reorder numbers the list 1..n again.
 *
 * After the commit the listings are purged, the curated page with them.
 */
final class RemoveCuratedListEntryHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CuratedListEntryRepository $entries,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(RemoveCuratedListEntry $command): void
    {
        $this->entries->remove($this->entries->get($command->id));

        $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);
    }
}
