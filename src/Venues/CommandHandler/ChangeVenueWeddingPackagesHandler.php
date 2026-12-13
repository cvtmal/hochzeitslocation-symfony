<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenueWeddingPackages;
use App\Venues\ValueObject\PriceUnit;
use App\Venues\VenueEditing;
use App\Venues\WeddingPackageSet;

/**
 * Replaces the Hochzeitspakete of #70 through WeddingPackageSet, which refuses more than its MAX and a row
 * without a title. An unknown price unit is a programming error (the form offers the enum's cases only).
 * Packages show on the detail page only, so the listings stay cached.
 */
final class ChangeVenueWeddingPackagesHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
        private readonly WeddingPackageSet $packages,
    ) {
    }

    public function __invoke(ChangeVenueWeddingPackages $command): void
    {
        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);

        $rows = [];
        foreach ($command->packages as $package) {
            $unit = PriceUnit::tryFrom($package['priceUnit']);
            if (null === $unit) {
                throw new \InvalidArgumentException(\sprintf('The price unit "%s" is unknown.', $package['priceUnit']));
            }
            $rows[] = [
                'title' => $package['title'],
                'priceRappen' => $package['priceRappen'],
                'priceUnit' => $unit,
                'content' => $package['content'],
                'minGuests' => $package['minGuests'],
            ];
        }
        $this->packages->replace($venue, $rows);

        $this->editing->close($venue, purgeListings: false);
    }
}
