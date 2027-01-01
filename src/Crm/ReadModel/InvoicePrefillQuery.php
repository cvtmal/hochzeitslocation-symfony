<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\OfferConfirmationField;
use App\Crm\ValueObject\TaskDueDate;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * The customer of a new invoice in one statement, from a Location or from a deal (#113). It is a query of its own
 * because the record pages have a ceiling of statements and need none of this.
 */
final class InvoicePrefillQuery
{
    private const string CUSTOMER = <<<'SQL'
        c.id AS company_id, c.name, c.legal_name, c.address, c.email,
        (
            SELECT p.email
            FROM crm_contacts p
            WHERE p.company_id = c.id AND p.email IS NOT NULL
            ORDER BY lower(p.last_name), lower(coalesce(p.first_name, '')), p.id
            LIMIT 1
        ) AS contact_email,
        v.legal_name AS venue_legal_name, v.billing_address AS venue_billing_address, v.street AS venue_street,
        v.zip AS venue_zip, tw.name AS venue_town
        SQL;

    private const string VENUE = <<<'SQL'
        LEFT JOIN venues v ON v.id = c.venue_id
        LEFT JOIN towns tw ON tw.id = v.town_id
        SQL;

    /** A confirmed offer that was replaced later still counts, and a newer one that is open does not hide it (S39). */
    private const string OFFER = <<<'SQL'
        LEFT JOIN LATERAL (
            SELECT o.confirmation
            FROM crm_deal_offers o
            WHERE o.deal_id = d.id AND o.confirmed_at IS NOT NULL
            ORDER BY o.confirmed_at DESC, o.id DESC
            LIMIT 1
        ) offer ON true
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Null for an unknown or malformed id, so no 22P02 reaches a 500.
     */
    public function company(string $companyId): ?InvoicePrefillFacts
    {
        return $this->facts(
            'SELECT '.self::CUSTOMER.',
                    NULL AS deal_id, NULL AS deal_name, NULL AS package, NULL AS amount_rappen,
                    NULL AS contract_start_on, NULL AS contract_end_on, NULL AS confirmation
             FROM crm_companies c '.self::VENUE.'
             WHERE c.id = :id',
            $companyId,
        );
    }

    /**
     * Null for an unknown or malformed id, so no 22P02 reaches a 500.
     */
    public function deal(string $dealId): ?InvoicePrefillFacts
    {
        return $this->facts(
            'SELECT '.self::CUSTOMER.',
                    d.id AS deal_id, d.name AS deal_name, d.package, d.amount_rappen, d.contract_start_on, d.contract_end_on,
                    offer.confirmation
             FROM crm_deals d
             JOIN crm_companies c ON c.id = d.company_id '.self::VENUE.' '.self::OFFER.'
             WHERE d.id = :id',
            $dealId,
        );
    }

    private function facts(string $sql, string $id): ?InvoicePrefillFacts
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative($sql, ['id' => $id]);
        if (false === $row) {
            return null;
        }
        $answers = null === $row['confirmation'] ? [] : (array) json_decode((string) $row['confirmation'], true, flags: \JSON_THROW_ON_ERROR);

        return new InvoicePrefillFacts(
            (string) $row['company_id'],
            (string) $row['name'],
            self::text($row['legal_name']),
            self::text($row['address']),
            self::text($row['email']),
            self::text($row['contact_email']),
            self::text($row['venue_legal_name']),
            self::text($row['venue_billing_address']),
            self::text($row['venue_street']),
            self::text($row['venue_zip']),
            self::text($row['venue_town']),
            self::text($row['deal_id']),
            self::text($row['deal_name']),
            null === $row['package'] ? null : Package::from((string) $row['package']),
            null === $row['amount_rappen'] ? null : (int) $row['amount_rappen'],
            TaskDueDate::parse($row['contract_start_on']),
            TaskDueDate::parse($row['contract_end_on']),
            self::text($answers[OfferConfirmationField::InvoiceCompany->value] ?? null),
            self::text($answers[OfferConfirmationField::InvoiceStreet->value] ?? null),
            self::text($answers[OfferConfirmationField::InvoicePostcode->value] ?? null),
            self::text($answers[OfferConfirmationField::InvoiceTown->value] ?? null),
            self::text($answers[OfferConfirmationField::InvoiceEmail->value] ?? null),
        );
    }

    /**
     * A blank text counts as missing, so the next source is asked.
     */
    private static function text(mixed $value): ?string
    {
        return null === $value || '' === mb_trim((string) $value) ? null : (string) $value;
    }
}
