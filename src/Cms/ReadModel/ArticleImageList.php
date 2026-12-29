<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Media\MediaPaths;
use App\Media\ValueObject\GeneratedImage;
use App\Media\ValueObject\ImageFormat;
use Doctrine\DBAL\Connection;

/**
 * Every uploaded article image (#24.6), the newest first.
 */
final class ArticleImageList
{
    private const string SQL = 'SELECT i.basename, i.image, i.created_at FROM article_images i ORDER BY i.created_at DESC, i.id DESC';

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<ArticleImageRow>
     */
    public function all(): array
    {
        return array_map(self::row(...), $this->connection->fetchAllAssociative(self::SQL));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function row(array $row): ArticleImageRow
    {
        $data = json_decode((string) $row['image'], true, flags: \JSON_THROW_ON_ERROR);
        $image = GeneratedImage::fromArray(\is_array($data) ? $data : []);
        $basename = (string) $row['basename'];

        return new ArticleImageRow(
            $basename,
            MediaPaths::articleImageUrl($basename, $image->variants->smallest(), ImageFormat::Jpeg),
            $image->width,
            $image->height,
            new \DateTimeImmutable((string) $row['created_at']),
        );
    }
}
