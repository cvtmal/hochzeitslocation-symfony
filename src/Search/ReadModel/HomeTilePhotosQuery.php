<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Shared\Translation\EnabledLocale;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The photos of the home page's kind tiles (#94), configured in `home.tile_photos` by the hash of
 * the original file, under the hero's rule (HomeHeroQuery): only a venue-level photo of a published
 * venue qualifies. One query for all tiles, none without an entry.
 */
final class HomeTilePhotosQuery
{
    /**
     * @param array<string, string> $hashes VenueKind value => hash of the original file
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly EnabledLocale $enabledLocale,
        #[Autowire('%home.tile_photos%')]
        private readonly array $hashes,
    ) {
    }

    /**
     * @return array<string, CardPhoto> by kind; a kind whose photo is gone is left out
     */
    public function photos(): array
    {
        if ([] === $this->hashes) {
            return [];
        }
        $published = new ListingSql(SearchCriteria::none(), $this->enabledLocale->default());

        $rows = $this->connection->fetchAllAssociative(
            <<<SQL
                SELECT DISTINCT ON (h.hash) h.hash, v.number, to_jsonb(vp) AS photo
                FROM {$published->from}
                JOIN venue_photos vp ON vp.venue_id = v.id AND vp.room_id IS NULL
                CROSS JOIN LATERAL (SELECT substring(vp.original_path from '([^/]+)\.[^./]+$') AS hash) h
                WHERE {$published->where} AND h.hash IN (:hashes)
                ORDER BY h.hash, v.number, vp.position
                SQL,
            $published->params + ['hashes' => array_values($this->hashes)],
            $published->types + ['hashes' => ArrayParameterType::STRING],
        );

        $byHash = [];
        foreach ($rows as $row) {
            \assert(\is_string($row['hash']));
            \assert(\is_int($row['number']));
            \assert(\is_string($row['photo']));
            $photo = json_decode($row['photo'], true, 512, \JSON_THROW_ON_ERROR);
            \assert(\is_array($photo));
            $byHash[$row['hash']] = CardPhoto::fromRow($row['number'], $photo, null);
        }

        // By kind last, because two kinds may share a photo.
        return array_filter(array_map(static fn (string $hash): ?CardPhoto => $byHash[$hash] ?? null, $this->hashes));
    }
}
