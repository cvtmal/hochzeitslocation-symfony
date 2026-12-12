<?php

declare(strict_types=1);

namespace App\Venues\Console;

use App\Venues\Command\RelocateVenue;
use App\Venues\ReadModel\VenuePlaceGaps;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Names the published venues whose place the region rules (#60) cannot work with: no town, no coordinates, or
 * coordinates outside their canton. The lists alone never fail the command; they are for staff to work through
 * in the CMS card "Adresse & Lage".
 *
 * `--fill` gives every published venue that has a town and no coordinates the town centre, as the card's
 * "Ortsmitte übernehmen" does, and the venue's regions follow. A fill is a CMS save: it is audited as
 * `console` and sets `cms_edited_at`, so a later folder import skips that venue. One dispatch per venue, so a
 * failure costs one venue, prints `#<number>: <reason>` and makes the exit code 1.
 */
#[AsCommand(name: 'app:venues:report-place-gaps', description: 'List the published venues without a town, without coordinates or with coordinates outside their canton')]
final class ReportPlaceGapsCommand
{
    public function __construct(
        private readonly VenuePlaceGaps $gaps,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Set the town centre as the coordinates of every published venue that has a town and no coordinates')]
        bool $fill = false,
    ): int {
        $withoutTown = $this->gaps->withoutTown();
        $io->writeln(\sprintf('Published venues without a town: %d', \count($withoutTown)));
        foreach ($withoutTown as $venue) {
            $io->writeln(\sprintf('  #%d %s', $venue->number, $venue->name));
        }

        $withoutCoordinates = $this->gaps->withoutCoordinates();
        $io->writeln(\sprintf('Published venues without coordinates: %d', \count($withoutCoordinates)));
        foreach ($withoutCoordinates as $venue) {
            $io->writeln(\sprintf('  #%d %s (%s)', $venue->number, $venue->name, $venue->town ?? 'no town'));
        }

        $outsideCanton = $this->gaps->outsideCanton();
        $io->writeln(\sprintf('Published venues with coordinates outside their canton: %d', \count($outsideCanton)));
        foreach ($outsideCanton as $venue) {
            $io->writeln(null === $venue->nearestTown
                ? \sprintf('  #%d %s: canton %s, no town within 20 km', $venue->number, $venue->name, $venue->cantonCode)
                : \sprintf('  #%d %s: canton %s, nearest town %s (%s), %.1f km', $venue->number, $venue->name, $venue->cantonCode, $venue->nearestTown, $venue->nearestCantonCode, $venue->distanceKm));
        }

        if (!$fill) {
            return Command::SUCCESS;
        }

        $filled = 0;
        $notFillable = 0;
        $failed = 0;
        foreach ($withoutCoordinates as $row) {
            if (null === $row->town) {
                ++$notFillable;

                continue;
            }

            try {
                $this->commandBus->dispatch(new RelocateVenue(
                    $row->number,
                    $row->loadedAt,
                    ['lat', 'lng'],
                    $row->town,
                    $row->cantonCode,
                    $row->street,
                    null,
                    null,
                    $row->stationKm,
                    $row->stationName,
                    $row->highwayKm,
                    $row->highwayName,
                    $row->airportKm,
                    $row->airportName,
                    [],
                    useTownCentre: true,
                ));
                ++$filled;
            } catch (HandlerFailedException $failure) {
                ++$failed;
                $io->writeln(\sprintf('  #%d: %s', $row->number, self::reason($failure)));
            }
        }

        $io->writeln(\sprintf('Filled from the town centre: %d. Not fillable (no town): %d. Failed: %d.', $filled, $notFillable, $failed));

        return 0 === $failed ? Command::SUCCESS : Command::FAILURE;
    }

    private static function reason(HandlerFailedException $failure): string
    {
        return (array_values($failure->getWrappedExceptions())[0] ?? $failure)->getMessage();
    }
}
