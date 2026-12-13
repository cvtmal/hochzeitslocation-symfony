<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\Command\ReorderCuratedList;
use App\Cms\Exception\CuratedListStale;
use App\Cms\Repository\CuratedListEntryRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PurgeListingsCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Numbers the curated list (#81) 1..n in the order sent. The ids must be exactly the list's.
 * uk_curated_list_entries_position is not deferrable and the column is SMALLINT > 0, so the
 * rows that move go out of the way first (POSITION_OFFSET), flush, then take their places and
 * flush again: the two steps of Venues\Positions::renumber(), which is typed to a venue's rows.
 * Rows already in place keep their position and updated_at; a list in place changes nothing
 * and purges nothing. A gap left by a removal counts as out of place, so it closes here.
 *
 * After the commit the listings are purged, the curated page with them.
 */
final class ReorderCuratedListHandler implements CommandHandlerInterface
{
    private const int POSITION_OFFSET = 10000;

    public function __construct(
        private readonly CuratedListEntryRepository $entries,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(ReorderCuratedList $command): void
    {
        $byId = [];
        foreach ($this->entries->allInOrder() as $entry) {
            $byId[$entry->id()] = $entry;
        }
        $current = array_keys($byId);
        $wanted = $command->entryIds;
        sort($current);
        sort($wanted);
        if ($current !== $wanted) {
            throw CuratedListStale::forReorder();
        }

        $moving = [];
        foreach ($command->entryIds as $index => $id) {
            if ($byId[$id]->position() !== $index + 1) {
                $moving[$index] = $byId[$id];
            }
        }
        if ([] === $moving) {
            return;
        }

        foreach ($moving as $index => $entry) {
            $entry->moveTo(self::POSITION_OFFSET + $index + 1);
        }
        $this->em->flush();
        foreach ($moving as $index => $entry) {
            $entry->moveTo($index + 1);
        }
        $this->em->flush();

        $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);
    }
}
