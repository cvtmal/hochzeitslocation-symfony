<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\EmailTemplateCode;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * One deal with what an offer needs, its template included, in one statement. Null for an unknown id, a non-UUID
 * included, so no 22P02 reaches a 500.
 */
final class DealOfferDraftQuery
{
    private const string SQL = <<<'SQL'
        SELECT d.id, s.is_lost, d.package, d.amount_rappen, c.name AS location_name, COALESCE(v.name, c.name) AS venue_name,
               t.subject, t.body_markdown,
               COALESCE((
                   SELECT json_agg(json_build_object('id', p.id, 'first_name', p.first_name, 'last_name', p.last_name, 'email', p.email)
                                   ORDER BY lower(p.last_name), lower(coalesce(p.first_name, '')), p.id)
                   FROM crm_contacts p
                   WHERE p.company_id = d.company_id AND p.email IS NOT NULL
               ), '[]') AS contacts
        FROM crm_deals d
        JOIN crm_deal_stages s ON s.code = d.stage_code
        JOIN crm_companies c ON c.id = d.company_id
        JOIN crm_email_templates t ON t.code = :template
        LEFT JOIN venues v ON v.id = d.venue_id
        WHERE d.id = :id
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function forDeal(string $dealId): ?DealOfferDraft
    {
        if (!Uuid::isValid($dealId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::SQL, ['id' => $dealId, 'template' => EmailTemplateCode::Offer->value]);
        if (false === $row) {
            return null;
        }
        /** @var list<array{id: string, first_name: string|null, last_name: string, email: string}> $contacts */
        $contacts = json_decode((string) $row['contacts'], true, flags: \JSON_THROW_ON_ERROR);

        return new DealOfferDraft(
            (string) $row['id'],
            (bool) $row['is_lost'],
            null === $row['package'] ? null : Package::from((string) $row['package']),
            null === $row['amount_rappen'] ? null : (int) $row['amount_rappen'],
            (string) $row['location_name'],
            (string) $row['venue_name'],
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
}
