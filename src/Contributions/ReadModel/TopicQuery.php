<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\TopicState;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * The topics of the guides, the most searched first. The id breaks a tie: the seeded ones share one `created_at`.
 *
 * A topic is Published while the guide made from it is public (#108, S30). That is computed here and never stored: a
 * date that arrives writes nothing, and `Cms`, which publishes the guide, may not know this module.
 */
final class TopicQuery
{
    private const string SELECT = <<<'SQL'
        SELECT t.id, t.topic, t.search_term, t.searches_per_month, t.wanted_profession, t.working_title, t.questions, t.state,
               (SELECT g.id
                FROM contribution_invitations i
                JOIN contribution_submissions s ON s.invitation_id = i.id
                JOIN guides g ON g.id = s.guide_id
                WHERE i.topic_id = t.id AND g.published_on <= (now() AT TIME ZONE 'Europe/Zurich')::date
                ORDER BY g.published_on, g.id
                LIMIT 1) AS live_guide_id
        FROM contribution_topics t
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<TopicRow>
     */
    public function all(): array
    {
        return array_map(self::row(...), $this->connection->fetchAllAssociative(self::SELECT.' ORDER BY t.searches_per_month DESC, t.id'));
    }

    /**
     * Null also for an id that is no UUID.
     */
    public function find(string $id): ?TopicRow
    {
        $row = Uuid::isValid($id) ? $this->connection->fetchAssociative(self::SELECT.' WHERE t.id = :id', ['id' => $id]) : false;

        return false === $row ? null : self::row($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function row(array $row): TopicRow
    {
        /** @var list<string> $questions */
        $questions = json_decode((string) $row['questions'], true, flags: \JSON_THROW_ON_ERROR);
        $liveGuideId = null === $row['live_guide_id'] ? null : (string) $row['live_guide_id'];

        return new TopicRow(
            (string) $row['id'],
            (string) $row['topic'],
            null === $row['search_term'] ? null : (string) $row['search_term'],
            (int) $row['searches_per_month'],
            (string) $row['wanted_profession'],
            (string) $row['working_title'],
            $questions,
            null === $liveGuideId ? TopicState::from((string) $row['state']) : TopicState::Published,
            $liveGuideId,
        );
    }
}
