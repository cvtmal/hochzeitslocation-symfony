<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * The back office's curated list (#81): every entry in its order with its venue, published or
 * not, and one entry for the editor with its stale token (`updated_at` in Unix seconds, as
 * `LandingPageEditQuery`).
 */
final class CuratedListAdminQuery
{
    private const string LIST_SQL = <<<'SQL'
        SELECT e.id, e.position, v.number, v.name, v.status, e.text
        FROM curated_list_entries e
        JOIN venues v ON v.id = e.venue_id
        ORDER BY e.position
        SQL;

    private const string ENTRY_SQL = <<<'SQL'
        SELECT e.id, v.number, v.name, e.text, EXTRACT(EPOCH FROM e.updated_at)::bigint AS loaded_at
        FROM curated_list_entries e
        JOIN venues v ON v.id = e.venue_id
        WHERE e.id = :id
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<CuratedListAdminRow>
     */
    public function rows(): array
    {
        return array_map(
            static fn (array $row): CuratedListAdminRow => new CuratedListAdminRow(
                self::string($row['id']),
                self::int($row['position']),
                self::int($row['number']),
                self::string($row['name']),
                'published' === $row['status'],
                self::string($row['text']),
            ),
            $this->connection->fetchAllAssociative(self::LIST_SQL),
        );
    }

    /**
     * Null for an unknown id, and for one that is no UUID (Postgres would refuse it).
     */
    public function entry(string $id): ?CuratedListEntryEdit
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::ENTRY_SQL, ['id' => $id]);

        return false === $row ? null : new CuratedListEntryEdit(
            self::string($row['id']),
            self::int($row['number']),
            self::string($row['name']),
            self::string($row['text']),
            self::string($row['loaded_at']),
        );
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
