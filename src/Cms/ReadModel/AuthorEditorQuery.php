<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Media\MediaPaths;
use App\Media\ValueObject\GeneratedImage;
use App\Media\ValueObject\ImageFormat;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * One author with every field the editor holds (#80), or null for an unknown id. An id that is
 * no UUID names no author: Postgres would refuse it as a `uuid` value.
 */
final class AuthorEditorQuery
{
    private const string SQL = <<<'SQL'
        SELECT a.id, a.slug, a.name, a.role, a.bio, a.link_url, a.instagram, a.photo,
               EXTRACT(EPOCH FROM a.updated_at)::bigint AS loaded_at
        FROM authors a
        WHERE a.id = :id
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function byId(string $id): ?AuthorEditorRow
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::SQL, ['id' => $id]);
        if (false === $row) {
            return null;
        }

        return new AuthorEditorRow(
            (string) $row['id'],
            (string) $row['slug'],
            (string) $row['name'],
            self::nullableString($row['role']),
            self::nullableString($row['bio']),
            self::nullableString($row['link_url']),
            self::nullableString($row['instagram']),
            self::photoUrl($row['photo']),
            (string) $row['loaded_at'],
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    /**
     * The smallest JPEG variant (JPEG is always written) under the basename stored in the
     * photo's JSON (#80 phase 2).
     */
    private static function photoUrl(mixed $value): ?string
    {
        $data = \is_string($value) ? json_decode($value, true, flags: \JSON_THROW_ON_ERROR) : null;
        if (!\is_array($data) || !\is_string($data['basename'] ?? null)) {
            return null;
        }
        $photo = GeneratedImage::fromArray($data);

        return MediaPaths::authorPhotoUrl($data['basename'], $photo->variants->widths[0], ImageFormat::Jpeg);
    }
}
