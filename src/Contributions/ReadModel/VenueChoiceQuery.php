<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Shared\Translation\EnabledLocale;
use Doctrine\DBAL\Connection;

/**
 * The venues a person can name in a questionnaire (#98, R-102): the published ones and the one of the invitation,
 * which staff may choose before it is published.
 */
final class VenueChoiceQuery
{
    /** «Name, Ort», only the name without a town; needs the aliases `v` (venues) and `tw` (towns). */
    public const string LABEL = "v.name || COALESCE(', ' || tw.name, '')";

    /** The published predicate of `InquiryTargetQuery`, or the invitation's own venue. */
    private const string CHOOSABLE = "((v.status = 'published' AND EXISTS (SELECT 1 FROM venue_translations dt WHERE dt.venue_id = v.id AND dt.locale = :default_locale)) OR v.id = CAST(:own AS UUID))";

    public function __construct(
        private readonly Connection $connection,
        private readonly EnabledLocale $enabledLocale,
    ) {
    }

    /**
     * @return list<string> distinct, sorted by name
     */
    public function labels(?string $ownVenueId): array
    {
        $label = self::LABEL;
        $choosable = self::CHOOSABLE;

        return array_map(strval(...), $this->connection->fetchFirstColumn(
            <<<SQL
                SELECT {$label} AS label
                FROM venues v
                LEFT JOIN towns tw ON tw.id = v.town_id
                WHERE {$choosable}
                GROUP BY 1
                ORDER BY MIN(v.name), 1
                SQL,
            ['default_locale' => $this->enabledLocale->default(), 'own' => $ownVenueId],
        ));
    }

    /**
     * The one venue with this label, else the one with this name, in any case. Null for an unknown and an ambiguous
     * text, and for one that Postgres cannot take.
     */
    public function idOf(string $text, ?string $ownVenueId): ?string
    {
        if (!mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            return null;
        }

        $label = self::LABEL;
        $choosable = self::CHOOSABLE;
        $rows = $this->connection->fetchAllAssociative(
            <<<SQL
                SELECT v.id, lower({$label}) = lower(CAST(:text AS TEXT)) AS by_label
                FROM venues v
                LEFT JOIN towns tw ON tw.id = v.town_id
                WHERE {$choosable}
                    AND lower(CAST(:text AS TEXT)) IN (lower({$label}), lower(v.name))
                SQL,
            ['text' => mb_trim($text), 'default_locale' => $this->enabledLocale->default(), 'own' => $ownVenueId],
        );

        $byLabel = array_values(array_filter($rows, static fn (array $row): bool => (bool) $row['by_label']));
        $matches = [] === $byLabel ? $rows : $byLabel;

        return 1 === \count($matches) ? (string) $matches[0]['id'] : null;
    }
}
