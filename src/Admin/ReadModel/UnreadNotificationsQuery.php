<?php

declare(strict_types=1);

namespace App\Admin\ReadModel;

use Doctrine\DBAL\Connection;

/**
 * A user's bell, newest first. No limit: the count on the bell is the length of this list.
 */
final class UnreadNotificationsQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<UnreadNotification>
     */
    public function forUser(string $userId): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT id, text, path
            FROM admin_notifications
            WHERE user_id = :user AND read_at IS NULL
            ORDER BY created_at DESC, id DESC
            SQL, ['user' => $userId]);

        return array_map(
            static fn (array $row): UnreadNotification => new UnreadNotification((string) $row['id'], (string) $row['text'], (string) $row['path']),
            $rows,
        );
    }
}
