<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Cms\ValueObject\GuideStatus;
use Doctrine\DBAL\Connection;

/**
 * Every Erfahrungsbericht (#22) for the back office's list, the last edited first. The status
 * compares the publication date with today in Zurich, as GuideList does.
 */
final class ExpertReportList
{
    private const string SQL = <<<'SQL'
        SELECT r.id, r.slug, r.h1, v.name AS venue_name, a.name AS author_name,
               to_char(r.published_on, 'YYYY-MM-DD') AS published_on,
               CASE
                   WHEN r.published_on IS NULL THEN 'draft'
                   WHEN r.published_on > (now() AT TIME ZONE 'Europe/Zurich')::date THEN 'scheduled'
                   ELSE 'live'
               END AS status
        FROM expert_reports r
        JOIN venues v ON v.id = r.venue_id
        JOIN authors a ON a.id = r.author_id
        ORDER BY r.updated_at DESC, r.slug
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<ExpertReportListRow>
     */
    public function all(): array
    {
        return array_map(
            static fn (array $row): ExpertReportListRow => new ExpertReportListRow(
                (string) $row['id'],
                (string) $row['slug'],
                (string) $row['h1'],
                (string) $row['venue_name'],
                (string) $row['author_name'],
                \is_string($row['published_on']) ? new \DateTimeImmutable($row['published_on'], new \DateTimeZone('Europe/Zurich')) : null,
                GuideStatus::from((string) $row['status']),
            ),
            $this->connection->fetchAllAssociative(self::SQL),
        );
    }
}
