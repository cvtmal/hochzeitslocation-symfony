<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\ContractPeriod;
use App\Crm\ValueObject\OfferConfirmationField;
use App\Crm\ValueObject\TaskDueDate;
use App\Portal\ValueObject\PackagePrice;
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

    /**
     * While the task "Rechnung für Verlängerung" is open, the invoice is the one of the term the venue was told about
     * (S41). The newest notice up to the deal's end counts, not only the one of that end: once the contract has rolled,
     * the deal's end is a year further and the open task still means the notice before.
     */
    private const string RENEWAL = <<<'SQL'
        LEFT JOIN LATERAL (
            SELECT r.contract_end_on, r.next_amount_rappen
            FROM crm_renewals r
            WHERE r.deal_id = d.id AND r.notice_sent_at IS NOT NULL AND r.contract_end_on <= d.contract_end_on
              AND EXISTS (
                  SELECT 1 FROM crm_tasks t WHERE t.deal_id = d.id AND t.kind = 'renewal_invoice' AND t.done_at IS NULL
              )
            ORDER BY r.contract_end_on DESC
            LIMIT 1
        ) renewal ON true
        SQL;

    /** An invoice that went out: the deal's first year is billed (#131). A cancelled one and a draft are not. */
    private const string BILLED = <<<'SQL'
        EXISTS (SELECT 1 FROM billing_invoices i WHERE i.deal_id = d.id AND i.state NOT IN ('draft', 'cancelled')) AS billed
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
                    NULL AS deal_id, NULL AS deal_name, NULL AS package, NULL AS deal_rappen, NULL AS notice_rappen, false AS billed,
                    NULL AS contract_start_on, NULL AS contract_end_on, NULL AS renewal_end_on, NULL AS confirmation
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
                    d.id AS deal_id, d.name AS deal_name, d.package, d.amount_rappen AS deal_rappen, renewal.next_amount_rappen AS notice_rappen,
                    '.self::BILLED.',
                    d.contract_start_on, d.contract_end_on, renewal.contract_end_on AS renewal_end_on, offer.confirmation
             FROM crm_deals d
             JOIN crm_companies c ON c.id = d.company_id '.self::VENUE.' '.self::OFFER.' '.self::RENEWAL.'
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
        [$start, $end] = self::term($row);
        $package = null === $row['package'] ? null : Package::from((string) $row['package']);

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
            $package,
            self::price($row, $package),
            $start,
            $end,
            self::text($answers[OfferConfirmationField::InvoiceCompany->value] ?? null),
            self::text($answers[OfferConfirmationField::InvoiceStreet->value] ?? null),
            self::text($answers[OfferConfirmationField::InvoicePostcode->value] ?? null),
            self::text($answers[OfferConfirmationField::InvoiceTown->value] ?? null),
            self::text($answers[OfferConfirmationField::InvoiceEmail->value] ?? null),
        );
    }

    /**
     * The price of the notice, else the deal's. The founding price is for the first year only, and the deal keeps it, so
     * from the second invoice on the regular one takes its place.
     *
     * @param array<string, mixed> $row
     */
    private static function price(array $row, ?Package $package): ?int
    {
        if (null !== $row['notice_rappen']) {
            return (int) $row['notice_rappen'];
        }
        if (null === $row['deal_rappen']) {
            return null;
        }
        $rappen = (int) $row['deal_rappen'];

        return (bool) $row['billed'] && null !== $package && PackagePrice::isFounding($package, $rappen)
            ? PackagePrice::regular($package)
            : $rappen;
    }

    /**
     * The deal's own term, or the next one while a renewal waits for its invoice and the contract has not rolled yet. It
     * has rolled when its term starts on or after the end the notice named; comparing the two ends would take a term that
     * was corrected after the notice for a rolled one.
     *
     * @param array<string, mixed> $row
     *
     * @return array{?\DateTimeImmutable, ?\DateTimeImmutable}
     */
    private static function term(array $row): array
    {
        $start = TaskDueDate::parse($row['contract_start_on']);
        $end = TaskDueDate::parse($row['contract_end_on']);
        $renewalEnd = TaskDueDate::parse($row['renewal_end_on']);
        if (null === $renewalEnd || null === $end || (null !== $start && $start >= $renewalEnd)) {
            return [$start, $end];
        }
        $next = ContractPeriod::next($start, $end);

        return [$next->start, $next->end];
    }

    /**
     * A blank text counts as missing, so the next source is asked.
     */
    private static function text(mixed $value): ?string
    {
        return null === $value || '' === mb_trim((string) $value) ? null : (string) $value;
    }
}
