<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use Doctrine\DBAL\Connection;

/**
 * Every author of guides (#80) for the back office's list, by name, with the number of guides
 * each one wrote.
 */
final class AuthorList
{
    private const string SQL = <<<'SQL'
        SELECT a.id, a.slug, a.name, a.role,
               (SELECT COUNT(*) FROM guides g WHERE g.author_id = a.id) AS guide_count
        FROM authors a
        ORDER BY a.name, a.slug
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<AuthorListRow>
     */
    public function all(): array
    {
        return array_map(
            static fn (array $row): AuthorListRow => new AuthorListRow(
                (string) $row['id'],
                (string) $row['slug'],
                (string) $row['name'],
                \is_string($row['role']) ? $row['role'] : null,
                (int) $row['guide_count'],
            ),
            $this->connection->fetchAllAssociative(self::SQL),
        );
    }
}
