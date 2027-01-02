<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;

/**
 * The deals of an Eintrag that a sign-up may meet (#131).
 */
final class SignupDealQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * The deal that takes the venue's order: the newest open one, whoever started it.
     */
    public function openDealId(string $venueId): ?string
    {
        $id = $this->connection->fetchOne(<<<'SQL'
            SELECT d.id
            FROM crm_deals d
            JOIN crm_deal_stages s ON s.code = d.stage_code
            WHERE d.venue_id = ? AND NOT s.is_won AND NOT s.is_lost
            ORDER BY d.created_at DESC, d.id DESC
            LIMIT 1
            SQL, [$venueId]);

        return false === $id ? null : (string) $id;
    }

    /**
     * @return array{id: string, package: ?Package}|null the deal won last
     */
    public function wonDeal(string $venueId): ?array
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT d.id, d.package
            FROM crm_deals d
            JOIN crm_deal_stages s ON s.code = d.stage_code
            WHERE d.venue_id = ? AND s.is_won
            ORDER BY d.closed_at DESC NULLS LAST, d.id DESC
            LIMIT 1
            SQL, [$venueId]);

        return false === $row ? null : [
            'id' => (string) $row['id'],
            'package' => null === $row['package'] ? null : Package::from((string) $row['package']),
        ];
    }
}
