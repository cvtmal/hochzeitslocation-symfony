<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geo;

use App\Geo\Command\ImportTowns;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Makes sure app_test holds the real towns CSV, so the Geo read models are tested against
 * every real competitor. `make db-test` loads it too; the first class of a run imports it
 * again (idempotent) for a run without that target, the others skip it. A test that changes
 * towns rolls back. Use in a KernelTestCase.
 */
trait ImportsTownDataset
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (TownDatasetState::$imported) {
            return;
        }

        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new ImportTowns(\dirname(__DIR__, 3).'/data/geo/towns.csv'));
        TownDatasetState::$imported = true;

        self::ensureKernelShutdown();
    }
}
