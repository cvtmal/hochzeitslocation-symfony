<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Null for a post nobody was invited for, for an unknown id and for one that is no UUID.
 */
final class PostOriginQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function ofGuide(string $id): ?PostOrigin
    {
        return $this->origin('s.guide_id = :id', $id);
    }

    public function ofExpertReport(string $id): ?PostOrigin
    {
        return $this->origin('s.expert_report_id = :id', $id);
    }

    private function origin(string $where, string $id): ?PostOrigin
    {
        $row = Uuid::isValid($id) ? $this->connection->fetchAssociative(
            <<<SQL
                SELECT i.id, i.name, t.id AS topic_id, t.topic
                FROM contribution_submissions s
                JOIN contribution_invitations i ON i.id = s.invitation_id
                LEFT JOIN contribution_topics t ON t.id = i.topic_id
                WHERE {$where}
                SQL,
            ['id' => $id],
        ) : false;

        return false === $row ? null : new PostOrigin(
            (string) $row['id'],
            (string) $row['name'],
            null === $row['topic_id'] ? null : (string) $row['topic_id'],
            null === $row['topic'] ? null : (string) $row['topic'],
        );
    }
}
