<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\FileStore;
use App\Contributions\ValueObject\FileKind;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final class FileQuery
{
    private const string SELECT = 'SELECT id, invitation_id, kind, original_name, stored_name, size, bytes_received, mime_type, created_at, deleted_at FROM contribution_files';

    public function __construct(
        private readonly Connection $connection,
        private readonly FileStore $store,
    ) {
    }

    /**
     * @param FileKind|null $kind null for every kind
     *
     * @return list<FileDetail> the oldest first
     */
    public function ofInvitation(string $invitationId, ?FileKind $kind = null): array
    {
        $rows = $this->connection->fetchAllAssociative(
            self::SELECT.' WHERE invitation_id = :invitation AND (:kind::text IS NULL OR kind = :kind) ORDER BY created_at, id',
            ['invitation' => $invitationId, 'kind' => $kind?->value],
        );

        return array_map($this->detail(...), $rows);
    }

    /**
     * Null also for another invitation's file and for ids that are no UUID.
     */
    public function one(string $invitationId, string $fileId): ?FileDetail
    {
        if (!Uuid::isValid($invitationId) || !Uuid::isValid($fileId)) {
            return null;
        }

        $row = $this->connection->fetchAssociative(
            self::SELECT.' WHERE id = :file AND invitation_id = :invitation',
            ['file' => $fileId, 'invitation' => $invitationId],
        );

        return false === $row ? null : $this->detail($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function detail(array $row): FileDetail
    {
        $invitationId = (string) $row['invitation_id'];
        $storedName = (string) $row['stored_name'];

        return new FileDetail(
            (string) $row['id'],
            $invitationId,
            FileKind::from((string) $row['kind']),
            (string) $row['original_name'],
            $storedName,
            (int) $row['size'],
            (int) $row['bytes_received'],
            (string) $row['mime_type'],
            new \DateTimeImmutable((string) $row['created_at']),
            is_file($this->store->previewPath($invitationId, $storedName)),
            null === $row['deleted_at'] ? null : new \DateTimeImmutable((string) $row['deleted_at']),
        );
    }
}
