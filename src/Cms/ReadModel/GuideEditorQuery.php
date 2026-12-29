<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * One guide with every field the editor holds (#80), or null for an unknown id. An id that is
 * no UUID names no guide: Postgres would refuse it as a `uuid` value.
 */
final class GuideEditorQuery
{
    private const string SQL = <<<'SQL'
        SELECT g.id, g.slug, g.title, g.meta_description, g.h1, g.intro, g.body, g.criteria,
               g.list_heading, g.faq, g.author_id, to_char(g.published_on, 'YYYY-MM-DD') AS published_on,
               g.video_url, EXTRACT(EPOCH FROM g.updated_at)::bigint AS loaded_at
        FROM guides g
        WHERE g.id = :id
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function byId(string $id): ?GuideEditorRow
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::SQL, ['id' => $id]);
        if (false === $row) {
            return null;
        }

        return new GuideEditorRow(
            (string) $row['id'],
            (string) $row['slug'],
            self::nullableString($row['title']),
            self::nullableString($row['meta_description']),
            (string) $row['h1'],
            self::nullableString($row['intro']),
            (string) $row['body'],
            self::criteria($row['criteria']),
            self::nullableString($row['list_heading']),
            self::faq($row['faq']),
            (string) $row['author_id'],
            self::nullableString($row['published_on']),
            (string) $row['loaded_at'],
            self::nullableString($row['video_url']),
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    /**
     * @return array<string, string|list<string>>
     */
    private static function criteria(mixed $value): array
    {
        $data = json_decode((string) $value, true, flags: \JSON_THROW_ON_ERROR);
        $criteria = [];
        foreach (\is_array($data) ? $data : [] as $parameter => $item) {
            if (\is_string($item)) {
                $criteria[(string) $parameter] = $item;
            } elseif (\is_array($item)) {
                $criteria[(string) $parameter] = array_values(array_map(strval(...), array_filter($item, \is_string(...))));
            }
        }

        return $criteria;
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    private static function faq(mixed $value): array
    {
        $data = json_decode((string) $value, true, flags: \JSON_THROW_ON_ERROR);
        $faq = [];
        foreach (\is_array($data) ? $data : [] as $entry) {
            if (\is_array($entry) && \is_string($entry['question'] ?? null) && \is_string($entry['answer'] ?? null)) {
                $faq[] = ['question' => $entry['question'], 'answer' => $entry['answer']];
            }
        }

        return $faq;
    }
}
