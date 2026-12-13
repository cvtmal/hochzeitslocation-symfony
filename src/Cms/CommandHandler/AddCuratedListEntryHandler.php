<?php

declare(strict_types=1);

namespace App\Cms\CommandHandler;

use App\Cms\Command\AddCuratedListEntry;
use App\Cms\Entity\CuratedListEntry;
use App\Cms\Exception\ContentTooLong;
use App\Cms\Exception\CuratedVenueNotFound;
use App\Cms\Exception\VenueAlreadyCurated;
use App\Cms\Repository\CuratedListEntryRepository;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PurgeListingsCache;
use App\Venues\Repository\VenueRepository;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;
use Symfony\Component\Uid\Uuid;

/**
 * Puts a venue at the end of the curated list (#81) and answers the entry's id. A venue is in
 * the list once: the check here gives the clear error, uk_curated_list_entries_venue_id
 * decides under concurrency. Published or not does not matter, staff may prepare an entry
 * before the venue goes online; the public page shows published venues only.
 *
 * After the commit the listings are purged, the curated page with them.
 */
final class AddCuratedListEntryHandler implements CommandHandlerInterface
{
    /** chk_curated_list_entries_text, counted on the trimmed text as the form counts it. */
    public const int MAX_TEXT_LENGTH = 2000;

    public function __construct(
        private readonly CuratedListEntryRepository $entries,
        private readonly VenueRepository $venues,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(AddCuratedListEntry $command): string
    {
        $text = trim($command->text);
        ContentTooLong::check($text, 'text', 'de', self::MAX_TEXT_LENGTH);

        $venue = Uuid::isValid($command->venueId) ? $this->venues->find($command->venueId) : null;
        if (null === $venue) {
            throw CuratedVenueNotFound::forId($command->venueId);
        }
        if ($this->entries->hasVenue($venue->id())) {
            throw VenueAlreadyCurated::forVenue($venue->number());
        }

        $entry = new CuratedListEntry($venue, $this->entries->nextPosition(), $text);
        $this->entries->add($entry);

        $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);

        return $entry->id();
    }
}
