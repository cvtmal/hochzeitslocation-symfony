<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use App\Shared\Translation\EnabledLocale;
use App\Shared\Translation\TranslationJoin;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The venues a batch inquiry (`/anfrage`, #74) names, by public number. Published only, with the
 * predicate of `VenueDetailQuery`, so an unpublished or unknown number is simply absent.
 */
final class InquiryTargetQuery
{
    private const PUBLISHED = "v.status = 'published' AND EXISTS (SELECT 1 FROM venue_translations dt WHERE dt.venue_id = v.id AND dt.locale = :default_locale)";

    public function __construct(
        private readonly Connection $connection,
        private readonly TranslationJoin $translationJoin,
        private readonly EnabledLocale $enabledLocale,
    ) {
    }

    /**
     * @param list<int> $numbers
     *
     * @return array<int, InquiryTarget> keyed by number, in the order of `$numbers`
     */
    public function byNumbers(array $numbers, string $locale): array
    {
        if ([] === $numbers) {
            return [];
        }

        $translation = $this->translationJoin->localized('venue_translations', 'venue_id', 'v.id', 't');
        $published = self::PUBLISHED;
        $rows = $this->connection->fetchAllAssociative(
            <<<SQL
                SELECT v.number, v.id, v.name, t.slug, v.inquiry_email IS NOT NULL AS accepts_inquiries
                FROM venues v
                {$translation}
                WHERE v.number IN (:numbers) AND t.slug IS NOT NULL AND {$published}
                SQL,
            ['numbers' => $numbers, 'default_locale' => $this->enabledLocale->default()] + $this->translationJoin->parameters($locale),
            ['numbers' => ArrayParameterType::INTEGER],
        );

        $byNumber = [];
        foreach ($rows as $row) {
            \assert(\is_int($row['number']));
            \assert(\is_string($row['id']));
            \assert(\is_string($row['name']));
            \assert(\is_string($row['slug']));
            \assert(\is_bool($row['accepts_inquiries']));
            $byNumber[$row['number']] = new InquiryTarget($row['number'], $row['id'], $row['slug'], $row['name'], $row['accepts_inquiries']);
        }

        $targets = [];
        foreach ($numbers as $number) {
            if (isset($byNumber[$number])) {
                $targets[$number] = $byNumber[$number];
            }
        }

        return $targets;
    }
}
