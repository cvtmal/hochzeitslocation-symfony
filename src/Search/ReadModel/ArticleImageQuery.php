<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Media\ValueObject\GeneratedImage;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The uploaded images an article's text names (#24.6), on Cms's table `article_images`, read by
 * SQL (S21: Search never uses Cms in PHP).
 */
final class ArticleImageQuery
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * The images that exist, by basename; an unknown basename, or a row whose JSON is not a
     * generated image, is left out.
     *
     * @param list<string> $basenames
     *
     * @return array<string, ArticleImage>
     */
    public function byBasenames(array $basenames): array
    {
        if ([] === $basenames) {
            return [];
        }
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT i.basename, i.image FROM article_images i WHERE i.basename IN (:basenames)',
            ['basenames' => $basenames],
            ['basenames' => ArrayParameterType::STRING],
        );

        $images = [];
        foreach ($rows as $basename => $json) {
            $data = \is_string($json) ? json_decode($json, true) : null;
            try {
                $images[(string) $basename] = new ArticleImage((string) $basename, GeneratedImage::fromArray(\is_array($data) ? $data : []));
            } catch (\InvalidArgumentException) {
                continue;
            }
        }

        return $images;
    }
}
