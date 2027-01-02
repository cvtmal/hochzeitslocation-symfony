<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\TaskDueDate;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Psr\Clock\ClockInterface;

/**
 * The sales person's day on the dashboard (S42), each figure for one user and in one statement. What has no
 * «Zuständig» is everybody's: such a task and such an open deal are in each user's lists. The number won is the user's
 * own. There are no amounts, on purpose: a Mitarbeiter sees no sums (S33).
 */
final class SalesDayQuery
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * The viewer's open tasks on deals and everybody's, due today or earlier, oldest first.
     */
    public function dueTasks(string $viewerId, int $limit): DealTaskPreview
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT t.title, t.due_on, d.id, d.name, c.name AS company_name, COUNT(*) OVER () AS total
                FROM crm_tasks t
                JOIN crm_deals d ON d.id = t.deal_id
                JOIN crm_companies c ON c.id = d.company_id
                WHERE (t.assignee_id = :viewer OR t.assignee_id IS NULL) AND t.done_at IS NULL AND t.due_on <= :today
                ORDER BY t.due_on, lower(t.title), t.id
                LIMIT :limit
                SQL,
            ['viewer' => $viewerId, 'today' => TaskDueDate::today($this->clock->now()), 'limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );

        return new DealTaskPreview(
            array_map(static fn (array $row): DealTaskRow => new DealTaskRow(
                (string) $row['title'],
                (string) $row['due_on'],
                (string) $row['id'],
                (string) $row['name'],
                (string) $row['company_name'],
            ), $rows),
            (int) ($rows[0]['total'] ?? 0),
        );
    }

    /**
     * The viewer's open deals and those without a «Zuständig» that have no open task, longest in their phase first.
     */
    public function withoutOpenTask(string $viewerId, int $limit): OpenDealPreview
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT d.id, d.name, c.name AS company_name, d.stage_code, COUNT(*) OVER () AS total
                FROM crm_deals d
                JOIN crm_companies c ON c.id = d.company_id
                JOIN crm_deal_stages s ON s.code = d.stage_code
                WHERE (d.owner_id = :viewer OR d.owner_id IS NULL) AND NOT s.is_won AND NOT s.is_lost
                  AND NOT EXISTS (SELECT 1 FROM crm_tasks t WHERE t.deal_id = d.id AND t.done_at IS NULL)
                ORDER BY d.stage_entered_at, d.id
                LIMIT :limit
                SQL,
            ['viewer' => $viewerId, 'limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );

        return new OpenDealPreview(
            array_map(static fn (array $row): OpenDealRow => new OpenDealRow(
                (string) $row['id'],
                (string) $row['name'],
                (string) $row['company_name'],
                (string) $row['stage_code'],
            ), $rows),
            (int) ($rows[0]['total'] ?? 0),
        );
    }

    /**
     * The viewer's open deals and those without a «Zuständig», longest in their phase, and the number the viewer won
     * since the first of the month in Zurich.
     */
    public function ownDeals(string $viewerId, int $limit): MyDeals
    {
        $now = $this->clock->now();
        // The count rides on the list's statement: both are about the viewer's deals. Without an open deal the LEFT
        // JOIN still returns one row, with the count and no deal.
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT w.won, o.id, o.name, o.company_name, o.stage_code, o.days
                FROM (
                    SELECT COUNT(*) AS won
                    FROM crm_deals d
                    JOIN crm_deal_stages s ON s.code = d.stage_code
                    WHERE d.owner_id = :viewer AND s.is_won AND d.closed_at >= :month
                ) w
                LEFT JOIN (
                    SELECT d.id, d.name, c.name AS company_name, d.stage_code, d.stage_entered_at,
                           CAST(:today AS date) - (d.stage_entered_at AT TIME ZONE 'Europe/Zurich')::date AS days
                    FROM crm_deals d
                    JOIN crm_companies c ON c.id = d.company_id
                    JOIN crm_deal_stages s ON s.code = d.stage_code
                    WHERE (d.owner_id = :viewer OR d.owner_id IS NULL) AND NOT s.is_won AND NOT s.is_lost
                    ORDER BY d.stage_entered_at, d.id
                    LIMIT :limit
                ) o ON TRUE
                ORDER BY o.stage_entered_at, o.id
                SQL,
            [
                'viewer' => $viewerId,
                'today' => TaskDueDate::today($now),
                'month' => $now->setTimezone(new \DateTimeZone('Europe/Zurich'))->modify('first day of this month')->setTime(0, 0)->format('Y-m-d H:i:sP'),
                'limit' => $limit,
            ],
            ['limit' => ParameterType::INTEGER],
        );

        $longest = [];
        foreach ($rows as $row) {
            if (null === $row['id']) {
                continue;
            }
            $longest[] = new OpenDealRow(
                (string) $row['id'],
                (string) $row['name'],
                (string) $row['company_name'],
                (string) $row['stage_code'],
                (int) $row['days'],
            );
        }

        return new MyDeals($longest, (int) ($rows[0]['won'] ?? 0));
    }
}
