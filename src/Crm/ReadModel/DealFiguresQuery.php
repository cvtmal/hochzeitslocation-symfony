<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;

/**
 * The figures of `SalesFiguresQuery` by package: won deals by the moment they were closed, and the open ones. A deal
 * without an amount adds 0 to the sum and one to the count.
 */
final class DealFiguresQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Month and year begin at midnight in the time zone of `$today`.
     *
     * @return list<DealFigures> always three: Premium, Standard, no package
     */
    public function byPackage(\DateTimeImmutable $today): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT d.package,
                       COALESCE(SUM(d.amount_rappen) FILTER (WHERE s.is_won AND d.closed_at >= :month), 0)::bigint AS won_month,
                       COUNT(*) FILTER (WHERE s.is_won AND d.closed_at >= :month) AS won_month_count,
                       COALESCE(SUM(d.amount_rappen) FILTER (WHERE s.is_won AND d.closed_at >= :year), 0)::bigint AS won_year,
                       COUNT(*) FILTER (WHERE s.is_won AND d.closed_at >= :year) AS won_year_count,
                       COALESCE(SUM(d.amount_rappen) FILTER (WHERE NOT s.is_won AND NOT s.is_lost), 0)::bigint AS open,
                       COUNT(*) FILTER (WHERE NOT s.is_won AND NOT s.is_lost) AS open_count
                FROM crm_deals d
                JOIN crm_deal_stages s ON s.code = d.stage_code
                GROUP BY d.package
                SQL,
            [
                'year' => $today->modify('first day of january this year')->setTime(0, 0)->format('Y-m-d H:i:sP'),
                'month' => $today->modify('first day of this month')->setTime(0, 0)->format('Y-m-d H:i:sP'),
            ],
        );

        $byPackage = [];
        foreach ($rows as $row) {
            $byPackage[(string) $row['package']] = $row;
        }

        return array_map(
            static function (?Package $package) use ($byPackage): DealFigures {
                $row = $byPackage[$package->value ?? ''] ?? [];

                return new DealFigures(
                    $package,
                    (int) ($row['won_month'] ?? 0),
                    (int) ($row['won_month_count'] ?? 0),
                    (int) ($row['won_year'] ?? 0),
                    (int) ($row['won_year_count'] ?? 0),
                    (int) ($row['open'] ?? 0),
                    (int) ($row['open_count'] ?? 0),
                );
            },
            [Package::Premium, Package::Standard, null],
        );
    }
}
