<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Shared\Extension\SalesFiguresSource;
use App\Shared\ValueObject\SalesFigures;
use Doctrine\DBAL\Connection;

/**
 * Won deals by the moment they were closed, and the open ones; a deal without an amount counts as 0.
 */
final class SalesFiguresQuery implements SalesFiguresSource
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function figures(\DateTimeImmutable $today): SalesFigures
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT COALESCE(SUM(d.amount_rappen) FILTER (WHERE s.is_won AND d.closed_at >= :year), 0)::bigint AS won_year,
                       COALESCE(SUM(d.amount_rappen) FILTER (WHERE s.is_won AND d.closed_at >= :month), 0)::bigint AS won_month,
                       COALESCE(SUM(d.amount_rappen) FILTER (WHERE NOT s.is_won AND NOT s.is_lost), 0)::bigint AS open,
                       COUNT(*) FILTER (WHERE s.is_won AND d.closed_at >= :year) AS deals_won
                FROM crm_deals d
                JOIN crm_deal_stages s ON s.code = d.stage_code
                SQL,
            [
                'year' => $today->modify('first day of january this year')->setTime(0, 0)->format('Y-m-d H:i:sP'),
                'month' => $today->modify('first day of this month')->setTime(0, 0)->format('Y-m-d H:i:sP'),
            ],
        );

        return new SalesFigures(
            (int) ($row['won_year'] ?? 0),
            (int) ($row['won_month'] ?? 0),
            (int) ($row['open'] ?? 0),
            (int) ($row['deals_won'] ?? 0),
        );
    }
}
