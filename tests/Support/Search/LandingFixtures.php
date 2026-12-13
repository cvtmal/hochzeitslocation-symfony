<?php

declare(strict_types=1);

namespace App\Tests\Support\Search;

use App\Factory\VenueFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Entity\Canton as CantonRow;
use App\Geo\Entity\Town;
use App\Geo\ValueObject\Canton;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;

use function Zenstruck\Foundry\Persistence\flush_after;
use function Zenstruck\Foundry\Persistence\repository;
use function Zenstruck\Foundry\Persistence\save;

/**
 * Published venues in common shapes: in a canton without a town, in a town, with a kind (#59).
 * Needs the imported towns for inTown(). Born with #17's landing pages; since #66 a plain fixture
 * (a region page also needs the venue's regions, AssignVenueRegions through the bus).
 */
trait LandingFixtures
{
    /**
     * Venues in the canton without a town.
     *
     * @return list<Venue>
     */
    private function inCanton(Canton $canton, int $count, VenueStatus $status = VenueStatus::Published): array
    {
        $row = repository(CantonRow::class)->find($canton->value);
        \assert($row instanceof CantonRow);

        $venues = [];
        for ($i = 0; $i < $count; ++$i) {
            $venue = VenueFactory::new()->withoutLocation($row)->create(['status' => $status]);
            VenueTranslationFactory::createOne(['venue' => $venue]);
            $venues[] = $venue;
        }

        return $venues;
    }

    /**
     * @return list<Venue>
     */
    private function inTown(string $town, int $count): array
    {
        $venues = [];
        for ($i = 0; $i < $count; ++$i) {
            $venue = VenueFactory::createOne(['town' => $this->town($town)]);
            VenueTranslationFactory::createOne(['venue' => $venue]);
            $venues[] = $venue;
        }

        return $venues;
    }

    /**
     * The kind a kind page counts (#59): the venue's Haupt-Art when it has none yet, else one
     * more weitere Art (a `kind` term), as a venue holds them.
     *
     * @param list<Venue> $venues
     *
     * @return list<Venue>
     */
    private function withKind(array $venues, VenueKind $kind): array
    {
        flush_after(static function () use ($venues, $kind): void {
            foreach ($venues as $venue) {
                if (null === $venue->mainKind()) {
                    $venue->changeMainKind($kind);
                    save($venue);
                } elseif ($kind !== $venue->mainKind()) {
                    VenueTermFactory::new()->term(TermGroup::Kind, $kind->value)->create(['venue' => $venue]);
                }
            }
        });

        return $venues;
    }

    private function town(string $name): Town
    {
        $town = repository(Town::class)->findOneBy(['name' => $name]);
        \assert($town instanceof Town);

        return $town;
    }
}
