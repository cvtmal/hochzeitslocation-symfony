<?php

declare(strict_types=1);

namespace App\Story;

use App\Geo\Command\ImportTransportPoints;
use App\Venues\Command\RecomputeVenueDistances;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Story;

/**
 * The stations, motorway exits and airports of `data/geo/transport_points.csv` (#85, P-8), then every demo
 * venue's distances computed from them, so the demo shows named distances (the Kriens venue of RegionsStory
 * among them). Idempotent: the import and the computation change nothing on a second load. Loaded last by
 * AppStory, after every story that creates venues.
 */
final class TransportPointsStory extends Story
{
    public const string FILE = 'data/geo/transport_points.csv';

    public function __construct(
        private readonly MessageBusInterface $commandBus,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function build(): void
    {
        $this->commandBus->dispatch(new ImportTransportPoints($this->projectDir.'/'.self::FILE));
        // Last: the handler clears the entity manager, so nothing may follow it.
        $this->commandBus->dispatch(new RecomputeVenueDistances());
    }
}
