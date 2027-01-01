<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceStatus;
use App\Billing\ValueObject\InvoiceTotals;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * One invoice: a statement for it and the link of its Location, and one for its lines.
 */
final class InvoiceRecordQuery
{
    private const string INVOICE = 'SELECT i.*, c.reference AS customer_reference, EXTRACT(EPOCH FROM i.updated_at)::bigint AS loaded_at, '
        .InvoiceListQuery::OWED.' AS owed_rappen, '.InvoiceListQuery::OVERDUE.' AS overdue'
        .' FROM billing_invoices i LEFT JOIN billing_customers c ON c.company_id = i.company_id WHERE i.id = :id';

    private const string LINES = 'SELECT text, quantity, unit_price_rappen, vat_basis_points FROM billing_invoice_lines'
        .' WHERE invoice_id = :id ORDER BY position';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function find(string $id): ?InvoiceRecord
    {
        $row = Uuid::isValid($id) ? $this->connection->fetchAssociative(self::INVOICE, ['id' => $id]) : false;
        if (false === $row) {
            return null;
        }

        return new InvoiceRecord(
            id: (string) $row['id'],
            companyId: (string) $row['company_id'],
            dealId: self::text($row['deal_id']),
            status: InvoiceStatus::from((string) $row['state']),
            overdue: (bool) $row['overdue'],
            number: self::text($row['number']),
            reference: self::text($row['reference']),
            title: (string) $row['title'],
            customer: new CustomerDetails(
                (string) $row['customer_name'],
                (string) $row['customer_street'],
                (string) $row['customer_postcode'],
                (string) $row['customer_city'],
                self::text($row['customer_email']),
            ),
            customerReference: self::text($row['customer_reference']),
            issuedOn: new \DateTimeImmutable((string) $row['issued_on']),
            dueOn: new \DateTimeImmutable((string) $row['due_on']),
            totals: new InvoiceTotals((int) $row['net_rappen'], (int) $row['vat_rappen'], (int) $row['total_rappen']),
            paidRappen: (int) $row['paid_rappen'],
            openRappen: null === $row['owed_rappen'] ? null : (int) $row['owed_rappen'],
            lastPaidOn: self::date($row['last_paid_on']),
            sentAt: self::date($row['sent_at']),
            sentTo: self::text($row['sent_to']),
            refreshedAt: self::date($row['refreshed_at']),
            loadedAt: (string) $row['loaded_at'],
            lines: $this->lines($id),
        );
    }

    /**
     * @return list<InvoiceLineInput>
     */
    private function lines(string $id): array
    {
        return array_map(
            static fn (array $row): InvoiceLineInput => new InvoiceLineInput(
                (string) $row['text'],
                (int) $row['quantity'],
                (int) $row['unit_price_rappen'],
                (int) $row['vat_basis_points'],
            ),
            $this->connection->fetchAllAssociative(self::LINES, ['id' => $id]),
        );
    }

    private static function text(mixed $value): ?string
    {
        return null === $value ? null : (string) $value;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return null === $value ? null : new \DateTimeImmutable((string) $value);
    }
}
