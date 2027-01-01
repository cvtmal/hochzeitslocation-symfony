<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

use Doctrine\DBAL\Connection;

/**
 * The invoice figures of the finance page (#114). Only the date part of `$today` counts.
 *
 * - We store only the date of the last payment, so a part payment counts in the month of the last one.
 * - `COALESCE(last_paid_on, issued_on)`: an invoice that was already paid when it was transferred may have no date.
 * - `cancelled` is left out by state, because the billing system may leave an open amount on it.
 */
final class InvoiceFiguresQuery
{
    private const string ZONE = 'Europe/Zurich';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * The month of `$today` and the eleven before it, oldest first, a month without invoices carrying zeros.
     *
     * @return list<InvoiceMonth>
     */
    public function months(\DateTimeImmutable $today): array
    {
        $last = $today->modify('first day of this month');

        // The ::timestamp casts matter: date_trunc() on a DATE returns a timestamp with time zone.
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT to_char(m.month, 'YYYY-MM-DD') AS month, COALESCE(i.invoiced, 0) AS invoiced, COALESCE(p.paid, 0) AS paid,
                       COALESCE(i.open, 0) AS open, COALESCE(i.overdue, 0) AS overdue
                FROM generate_series(CAST(:first AS TIMESTAMP), CAST(:last AS TIMESTAMP), INTERVAL '1 month') AS m(month)
                LEFT JOIN (
                    SELECT date_trunc('month', issued_on::timestamp) AS month, SUM(total_rappen)::bigint AS invoiced,
                           (SUM(open_rappen) FILTER (WHERE state IN ('open', 'partly_paid')))::bigint AS open,
                           (SUM(open_rappen) FILTER (WHERE state IN ('open', 'partly_paid') AND due_on < CAST(:today AS DATE)))::bigint AS overdue
                    FROM billing_invoices WHERE state IN ('open', 'partly_paid', 'paid') GROUP BY 1
                ) i ON i.month = m.month
                LEFT JOIN (
                    SELECT date_trunc('month', COALESCE(last_paid_on, issued_on)::timestamp) AS month, SUM(paid_rappen)::bigint AS paid
                    FROM billing_invoices WHERE state IN ('open', 'partly_paid', 'paid') GROUP BY 1
                ) p ON p.month = m.month
                ORDER BY m.month
                SQL,
            [
                'first' => $last->modify('-11 months')->format('Y-m-d'),
                'last' => $last->format('Y-m-d'),
                'today' => $today->format('Y-m-d'),
            ],
        );

        return array_map(static fn (array $row): InvoiceMonth => new InvoiceMonth(
            self::day((string) $row['month']),
            (int) $row['invoiced'],
            (int) $row['paid'],
            (int) $row['open'],
            (int) $row['overdue'],
        ), $rows);
    }

    public function outstanding(\DateTimeImmutable $today): Outstanding
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT COALESCE(SUM(open_rappen), 0)::bigint AS open_rappen, COUNT(*) AS open_count,
                       COALESCE(SUM(open_rappen) FILTER (WHERE due_on < CAST(:today AS DATE)), 0)::bigint AS overdue_rappen,
                       COUNT(*) FILTER (WHERE due_on < CAST(:today AS DATE)) AS overdue_count
                FROM billing_invoices WHERE state IN ('open', 'partly_paid')
                SQL,
            ['today' => $today->format('Y-m-d')],
        );

        return new Outstanding(
            (int) ($row['open_rappen'] ?? 0),
            (int) ($row['open_count'] ?? 0),
            (int) ($row['overdue_rappen'] ?? 0),
            (int) ($row['overdue_count'] ?? 0),
        );
    }

    private static function day(string $day): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, new \DateTimeZone(self::ZONE));
        \assert(false !== $date);

        return $date;
    }
}
