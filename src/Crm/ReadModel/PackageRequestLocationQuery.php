<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\ContactEmail;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Where a package request from the price page belongs (#67 D10): the Location that already knows
 * the address, or the one Eintrag without a Location that answers inquiries under it. Both take
 * the address as typed and normalise it themselves.
 */
final class PackageRequestLocationQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * The oldest Location that has the address itself or on one of its contacts. An address may sit
     * on several Locations (it is unique per Location only), so the oldest one decides.
     */
    public function companyIdByEmail(string $email): ?string
    {
        return $this->oldestByEmail($email, false);
    }

    /**
     * The same among the Locations without an Eintrag: a prospect typed in by hand, whose Eintrag the person now makes.
     */
    public function unlinkedCompanyIdByEmail(string $email): ?string
    {
        return $this->oldestByEmail($email, true);
    }

    private function oldestByEmail(string $email, bool $unlinkedOnly): ?string
    {
        $email = ContactEmail::normalise($email);
        if (null === $email) {
            return null;
        }

        // crm_contacts.email is lower-case by its CHECK; crm_companies.email only by the entity.
        $companyId = $this->connection->fetchOne(<<<'SQL'
            SELECT c.id
            FROM crm_companies c
            WHERE (lower(c.email) = :email
               OR EXISTS (SELECT 1 FROM crm_contacts k WHERE k.company_id = c.id AND k.email = :email))
              AND (c.venue_id IS NULL OR NOT :unlinked)
            ORDER BY c.created_at, c.id
            LIMIT 1
            SQL, ['email' => $email, 'unlinked' => $unlinkedOnly], ['unlinked' => ParameterType::BOOLEAN]);

        return false === $companyId ? null : (string) $companyId;
    }

    /**
     * The Eintrag to create the Location from: null as soon as two venues share the address
     * (nothing says which one is meant) or the one venue already has a Location. Venues stores the
     * address as typed, so the column is folded here (P1).
     */
    public function unlinkedVenueIdByInquiryEmail(string $email): ?string
    {
        $email = ContactEmail::normalise($email);
        if (null === $email) {
            return null;
        }

        $venueId = $this->connection->fetchOne(<<<'SQL'
            SELECT v.id
            FROM venues v
            WHERE lower(v.inquiry_email) = :email
              AND NOT EXISTS (SELECT 1 FROM crm_companies c WHERE c.venue_id = v.id)
              AND (SELECT count(*) FROM venues o WHERE lower(o.inquiry_email) = :email) = 1
            SQL, ['email' => $email]);

        return false === $venueId ? null : (string) $venueId;
    }
}
