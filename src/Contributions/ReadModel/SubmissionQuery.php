<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final class SubmissionQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Null before the first save, and for an id that is no UUID.
     */
    public function byInvitation(string $invitationId): ?SubmissionDetail
    {
        if (!Uuid::isValid($invitationId)) {
            return null;
        }

        $row = $this->connection->fetchAssociative(
            'SELECT answers, current_step, submitted_at, expert_report_id, guide_id, article_images FROM contribution_submissions WHERE invitation_id = :id',
            ['id' => $invitationId],
        );
        if (false === $row) {
            return null;
        }

        /** @var array<string, mixed> $answers */
        $answers = json_decode((string) $row['answers'], true, flags: \JSON_THROW_ON_ERROR);
        /** @var array<string, string> $articleImages */
        $articleImages = json_decode((string) $row['article_images'], true, flags: \JSON_THROW_ON_ERROR);

        return new SubmissionDetail(
            $answers,
            (int) $row['current_step'],
            null === $row['submitted_at'] ? null : new \DateTimeImmutable((string) $row['submitted_at']),
            null === $row['expert_report_id'] ? null : (string) $row['expert_report_id'],
            null === $row['guide_id'] ? null : (string) $row['guide_id'],
            $articleImages,
        );
    }
}
