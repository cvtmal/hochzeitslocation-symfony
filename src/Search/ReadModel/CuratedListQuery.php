<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The public side of #81's curated list (`/die-schoensten-hochzeitslocations`): the entries of
 * Cms's `curated_list_entries` whose venue is published, in staff order. Search reads the table
 * by SQL, as it reads `landing_pages` (S21), so it takes no class of Cms. `isIndexable()` is the
 * one rule for the page's robots tag, its sitemap entry and its llms.txt line (P4).
 */
final class CuratedListQuery
{
    private const string ENTRIES_SQL = <<<'SQL'
        SELECT v.number, e.text
        FROM curated_list_entries e
        JOIN venues v ON v.id = e.venue_id
        WHERE v.status = 'published'
        ORDER BY e.position
        SQL;

    private const string COUNT_SQL = <<<'SQL'
        SELECT count(*)
        FROM curated_list_entries e
        JOIN venues v ON v.id = e.venue_id
        WHERE v.status = 'published'
        SQL;

    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%landing.min_venues%')]
        private readonly int $minVenues,
    ) {
    }

    /**
     * @return list<CuratedEntry>
     */
    public function entries(): array
    {
        return array_map(
            static fn (array $row): CuratedEntry => new CuratedEntry(
                is_numeric($row['number']) ? (int) $row['number'] : 0,
                \is_scalar($row['text']) ? (string) $row['text'] : '',
            ),
            $this->connection->fetchAllAssociative(self::ENTRIES_SQL),
        );
    }

    /**
     * True from `%landing.min_venues%` visible entries on, the landing pages' threshold (D6).
     */
    public function isIndexable(): bool
    {
        $count = $this->connection->fetchOne(self::COUNT_SQL);

        return is_numeric($count) && (int) $count >= $this->minVenues;
    }
}
