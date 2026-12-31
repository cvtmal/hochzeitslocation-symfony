<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Portal\ValueObject\EntryAnswers;
use App\Portal\ValueObject\EntryScreen;
use Doctrine\DBAL\Connection;

/**
 * A manager's entry drafts (#97). Another manager's draft is not found.
 */
final readonly class EntryDraftQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(string $id, string $portalUserId): ?EntryDraftView
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, current_screen, answers FROM portal_entry_drafts WHERE id = ? AND portal_user_id = ?',
            [$id, $portalUserId],
        );

        return false === $row ? null : self::view($row);
    }

    /**
     * @return list<EntryDraftView> the last one worked on first
     */
    public function ofManager(string $portalUserId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, current_screen, answers FROM portal_entry_drafts WHERE portal_user_id = ? ORDER BY updated_at DESC, id DESC',
            [$portalUserId],
        );

        return array_map(self::view(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function view(array $row): EntryDraftView
    {
        /** @var array<string, mixed> $answers */
        $answers = json_decode((string) $row['answers'], true, flags: \JSON_THROW_ON_ERROR);

        return new EntryDraftView((string) $row['id'], EntryScreen::from((string) $row['current_screen']), EntryAnswers::fromArray($answers));
    }
}
