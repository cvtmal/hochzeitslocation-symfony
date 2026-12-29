<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Media\MediaPaths;
use App\Media\ValueObject\GeneratedImage;
use App\Media\ValueObject\ImageFormat;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * One Erfahrungsbericht with every field the editor holds (#22), or null for an unknown id. An id
 * that is no UUID names no report: Postgres would refuse it as a `uuid` value.
 */
final class ExpertReportEditorQuery
{
    private const string SQL = <<<'SQL'
        SELECT r.id, r.slug, r.title, r.meta_description, r.h1, r.intro, r.body, r.quote, r.video_url, r.cover,
               v.number AS venue_number, v.name AS venue_name, r.author_id,
               to_char(r.published_on, 'YYYY-MM-DD') AS published_on, EXTRACT(EPOCH FROM r.updated_at)::bigint AS loaded_at
        FROM expert_reports r
        JOIN venues v ON v.id = r.venue_id
        WHERE r.id = :id
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function byId(string $id): ?ExpertReportEditorRow
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::SQL, ['id' => $id]);
        if (false === $row) {
            return null;
        }

        return new ExpertReportEditorRow(
            (string) $row['id'],
            (string) $row['slug'],
            self::nullableString($row['title']),
            self::nullableString($row['meta_description']),
            (string) $row['h1'],
            self::nullableString($row['intro']),
            (string) $row['body'],
            self::nullableString($row['quote']),
            self::nullableString($row['video_url']),
            self::coverUrl($row['cover']),
            (int) $row['venue_number'],
            (string) $row['venue_name'],
            (string) $row['author_id'],
            self::nullableString($row['published_on']),
            (string) $row['loaded_at'],
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    private static function coverUrl(mixed $value): ?string
    {
        $data = \is_string($value) ? json_decode($value, true, flags: \JSON_THROW_ON_ERROR) : null;
        if (!\is_array($data) || !\is_string($data['basename'] ?? null)) {
            return null;
        }

        return MediaPaths::articleImageUrl($data['basename'], GeneratedImage::fromArray($data)->variants->smallest(), ImageFormat::Jpeg);
    }
}
