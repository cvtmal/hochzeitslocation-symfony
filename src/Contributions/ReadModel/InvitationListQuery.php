<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;

/**
 * The staff list of invitations, newest first: COUNT, then one page of rows.
 */
final class InvitationListQuery
{
    public const int PER_PAGE = 50;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function page(int $page, \DateTimeImmutable $now): InvitationPage
    {
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM contribution_invitations');
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        // The URL's page, clamped to what exists: a huge value would overflow the offset into a float.
        $page = min(max(1, $page), $lastPage);

        $rows = $total > 0 ? $this->rows(($page - 1) * self::PER_PAGE, $now) : [];

        return new InvitationPage($rows, $total, $page, self::PER_PAGE, $lastPage);
    }

    /**
     * @return list<InvitationRow>
     */
    private function rows(int $offset, \DateTimeImmutable $now): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT i.id, i.kind, i.name, v.name AS venue_name, t.topic, i.state, i.token,
                       i.locked_at IS NOT NULL AS locked, i.expires_at <= :now AS expired, i.last_activity_at
                FROM contribution_invitations i
                LEFT JOIN venues v ON v.id = i.venue_id
                LEFT JOIN contribution_topics t ON t.id = i.topic_id
                ORDER BY i.created_at DESC, i.id DESC
                LIMIT :limit OFFSET :offset
                SQL,
            ['now' => $now, 'limit' => self::PER_PAGE, 'offset' => $offset],
            ['now' => Types::DATETIMETZ_IMMUTABLE, 'limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );

        return array_map(static fn (array $row): InvitationRow => new InvitationRow(
            (string) $row['id'],
            InvitationKind::from((string) $row['kind']),
            (string) $row['name'],
            null === $row['venue_name'] ? null : (string) $row['venue_name'],
            null === $row['topic'] ? null : (string) $row['topic'],
            InvitationState::from((string) $row['state']),
            (string) $row['token'],
            (bool) $row['locked'],
            (bool) $row['expired'],
            null === $row['last_activity_at'] ? null : new \DateTimeImmutable((string) $row['last_activity_at']),
        ), $rows);
    }
}
