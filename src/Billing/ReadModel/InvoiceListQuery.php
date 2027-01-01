<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

use App\Billing\ValueObject\InvoiceStatus;
use App\Billing\ValueObject\InvoiceTab;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Uid\Uuid;

/**
 * The invoice list and the invoices of a deal, newest first. One statement per method.
 */
final class InvoiceListQuery
{
    public const int PER_PAGE = 50;

    /** Derived and never stored: an invoice becomes overdue at midnight in Zurich without anybody writing it. */
    public const string OVERDUE = "(i.state IN ('open', 'partly_paid') AND i.due_on < (now() AT TIME ZONE 'Europe/Zurich')::date)";

    /** What is still owed; a cancelled invoice keeps the amount it had, but nobody owes it. */
    public const string OWED = "CASE WHEN i.state IN ('open', 'partly_paid', 'paid') THEN i.open_rappen END";

    private const string SELECT = 'SELECT i.id, i.number, i.title, i.customer_name, i.issued_on, i.due_on, i.total_rappen, i.state, '
        .self::OWED.' AS owed_rappen, '.self::OVERDUE.' AS overdue FROM billing_invoices i';

    private const string NEWEST_FIRST = ' ORDER BY i.issued_on DESC, i.id DESC';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function counts(): InvoiceCounts
    {
        $counts = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT state, COUNT(*) FROM billing_invoices GROUP BY state') as $state => $count) {
            $counts[(string) $state] = (int) $count;
        }

        return new InvoiceCounts($counts);
    }

    /**
     * One page of a tab. The total comes from `$counts`, which the tabs need anyway.
     */
    public function page(InvoiceTab $tab, int $page, InvoiceCounts $counts): InvoiceListPage
    {
        $total = $counts->of($tab);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        // The URL's page, clamped to what exists: a huge value would overflow the offset into a float.
        $page = min(max(1, $page), $lastPage);

        return new InvoiceListPage(
            $total > 0 ? $this->rows($tab, $page) : [],
            $total,
            $page,
            self::PER_PAGE,
            $lastPage,
        );
    }

    /**
     * Every invoice of a deal, the cancelled ones too.
     *
     * @return list<InvoiceListRow>
     */
    public function ofDeal(string $dealId): array
    {
        if (!Uuid::isValid($dealId)) {
            return [];
        }

        return array_map(self::row(...), $this->connection->fetchAllAssociative(
            self::SELECT.' WHERE i.deal_id = :deal'.self::NEWEST_FIRST,
            ['deal' => $dealId],
        ));
    }

    /**
     * @return list<InvoiceListRow>
     */
    private function rows(InvoiceTab $tab, int $page): array
    {
        return array_map(self::row(...), $this->connection->fetchAllAssociative(
            self::SELECT.' WHERE i.state IN (:states)'.self::NEWEST_FIRST.' LIMIT :limit OFFSET :offset',
            [
                'states' => array_column($tab->statuses(), 'value'),
                'limit' => self::PER_PAGE,
                'offset' => ($page - 1) * self::PER_PAGE,
            ],
            ['states' => ArrayParameterType::STRING, 'limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        ));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function row(array $row): InvoiceListRow
    {
        return new InvoiceListRow(
            (string) $row['id'],
            null === $row['number'] ? null : (string) $row['number'],
            (string) $row['title'],
            (string) $row['customer_name'],
            new \DateTimeImmutable((string) $row['issued_on']),
            new \DateTimeImmutable((string) $row['due_on']),
            (int) $row['total_rappen'],
            null === $row['owed_rappen'] ? null : (int) $row['owed_rappen'],
            InvoiceStatus::from((string) $row['state']),
            (bool) $row['overdue'],
        );
    }
}
