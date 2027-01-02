<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\EmailTemplateCode;
use App\Portal\ValueObject\PackagePrice;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * One deal with what its renewal notice needs, its template included, in one statement. Null for an unknown id, a
 * non-UUID included, and for a deal without a contract end. Whether the contract is due is `RenewalsQuery`'s to say.
 *
 * The price is the newest one a notice of the deal named, this term's first, so that sending again offers what was sent;
 * without a notice it is the deal's (D-086: a roll never changes the deal's price), or the regular one when the deal has
 * the founding price of its package, which holds for the first year only (D-094).
 */
final class RenewalNoticeDraftQuery
{
    private const string SQL = <<<'SQL'
        SELECT d.id, d.contract_start_on, d.contract_end_on, c.name AS location_name, COALESCE(v.name, c.name) AS venue_name,
               t.subject, t.body_markdown,
               d.package, d.amount_rappen AS deal_rappen, (
                   SELECT r.next_amount_rappen
                   FROM crm_renewals r
                   WHERE r.deal_id = d.id AND r.contract_end_on <= d.contract_end_on AND r.next_amount_rappen IS NOT NULL
                   ORDER BY r.contract_end_on DESC
                   LIMIT 1
               ) AS notice_rappen,
               COALESCE((
                   SELECT json_agg(json_build_object('id', p.id, 'first_name', p.first_name, 'last_name', p.last_name, 'email', p.email)
                                   ORDER BY lower(p.last_name), lower(coalesce(p.first_name, '')), p.id)
                   FROM crm_contacts p
                   WHERE p.company_id = d.company_id AND p.email IS NOT NULL
               ), '[]') AS contacts
        FROM crm_deals d
        JOIN crm_companies c ON c.id = d.company_id
        JOIN crm_email_templates t ON t.code = :template
        LEFT JOIN venues v ON v.id = d.venue_id
        WHERE d.id = :id AND d.contract_end_on IS NOT NULL
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function forDeal(string $dealId): ?RenewalNoticeDraft
    {
        if (!Uuid::isValid($dealId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::SQL, ['id' => $dealId, 'template' => EmailTemplateCode::RenewalNotice->value]);
        if (false === $row) {
            return null;
        }
        /** @var list<array{id: string, first_name: string|null, last_name: string, email: string}> $contacts */
        $contacts = json_decode((string) $row['contacts'], true, flags: \JSON_THROW_ON_ERROR);

        return new RenewalNoticeDraft(
            (string) $row['id'],
            (string) $row['location_name'],
            (string) $row['venue_name'],
            null === $row['contract_start_on'] ? null : new \DateTimeImmutable((string) $row['contract_start_on']),
            new \DateTimeImmutable((string) $row['contract_end_on']),
            self::price($row),
            array_map(static fn (array $contact): CompanyRecordContact => new CompanyRecordContact(
                $contact['id'],
                $contact['first_name'],
                $contact['last_name'],
                null,
                $contact['email'],
            ), $contacts),
            (string) $row['subject'],
            (string) $row['body_markdown'],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function price(array $row): ?int
    {
        if (null !== $row['notice_rappen']) {
            return (int) $row['notice_rappen'];
        }
        if (null === $row['deal_rappen']) {
            return null;
        }
        $rappen = (int) $row['deal_rappen'];
        $package = null === $row['package'] ? null : Package::from((string) $row['package']);

        return null !== $package && PackagePrice::isFounding($package, $rappen) ? PackagePrice::regular($package) : $rappen;
    }
}
