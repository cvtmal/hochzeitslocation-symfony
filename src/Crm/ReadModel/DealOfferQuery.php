<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\OfferState;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * The offers sent from a deal, newest first.
 */
final class DealOfferQuery
{
    private const string SQL = <<<'SQL'
        SELECT o.id, o.package, o.amount_rappen, o.recipient_name, o.recipient_email, o.sent_at, o.expires_at,
               u.display_name AS sender_name,
               o.confirmed_at IS NOT NULL AS confirmed, o.replaced_at IS NOT NULL AS replaced, o.expires_at <= :now AS expired
        FROM crm_deal_offers o
        JOIN admin_users u ON u.id = o.sent_by_id
        WHERE o.deal_id = :deal
        ORDER BY o.sent_at DESC, o.id DESC
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<DealOfferRow>
     */
    public function ofDeal(string $dealId, \DateTimeImmutable $now): array
    {
        $rows = $this->connection->fetchAllAssociative(self::SQL, ['deal' => $dealId, 'now' => $now], ['now' => Types::DATETIMETZ_IMMUTABLE]);

        return array_map(static fn (array $row): DealOfferRow => new DealOfferRow(
            (string) $row['id'],
            Package::from((string) $row['package']),
            (int) $row['amount_rappen'],
            (string) $row['recipient_name'],
            (string) $row['recipient_email'],
            (string) $row['sender_name'],
            new \DateTimeImmutable((string) $row['sent_at']),
            new \DateTimeImmutable((string) $row['expires_at']),
            OfferState::of((bool) $row['confirmed'], (bool) $row['replaced'], (bool) $row['expired']),
        ), $rows);
    }
}
