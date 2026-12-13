<?php

declare(strict_types=1);

namespace App\Story;

use App\Cms\Command\AddCuratedListEntry;
use App\Cms\Repository\CuratedListEntryRepository;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Story;

/**
 * Three entries of `/die-schoensten-hochzeitslocations` (#81): the first three published demo
 * venues by number, each with a short text, so a fresh `make seed` shows the page with enough
 * entries to be indexable. Idempotent: it adds nothing once the list has an entry.
 */
final class CuratedListStory extends Story
{
    private const array TEXTS = [
        'Hier feierst du mitten im Grünen, mit viel Platz für Apéro, Essen und Tanz.',
        'Eine Location mit Charme, ideal für eine persönliche Feier mit Familie und Freunden.',
        'Gute Küche, schöne Räume und ein Team, das dir den grossen Tag leicht macht.',
    ];

    public function __construct(
        private readonly CuratedListEntryRepository $entries,
        private readonly VenueRepository $venues,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function build(): void
    {
        if ([] !== $this->entries->allInOrder()) {
            return;
        }

        $venues = $this->venues->findBy(['status' => VenueStatus::Published], ['number' => 'ASC'], \count(self::TEXTS));
        foreach ($venues as $index => $venue) {
            $this->commandBus->dispatch(new AddCuratedListEntry($venue->id(), self::TEXTS[$index]));
        }
    }
}
