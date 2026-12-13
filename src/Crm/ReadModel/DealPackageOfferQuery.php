<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Whether a deal has something to offer its venue (D20), read live with no stored flag: won, a venue set, the venue
 * still the Location's Eintrag, the deal sold a package and the venue has another one. A venue that has the deal's
 * package offers nothing; a later change by the CMS offers it again. One statement; no offer for an unknown or
 * malformed id.
 */
final class DealPackageOfferQuery
{
    private const string SQL = <<<'SQL'
        SELECT v.id AS venue_id, v.name AS venue_name, v.package AS current_package, d.package AS offered_package
        FROM crm_deals d
        JOIN crm_deal_stages s ON s.code = d.stage_code
        JOIN venues v ON v.id = d.venue_id
        JOIN crm_companies lc ON lc.id = d.company_id AND lc.venue_id = d.venue_id
        WHERE d.id = :id AND s.is_won AND d.package IS NOT NULL AND v.package <> d.package
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function forDeal(string $dealId): ?PackageOffer
    {
        if (!Uuid::isValid($dealId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::SQL, ['id' => $dealId]);

        return false === $row ? null : new PackageOffer(
            $dealId,
            (string) $row['venue_id'],
            (string) $row['venue_name'],
            Package::from((string) $row['current_package']),
            Package::from((string) $row['offered_package']),
        );
    }
}
