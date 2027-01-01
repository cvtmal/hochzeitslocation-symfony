<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\PieceStage;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;

/**
 * The invitations as rows with the post made from each: those of one topic, and the list of the Location-Empfehlungen.
 */
final class InvitationListQuery
{
    public const int PER_PAGE = 50;

    /** An Erfahrungsbericht belongs to at most one submission, so no row comes twice. */
    private const string EXPERT_REPORTS = <<<'SQL'
        FROM (SELECT * FROM contribution_invitations WHERE kind = 'expert_report') i
        LEFT JOIN contribution_submissions s ON s.invitation_id = i.id
        FULL JOIN expert_reports p ON p.id = s.expert_report_id
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Newest first.
     *
     * @return list<InvitationRow>
     */
    public function ofTopic(string $topicId, \DateTimeImmutable $now): array
    {
        return $this->rows(
            InvitationKind::Guide,
            <<<'SQL'
                , i.name, NULL AS venue_name, i.last_activity_at
                FROM contribution_invitations i
                LEFT JOIN contribution_submissions s ON s.invitation_id = i.id
                LEFT JOIN guides p ON p.id = s.guide_id
                WHERE i.topic_id = :topic
                ORDER BY i.created_at DESC, i.id DESC
                SQL,
            ['topic' => $topicId, 'now' => $now],
            ['now' => Types::DATETIMETZ_IMMUTABLE],
        );
    }

    /**
     * The invitations to a Location-Empfehlung and the Erfahrungsberichte without one, by last activity of the person
     * or last edit of the post: COUNT, then one page of rows. Before there is a venue, the place the person typed.
     */
    public function expertReports(int $page, \DateTimeImmutable $now): InvitationPage
    {
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) '.self::EXPERT_REPORTS);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        // The URL's page, clamped to what exists: a huge value would overflow the offset into a float.
        $page = min(max(1, $page), $lastPage);

        $rows = 0 === $total ? [] : $this->rows(
            InvitationKind::ExpertReport,
            <<<'SQL'
                , COALESCE(i.name, a.name) AS name, COALESCE(v.name, s.answers #>> '{location,text}') AS venue_name,
                GREATEST(i.last_activity_at, p.updated_at) AS last_activity_at

                SQL
            .self::EXPERT_REPORTS.
            <<<'SQL'

                LEFT JOIN venues v ON v.id = COALESCE(p.venue_id, i.venue_id)
                LEFT JOIN authors a ON a.id = p.author_id
                ORDER BY COALESCE(GREATEST(i.last_activity_at, p.updated_at), i.created_at) DESC, COALESCE(i.id, p.id) DESC
                LIMIT :limit OFFSET :offset
                SQL,
            ['now' => $now, 'limit' => self::PER_PAGE, 'offset' => ($page - 1) * self::PER_PAGE],
            ['now' => Types::DATETIMETZ_IMMUTABLE, 'limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );

        return new InvitationPage($rows, $total, $page, self::PER_PAGE, $lastPage);
    }

    /**
     * @param string                              $sql    continues the SELECT; `i` is the invitation, `p` the post
     * @param array<string, mixed>                $params
     * @param array<string, string|ParameterType> $types
     *
     * @return list<InvitationRow>
     */
    private function rows(InvitationKind $kind, string $sql, array $params, array $types): array
    {
        $select = 'SELECT i.id, i.state, i.token, i.locked_at IS NOT NULL AS locked, COALESCE(i.expires_at <= :now, false) AS expired,
            p.id AS post_id, p.slug AS post_slug, p.h1 AS post_title, to_char(p.published_on, \'YYYY-MM-DD\') AS published_on, '
            .PostDate::stageSql('p.published_on').' AS post_stage';

        return array_map(static function (array $row) use ($kind): InvitationRow {
            $id = null === $row['id'] ? null : (string) $row['id'];
            $postId = null === $row['post_id'] ? null : (string) $row['post_id'];
            $stage = null === $postId
                ? PieceStage::ofInvitation(InvitationState::from((string) $row['state']))
                : PieceStage::from((string) $row['post_stage']);
            $locked = (bool) $row['locked'];
            $expired = (bool) $row['expired'];

            return new InvitationRow(
                $id,
                (string) $row['name'],
                null === $row['post_title'] ? null : (string) $row['post_title'],
                null === $row['venue_name'] ? null : (string) $row['venue_name'],
                $locked,
                $expired,
                null === $row['last_activity_at'] ? null : new \DateTimeImmutable((string) $row['last_activity_at']),
                new PieceProgress(
                    $kind,
                    $stage,
                    $postId,
                    null === $row['post_slug'] ? null : (string) $row['post_slug'],
                    PostDate::read($row['published_on']),
                    invitationId: $id,
                    sentInvitationId: PieceStage::Submitted === $stage ? $id : null,
                    linkToken: $stage->waitsForAnswers() && !$locked && !$expired ? (string) $row['token'] : null,
                ),
            );
        }, $this->connection->fetchAllAssociative($select.$sql, $params, $types));
    }
}
