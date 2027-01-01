<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\Entity\Deal;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\VenueFactory;
use App\Venues\ValueObject\Package;

use function Zenstruck\Foundry\lazy;

/**
 * A won Premium deal with a term, on the Eintrag of its Location, which carries the package.
 */
trait BuildsContracts
{
    /**
     * @param array<string, mixed> $with
     * @param array<string, mixed> $location
     */
    private function contract(?string $start, ?string $end, array $with = [], string $stage = 'won', Package $onVenue = Package::Premium, bool $granted = false, array $location = []): Deal
    {
        $venue = VenueFactory::new()->withoutLocation(null);
        $venue = ($granted ? $venue->grantedPackage($onVenue) : $venue->package($onVenue))->create();

        return DealFactory::new()->inStage($stage)->create([
            'company' => CompanyFactory::new()->withVenue($venue)->create($location),
            'venue' => $venue,
            'package' => Package::Premium,
            'owner' => lazy(static fn () => AdminUserFactory::createOne()),
            'contractStartOn' => null === $start ? null : new \DateTimeImmutable($start),
            'contractEndOn' => null === $end ? null : new \DateTimeImmutable($end),
            ...$with,
        ]);
    }

    /**
     * @return list<?string>
     */
    private function termOf(Deal $deal): array
    {
        $row = $this->connection->fetchNumeric('SELECT contract_start_on, contract_end_on FROM crm_deals WHERE id = ?', [$deal->id()]);
        self::assertIsArray($row);

        return $row;
    }
}
