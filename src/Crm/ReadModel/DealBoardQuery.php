<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\LostReason;
use App\Crm\ValueObject\TaskDue;
use App\Crm\ValueObject\TaskDueDate;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * The board in two statements (D16). Won and lost grow without end, so a column shows at most 100 open or the 20 newest
 * closed cards, and a second statement holds what the heads say: count and sum of the whole filter. `SUM(bigint)` is
 * `numeric` in Postgres, so the cast keeps it an integer (D6). A card's next task, the earliest open one, comes with the
 * cards' statement.
 */
final class DealBoardQuery
{
    public const int OPEN_CAP = 100;
    public const int CLOSED_CAP = 20;

    private const string ZONE = 'Europe/Zurich';

    private const string CARDS = <<<'SQL'
        SELECT ranked.id, ranked.company_name, ranked.stage_code, ranked.package, ranked.amount_rappen, ranked.expected_close_on,
               ranked.closed_at, ranked.lost_reason, ranked.owner_name, ranked.days, n.title AS task_title, n.due_on AS task_due_on
        FROM (
            SELECT d.id, c.name AS company_name, d.stage_code, d.package, d.amount_rappen, d.expected_close_on,
                   d.closed_at, d.lost_reason, u.display_name AS owner_name,
                   CAST(:today AS date) - (d.stage_entered_at AT TIME ZONE 'Europe/Zurich')::date AS days,
                   (s.is_won OR s.is_lost) AS closed,
                   row_number() OVER (
                       PARTITION BY d.stage_code
                       ORDER BY CASE WHEN s.is_won OR s.is_lost THEN d.closed_at END DESC NULLS LAST,
                                d.expected_close_on ASC NULLS LAST, lower(d.name) ASC, d.id ASC
                   ) AS rank
            FROM crm_deals d
            JOIN crm_companies c ON c.id = d.company_id
            JOIN crm_deal_stages s ON s.code = d.stage_code
            LEFT JOIN admin_users u ON u.id = d.owner_id
            %s
        ) ranked
        LEFT JOIN LATERAL (
            SELECT t.title, t.due_on
            FROM crm_tasks t
            WHERE t.deal_id = ranked.id AND t.done_at IS NULL
            ORDER BY t.due_on, lower(t.title), t.id
            LIMIT 1
        ) n ON TRUE
        WHERE ranked.rank <= CASE WHEN ranked.closed THEN %d ELSE %d END
        ORDER BY ranked.rank
        SQL;

    private const string TOTALS = <<<'SQL'
        SELECT d.stage_code, COUNT(*) AS deals, COALESCE(SUM(d.amount_rappen), 0)::bigint AS sum_rappen
        FROM crm_deals d
        %s
        GROUP BY d.stage_code
        SQL;

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param list<DealStageView> $stages the columns, in their order
     */
    public function board(array $stages, DealFilter $filter): DealBoard
    {
        [$conditions, $parameters] = DealListQuery::conditions($filter);
        $where = [] === $conditions ? '' : 'WHERE '.implode(' AND ', $conditions);

        $cards = $this->cards($where, $parameters);
        $totals = $this->connection->fetchAllAssociativeIndexed(\sprintf(self::TOTALS, $where), $parameters);

        $columns = [];
        $openCount = 0;
        $openSum = 0;
        foreach ($stages as $stage) {
            $count = (int) ($totals[$stage->code]['deals'] ?? 0);
            $sum = (int) ($totals[$stage->code]['sum_rappen'] ?? 0);
            $columns[] = new DealColumn($stage, $count, $sum, $cards[$stage->code] ?? []);
            if (!$stage->isClosed()) {
                $openCount += $count;
                $openSum += $sum;
            }
        }

        return new DealBoard($columns, $openCount, $openSum);
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array<string, list<DealBoardCard>> by stage code
     */
    private function cards(string $where, array $parameters): array
    {
        $today = TaskDueDate::today($this->clock->now());
        $rows = $this->connection->fetchAllAssociative(
            \sprintf(self::CARDS, $where, self::CLOSED_CAP, self::OPEN_CAP),
            ['today' => $today] + $parameters,
        );

        $zone = new \DateTimeZone(self::ZONE);
        $cards = [];
        foreach ($rows as $row) {
            $closeOn = null === $row['expected_close_on'] ? null : (string) $row['expected_close_on'];
            $taskDueOn = null === $row['task_due_on'] ? null : (string) $row['task_due_on'];
            $cards[(string) $row['stage_code']][] = new DealBoardCard(
                (string) $row['id'],
                (string) $row['company_name'],
                null === $row['package'] ? null : Package::from((string) $row['package']),
                null === $row['amount_rappen'] ? null : (int) $row['amount_rappen'],
                $closeOn,
                self::isPast($closeOn, $today),
                null === $row['closed_at'] ? null : new \DateTimeImmutable((string) $row['closed_at'])->setTimezone($zone)->format('Y-m-d'),
                null === $row['lost_reason'] ? null : LostReason::from((string) $row['lost_reason']),
                null === $row['owner_name'] ? null : (string) $row['owner_name'],
                null === $row['task_title'] ? null : (string) $row['task_title'],
                $taskDueOn,
                self::isPast($taskDueOn, $today),
                (int) $row['days'],
            );
        }

        return $cards;
    }

    private static function isPast(?string $day, string $today): bool
    {
        return null !== $day && TaskDue::Overdue === TaskDue::of($day, $today);
    }
}
