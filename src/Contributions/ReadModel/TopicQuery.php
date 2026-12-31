<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\TopicState;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * The topics of the guides, the most searched first. The id breaks a tie: the seeded ones share one `created_at`.
 */
final class TopicQuery
{
    private const string SELECT = 'SELECT id, topic, search_term, searches_per_month, wanted_profession, working_title, questions, state FROM contribution_topics';

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<TopicRow>
     */
    public function all(): array
    {
        return array_map(self::row(...), $this->connection->fetchAllAssociative(self::SELECT.' ORDER BY searches_per_month DESC, id'));
    }

    /**
     * Null also for an id that is no UUID.
     */
    public function find(string $id): ?TopicRow
    {
        $row = Uuid::isValid($id) ? $this->connection->fetchAssociative(self::SELECT.' WHERE id = :id', ['id' => $id]) : false;

        return false === $row ? null : self::row($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function row(array $row): TopicRow
    {
        /** @var list<string> $questions */
        $questions = json_decode((string) $row['questions'], true, flags: \JSON_THROW_ON_ERROR);

        return new TopicRow(
            (string) $row['id'],
            (string) $row['topic'],
            null === $row['search_term'] ? null : (string) $row['search_term'],
            (int) $row['searches_per_month'],
            (string) $row['wanted_profession'],
            (string) $row['working_title'],
            $questions,
            TopicState::from((string) $row['state']),
        );
    }
}
