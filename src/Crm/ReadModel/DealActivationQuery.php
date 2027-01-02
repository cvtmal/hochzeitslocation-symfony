<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Which won deals wait for their activation (S39), read live with no stored flag. A deal waits when it is won, sold a
 * package, its venue is still the Location's Eintrag, that Eintrag has another package or the same one only as a granted
 * one, and the deal has no end of a term.
 *
 * A deal with an end never waits: it was activated, or its term was typed before the activation existed (R-127), or it is
 * a renewal. What its Eintrag has is then a matter of the CMS card «Paket». `ActivateDealPackageHandler` checks the same
 * rule on the locked rows.
 */
final class DealActivationQuery
{
    private const string WAITS = 's.is_won AND d.package IS NOT NULL AND d.contract_end_on IS NULL AND (v.package <> d.package OR v.package_granted)';

    private const string HEAD = 'SELECT d.id, d.name, c.name AS company_name, s.is_won, COALESCE('.self::WAITS.', false) AS waiting, d.package AS sold,
               v.name AS venue_name, v.package AS current_package, COALESCE(v.package_granted, false) AS granted,
               d.contract_start_on, d.contract_end_on, d.closed_at
        FROM crm_deals d
        JOIN crm_deal_stages s ON s.code = d.stage_code
        JOIN crm_companies c ON c.id = d.company_id
        LEFT JOIN venues v ON v.id = d.venue_id AND c.venue_id = d.venue_id';

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Any deal, waiting or not; null for an unknown or malformed id.
     */
    public function ofDeal(string $dealId): ?DealActivation
    {
        if (!Uuid::isValid($dealId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::HEAD.' WHERE d.id = :id', ['id' => $dealId]);

        return false === $row ? null : self::view($row);
    }

    /**
     * @return list<DealActivation> the oldest win first
     */
    public function waiting(): array
    {
        return array_map(self::view(...), $this->connection->fetchAllAssociative(self::HEAD.' WHERE '.self::WAITS.' ORDER BY d.closed_at, d.id'));
    }

    /**
     * @param list<int> $venueNumbers
     *
     * @return array<int, Package> the sold package by venue number, of the newest win; only venues with a waiting deal
     */
    public function waitingPackages(array $venueNumbers): array
    {
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT v.number, d.package
            FROM crm_deals d
            JOIN crm_deal_stages s ON s.code = d.stage_code
            JOIN crm_companies c ON c.id = d.company_id
            JOIN venues v ON v.id = d.venue_id AND c.venue_id = d.venue_id
            WHERE v.number IN (:numbers) AND '.self::WAITS.' ORDER BY d.closed_at, d.id',
            ['numbers' => $venueNumbers],
            ['numbers' => ArrayParameterType::INTEGER],
        );

        return array_map(static fn (mixed $package): Package => Package::from((string) $package), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function view(array $row): DealActivation
    {
        return new DealActivation(
            (string) $row['id'],
            (string) $row['name'],
            (string) $row['company_name'],
            (bool) $row['is_won'],
            (bool) $row['waiting'],
            null === $row['sold'] ? null : Package::from((string) $row['sold']),
            null === $row['venue_name'] ? null : (string) $row['venue_name'],
            null === $row['current_package'] ? null : Package::from((string) $row['current_package']),
            (bool) $row['granted'],
            null === $row['contract_start_on'] ? null : (string) $row['contract_start_on'],
            null === $row['contract_end_on'] ? null : (string) $row['contract_end_on'],
            null === $row['closed_at'] ? null : new \DateTimeImmutable((string) $row['closed_at']),
        );
    }
}
