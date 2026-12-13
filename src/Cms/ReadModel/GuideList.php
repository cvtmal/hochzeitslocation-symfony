<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Cms\ValueObject\GuideStatus;
use Doctrine\DBAL\Connection;

/**
 * Every guide (#80) for the back office's list, the last edited first. The status compares the
 * publication date with today in Zurich, the day the public pages go by.
 */
final class GuideList
{
    private const string SQL = <<<'SQL'
        SELECT g.id, g.slug, g.h1, a.name AS author_name,
               to_char(g.published_on, 'YYYY-MM-DD') AS published_on,
               g.updated_at,
               CASE
                   WHEN g.published_on IS NULL THEN 'draft'
                   WHEN g.published_on > (now() AT TIME ZONE 'Europe/Zurich')::date THEN 'scheduled'
                   ELSE 'live'
               END AS status
        FROM guides g
        JOIN authors a ON a.id = g.author_id
        ORDER BY g.updated_at DESC, g.slug
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<GuideListRow>
     */
    public function all(): array
    {
        return array_map(
            static fn (array $row): GuideListRow => new GuideListRow(
                (string) $row['id'],
                (string) $row['slug'],
                (string) $row['h1'],
                (string) $row['author_name'],
                \is_string($row['published_on']) ? new \DateTimeImmutable($row['published_on'], new \DateTimeZone('Europe/Zurich')) : null,
                new \DateTimeImmutable((string) $row['updated_at']),
                GuideStatus::from((string) $row['status']),
            ),
            $this->connection->fetchAllAssociative(self::SQL),
        );
    }
}
