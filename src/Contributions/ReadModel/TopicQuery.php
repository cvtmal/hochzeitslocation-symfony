<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\PieceStage;
use App\Contributions\ValueObject\TopicState;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * The topics of the guides, the most searched first. The id breaks a tie: the seeded ones share one `created_at`.
 *
 * As soon as a guide was made from one of its invitations, the guide decides the stage of a topic (#108, S30, #92).
 * That is computed here and never stored: a date that arrives writes nothing, and `Cms`, which publishes the guide, may
 * not know this module. Sorted by date, a live guide comes before a scheduled one and both before a draft.
 */
final class TopicQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<TopicRow>
     */
    public function all(): array
    {
        return array_map(self::row(...), $this->connection->fetchAllAssociative(self::select().' ORDER BY t.searches_per_month DESC, t.id'));
    }

    /**
     * Null also for an id that is no UUID.
     */
    public function find(string $id): ?TopicRow
    {
        $row = Uuid::isValid($id) ? $this->connection->fetchAssociative(self::select().' WHERE t.id = :id', ['id' => $id]) : false;

        return false === $row ? null : self::row($row);
    }

    private static function select(): string
    {
        $stage = PostDate::stageSql('g.published_on');

        return <<<SQL
            SELECT t.id, t.topic, t.search_term, t.searches_per_month, t.wanted_profession, t.working_title, t.questions, t.state,
                   guide.id AS guide_id, guide.slug AS guide_slug, guide.published_on, guide.stage,
                   (SELECT COUNT(*) FROM contribution_invitations i WHERE i.topic_id = t.id) AS invitations,
                   (SELECT i.id
                    FROM contribution_invitations i
                    JOIN contribution_submissions s ON s.invitation_id = i.id
                    WHERE i.topic_id = t.id AND s.submitted_at IS NOT NULL AND s.guide_id IS NULL
                    ORDER BY s.submitted_at DESC, i.id DESC
                    LIMIT 1) AS sent_invitation_id,
                   (SELECT i.token
                    FROM contribution_invitations i
                    WHERE i.topic_id = t.id AND i.state <> 'submitted' AND i.locked_at IS NULL AND i.expires_at > now()
                    ORDER BY i.created_at DESC, i.id DESC
                    LIMIT 1) AS link_token
            FROM contribution_topics t
            LEFT JOIN LATERAL (
                SELECT g.id, g.slug, to_char(g.published_on, 'YYYY-MM-DD') AS published_on, {$stage} AS stage
                FROM contribution_invitations i
                JOIN contribution_submissions s ON s.invitation_id = i.id
                JOIN guides g ON g.id = s.guide_id
                WHERE i.topic_id = t.id
                ORDER BY g.published_on NULLS LAST, g.id
                LIMIT 1
            ) guide ON true
            SQL;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function row(array $row): TopicRow
    {
        /** @var list<string> $questions */
        $questions = json_decode((string) $row['questions'], true, flags: \JSON_THROW_ON_ERROR);
        $state = TopicState::from((string) $row['state']);

        return new TopicRow(
            (string) $row['id'],
            (string) $row['topic'],
            null === $row['search_term'] ? null : (string) $row['search_term'],
            (int) $row['searches_per_month'],
            (string) $row['wanted_profession'],
            (string) $row['working_title'],
            $questions,
            $state,
            (int) $row['invitations'],
            new PieceProgress(
                InvitationKind::Guide,
                null === $row['guide_id'] ? PieceStage::ofTopic($state) : PieceStage::from((string) $row['stage']),
                null === $row['guide_id'] ? null : (string) $row['guide_id'],
                null === $row['guide_slug'] ? null : (string) $row['guide_slug'],
                PostDate::read($row['published_on']),
                topicId: (string) $row['id'],
                sentInvitationId: null === $row['sent_invitation_id'] ? null : (string) $row['sent_invitation_id'],
                linkToken: null === $row['link_token'] ? null : (string) $row['link_token'],
            ),
        );
    }
}
