<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\OfferToken;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * The offer behind a personal link. One null for a malformed, unknown, replaced and expired token and for a lost deal,
 * so that the page cannot tell them apart. A confirmed offer no longer expires: its link keeps saying thank you.
 */
final class PublicOfferQuery
{
    private const string SQL = <<<'SQL'
        SELECT o.id, COALESCE(v.name, c.name) AS venue_name, o.package, o.amount_rappen, o.expires_at,
               o.confirmed_at IS NOT NULL AS confirmed
        FROM crm_deal_offers o
        JOIN crm_deals d ON d.id = o.deal_id
        JOIN crm_deal_stages s ON s.code = d.stage_code
        JOIN crm_companies c ON c.id = d.company_id
        LEFT JOIN venues v ON v.id = d.venue_id
        WHERE o.token = :token AND o.replaced_at IS NULL AND (o.confirmed_at IS NOT NULL OR o.expires_at > :now) AND NOT s.is_lost
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function byToken(string $token, \DateTimeImmutable $now): ?PublicOffer
    {
        if (!OfferToken::isValid($token)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::SQL, ['token' => $token, 'now' => $now], ['now' => Types::DATETIMETZ_IMMUTABLE]);

        return false === $row ? null : new PublicOffer(
            (string) $row['id'],
            (string) $row['venue_name'],
            Package::from((string) $row['package']),
            (int) $row['amount_rappen'],
            new \DateTimeImmutable((string) $row['expires_at']),
            (bool) $row['confirmed'],
        );
    }
}
