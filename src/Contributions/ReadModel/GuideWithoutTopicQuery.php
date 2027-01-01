<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\PieceStage;
use Doctrine\DBAL\Connection;

/**
 * The guides written by hand, and those whose invitation was deleted, the last edited first. Every other guide stands
 * in the list with its topic (`TopicQuery`).
 */
final class GuideWithoutTopicQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<GuideWithoutTopicRow>
     */
    public function all(): array
    {
        $stage = PostDate::stageSql('g.published_on');

        return array_map(
            static fn (array $row): GuideWithoutTopicRow => new GuideWithoutTopicRow(
                (string) $row['id'],
                (string) $row['h1'],
                (string) $row['author_name'],
                new PieceProgress(
                    InvitationKind::Guide,
                    PieceStage::from((string) $row['stage']),
                    (string) $row['id'],
                    (string) $row['slug'],
                    PostDate::read($row['published_on']),
                ),
            ),
            $this->connection->fetchAllAssociative(
                <<<SQL
                    SELECT g.id, g.slug, g.h1, a.name AS author_name, to_char(g.published_on, 'YYYY-MM-DD') AS published_on, {$stage} AS stage
                    FROM guides g
                    JOIN authors a ON a.id = g.author_id
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM contribution_submissions s
                        JOIN contribution_invitations i ON i.id = s.invitation_id
                        WHERE s.guide_id = g.id AND i.topic_id IS NOT NULL
                    )
                    ORDER BY g.updated_at DESC, g.slug
                    SQL,
            ),
        );
    }
}
