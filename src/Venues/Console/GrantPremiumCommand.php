<?php

declare(strict_types=1);

namespace App\Venues\Console;

use App\Venues\Command\GrantVenuePackage;
use App\Venues\Command\PurgeListingsCache;
use App\Venues\Command\RevokeGrantedPackage;
use App\Venues\ReadModel\CompleteVenue;
use App\Venues\ReadModel\CompleteVenuesQuery;
use App\Venues\ValueObject\Package;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Issue #23: gives every completely filled venue (`CompleteVenuesQuery`) Premium as a granted package, and takes
 * it back with `--revoke`. A bought package is never touched, in either direction. Run by hand; it is no deploy
 * step.
 *
 * - A venue that needs no change gets no command: every dispatched command leaves an audit row, even one that
 *   changes nothing. So a second run writes nothing. The handlers check again under the row lock.
 * - `--revoke` reads the same selection, so it reaches a granted venue only while it is still published with a
 *   photo; the card «Paket» takes back any other one.
 * - The listings are purged once after a run that changed a venue. That empties this process's cache store only:
 *   a run against production goes through `bin/prod-import grant-dry | grant | grant-revoke`, which purges the
 *   server after a real run.
 * - Prints counts and venue numbers.
 */
#[AsCommand(name: 'app:venues:grant-premium', description: 'Grant Premium to every completely filled venue, or revoke it')]
final class GrantPremiumCommand
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
        private readonly CompleteVenuesQuery $venues,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Say what would change, write nothing')]
        bool $dryRun = false,
        #[Option('Take the granted packages back: the venues are Gratis again')]
        bool $revoke = false,
    ): int {
        $venues = $this->venues->all();
        $bought = self::numbers($venues, static fn (CompleteVenue $venue): bool => $venue->hasBoughtPackage());
        $due = self::numbers($venues, $revoke
            ? static fn (CompleteVenue $venue): bool => $venue->packageGranted
            : static fn (CompleteVenue $venue): bool => !$venue->hasBoughtPackage() && !($venue->packageGranted && Package::Premium === $venue->package));

        $changed = [];
        foreach ($due as $number) {
            if ($dryRun || $this->change($revoke ? new RevokeGrantedPackage($number) : new GrantVenuePackage($number, Package::Premium))) {
                $changed[] = $number;
            }
        }
        if (!$dryRun && [] !== $changed) {
            $this->commandBus->dispatch(new PurgeListingsCache());
        }

        $io->writeln(\sprintf(
            '%sMatched: %d. %s: %d, skipped as paid: %d.',
            $dryRun ? 'Dry run: ' : '',
            \count($venues),
            $revoke ? 'Revoked' : 'Granted',
            \count($changed),
            \count($bought),
        ));
        foreach ([$revoke ? 'Revoked' : 'Granted' => $changed, 'Skipped as paid' => $bought] as $label => $numbers) {
            if ([] !== $numbers) {
                $io->writeln($label.': '.implode(', ', $numbers));
            }
        }

        return Command::SUCCESS;
    }

    private function change(GrantVenuePackage|RevokeGrantedPackage $command): bool
    {
        return true === $this->commandBus->dispatch($command)->last(HandledStamp::class)?->getResult();
    }

    /**
     * @param list<CompleteVenue>           $venues
     * @param \Closure(CompleteVenue): bool $filter
     *
     * @return list<int>
     */
    private static function numbers(array $venues, \Closure $filter): array
    {
        return array_map(static fn (CompleteVenue $venue): int => $venue->number, array_values(array_filter($venues, $filter)));
    }
}
