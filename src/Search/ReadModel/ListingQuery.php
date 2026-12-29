<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Shared\Translation\EnabledLocale;
use App\Shared\Translation\TranslationJoin;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\VenuePlace;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * The venue listing (LP-1…LP-4): one page of cards and the total, in at most three queries
 * (cards, their photos, the count; two when the page is empty).
 *
 * Order (S6): package first (Premium, Standard, Gratis), then a shuffle that is stable for a day and changes with the date
 * (md5 of the venue id and today's date in Europe/Zurich), then the id so the order is total.
 * The ORDER BY is written once, in statementFor(): results(), first(), all(), top() and heads() share it.
 */
final class ListingQuery
{
    public const PER_PAGE = 48;
    private const PHOTOS_PER_CARD = 8;

    /**
     * The columns of a card and the join to its town, shared by every card query so that they
     * cannot drift. The town is optional (#21), hence the LEFT JOIN, in one place for both.
     * The styles (#59) are a correlated sub-select, not a query of their own: codes match
     * `^[a-z][a-z0-9_]*$`, so the comma separates them safely, in vocabulary order.
     * `expert_recommended` (#22) needs `:today`, see today().
     */
    private const CARD_COLUMNS = <<<'SQL'
        v.id, v.number, v.name, v.package, v.award, v.capacity_min, v.capacity_max,
            tw.name AS town_name, v.canton_code, t.region, t.slug, t.summary, v.price_level, t.ambience,
            v.main_kind,
            (SELECT COALESCE(string_agg(st.term_code, ',' ORDER BY tt.position), '')
               FROM venue_terms st
               JOIN taxonomy_terms tt ON tt.term_group = st.term_group AND tt.code = st.term_code
              WHERE st.venue_id = v.id AND st.term_group = 'style') AS styles,
        SQL.' '.ExpertReportQuery::VENUE_IS_RECOMMENDED.' AS expert_recommended';
    private const CARD_TOWN_JOIN = 'LEFT JOIN towns tw ON tw.id = v.town_id';

    public function __construct(
        private readonly Connection $connection,
        private readonly TranslationJoin $translationJoin,
        private readonly EnabledLocale $enabledLocale,
        private readonly ClockInterface $clock,
    ) {
    }

    public function results(SearchCriteria $criteria, string $locale): ListingPage
    {
        $statement = $this->cardStatement($criteria, $locale);
        $rows = $this->connection->fetchAllAssociative($statement->sql, $statement->params, $statement->types);

        return ListingPage::of($this->cards($rows, $locale), $this->count($criteria), $criteria->page, self::PER_PAGE);
    }

    /**
     * Every match on one page, in results()'s order, for a landing page (S21: no pagination).
     * `$criteria->page` is not read. Two queries (cards, their photos), one for an empty set:
     * the total is the number of cards, so there is no count query.
     */
    public function all(SearchCriteria $criteria, string $locale, int $photosPerCard = 1): ListingPage
    {
        $statement = $this->statementFor($criteria, $locale, null);
        $rows = $this->connection->fetchAllAssociative($statement->sql, $statement->params, $statement->types);
        $cards = $this->cards($rows, $locale, $photosPerCard);

        return ListingPage::of($cards, \count($cards), 1, max(1, \count($cards)));
    }

    /**
     * The first `$limit` matches in results()'s order with one photo per card, and the total of
     * every match, for a guide's venue list (#80, P3). `$criteria->page` is not read. Three
     * queries (cards, their photos, the count), two when nothing matches.
     */
    public function top(SearchCriteria $criteria, int $limit, string $locale): ListingPage
    {
        $statement = $this->statementFor($criteria->withPage(1), $locale, $limit);
        $rows = $this->connection->fetchAllAssociative($statement->sql, $statement->params, $statement->types);

        return ListingPage::of($this->cards($rows, $locale, 1), $this->count($criteria), 1, $limit);
    }

    /**
     * The first venues of the unfiltered listing: results()'s order, there is no second one
     * (HP-4, the home page's Spotlight). Two queries, one when no venue is published.
     *
     * @return list<ListingCard>
     */
    public function first(int $limit, int $photosPerCard, string $locale): array
    {
        $statement = $this->statementFor(SearchCriteria::none(), $locale, $limit);
        $rows = $this->connection->fetchAllAssociative($statement->sql, $statement->params, $statement->types);

        return $this->cards($rows, $locale, $photosPerCard);
    }

    /**
     * The first `$limit` matches of each selection in results()'s order, one photo per card, for
     * the home page's rows. `$criteria->page` is not read. One query per selection and one for all
     * photos, no counts; a selection without a match keeps its key with an empty list.
     *
     * @param array<string, SearchCriteria> $selections
     *
     * @return array<string, list<ListingCard>> under the selections' keys, in their order
     */
    public function heads(array $selections, int $limit, string $locale): array
    {
        $rows = [];
        foreach ($selections as $key => $criteria) {
            $statement = $this->statementFor($criteria->withPage(1), $locale, $limit);
            $rows[$key] = $this->connection->fetchAllAssociative($statement->sql, $statement->params, $statement->types);
        }
        $cards = $this->cards(array_merge(...array_values($rows)), $locale, 1);

        $heads = [];
        $offset = 0;
        foreach ($rows as $key => $matches) {
            $heads[$key] = \array_slice($cards, $offset, \count($matches));
            $offset += \count($matches);
        }

        return $heads;
    }

    /**
     * The published venues among the given numbers, in the given order (the Merkliste's saved
     * order). Unknown and unpublished numbers are left out, so the caller can see what is stale.
     * Two queries, none for an empty list. #52 asks for one photo per card.
     *
     * @param list<int> $numbers
     *
     * @return list<ListingCard>
     */
    public function cardsByNumbers(array $numbers, string $locale, int $photosPerCard = self::PHOTOS_PER_CARD): array
    {
        if ([] === $numbers) {
            return [];
        }

        $filter = new ListingSql(SearchCriteria::none(), $this->enabledLocale->default());
        $translation = $this->translationJoin->localized('venue_translations', 'venue_id', 'v.id', 't');
        $columns = self::CARD_COLUMNS;
        $townJoin = self::CARD_TOWN_JOIN;

        $rows = $this->connection->fetchAllAssociative(
            <<<SQL
                SELECT {$columns}
                FROM {$filter->from}
                {$townJoin}
                {$translation}
                WHERE {$filter->where} AND v.number IN (:numbers)
                SQL,
            $filter->params + $this->translationJoin->parameters($locale) + ['numbers' => $numbers, 'today' => $this->today()],
            $filter->types + ['numbers' => ArrayParameterType::INTEGER],
        );

        $position = array_flip($numbers);
        usort($rows, static function (array $a, array $b) use ($position): int {
            \assert(\is_int($a['number']) && \is_int($b['number']));

            return $position[$a['number']] <=> $position[$b['number']];
        });

        return $this->cards($rows, $locale, $photosPerCard);
    }

    public function count(SearchCriteria $criteria): int
    {
        $statement = $this->countStatement($criteria);
        $count = $this->connection->fetchOne($statement->sql, $statement->params, $statement->types);
        \assert(\is_int($count));

        return $count;
    }

    public function cardStatement(SearchCriteria $criteria, string $locale): SqlStatement
    {
        return $this->statementFor($criteria, $locale, self::PER_PAGE);
    }

    /**
     * The card statement of every caller, so the order has one place. A null limit means every
     * match: no LIMIT, no OFFSET, and the criteria's page is not read.
     */
    private function statementFor(SearchCriteria $criteria, string $locale, ?int $limit): SqlStatement
    {
        $filter = new ListingSql($criteria, $this->enabledLocale->default());
        $translation = $this->translationJoin->localized('venue_translations', 'venue_id', 'v.id', 't');
        $columns = self::CARD_COLUMNS;
        $townJoin = self::CARD_TOWN_JOIN;
        $window = null === $limit ? '' : 'LIMIT :limit OFFSET :offset';
        $paging = null === $limit ? [] : ['limit' => $limit, 'offset' => ($criteria->page - 1) * self::PER_PAGE];

        $sql = <<<SQL
            {$filter->with}
            SELECT {$columns}
            FROM {$filter->from}
            {$townJoin}
            {$translation}
            WHERE {$filter->where}
            ORDER BY v.package_rank, md5(v.id::text || :seed), v.id
            {$window}
            SQL;

        return new SqlStatement(
            $sql,
            $filter->params + $this->translationJoin->parameters($locale) + ['seed' => $this->today(), 'today' => $this->today()] + $paging,
            $filter->types,
        );
    }

    public function countStatement(SearchCriteria $criteria): SqlStatement
    {
        $filter = new ListingSql($criteria, $this->enabledLocale->default());

        return new SqlStatement(
            <<<SQL
                {$filter->with}
                SELECT count(*) FROM {$filter->from}
                WHERE {$filter->where}
                SQL,
            $filter->params,
            $filter->types,
        );
    }

    /**
     * Today's date in Europe/Zurich: the seed of the day's order (S6), and the day a report's
     * `published_on` is compared with.
     */
    private function today(): string
    {
        return GuideQuery::date($this->clock->now());
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<ListingCard>
     */
    private function cards(array $rows, string $locale, int $photosPerCard = self::PHOTOS_PER_CARD): array
    {
        $numbers = [];
        $packages = [];
        foreach ($rows as $row) {
            \assert(\is_string($row['id']));
            \assert(\is_int($row['number']));
            \assert(\is_string($row['package']));
            $numbers[$row['id']] = $row['number'];
            $packages[$row['id']] = Package::from($row['package']);
        }
        $photos = [] === $numbers ? [] : $this->photos($numbers, $packages, $locale, $photosPerCard);

        return array_map(fn (array $row): ListingCard => $this->card($row, $photos), $rows);
    }

    /**
     * The first venue-level photos (room photos belong to the room cards) per venue, at most
     * the caller's limit and never more than the venue's package shows on its profile (S19).
     * The per-venue limits come from Package::photoLimit() and are bound, never compared in SQL.
     *
     * @param array<string, int>     $numbers  venue id → venue number
     * @param array<string, Package> $packages venue id → package
     *
     * @return array<string, list<CardPhoto>> venue id → photos in position order
     */
    private function photos(array $numbers, array $packages, string $locale, int $limit): array
    {
        $translation = $this->translationJoin->localized('venue_photo_translations', 'venue_photo_id', 'p.id', 'pt');

        $limits = [];
        foreach (array_keys($numbers) as $id) {
            $limits[] = min($limit, $packages[$id]->photoLimit() ?? $limit);
        }

        $rows = $this->connection->fetchAllAssociative(
            <<<SQL
                SELECT ids.venue_id, to_jsonb(p) AS photo, pt.alt
                FROM unnest(ARRAY[:ids]::uuid[], ARRAY[:limits]::int[]) AS ids(venue_id, lim)
                CROSS JOIN LATERAL (
                    SELECT vp.* FROM venue_photos vp
                    WHERE vp.venue_id = ids.venue_id AND vp.room_id IS NULL
                    ORDER BY vp.position
                    LIMIT ids.lim
                ) p
                {$translation}
                ORDER BY ids.venue_id, p.position
                SQL,
            ['ids' => array_keys($numbers), 'limits' => $limits] + $this->translationJoin->parameters($locale),
            ['ids' => ArrayParameterType::STRING, 'limits' => ArrayParameterType::INTEGER],
        );

        $photos = [];
        foreach ($rows as $row) {
            \assert(\is_string($row['venue_id']));
            \assert(\is_string($row['photo']));
            \assert(null === $row['alt'] || \is_string($row['alt']));
            $photo = json_decode($row['photo'], true, 512, \JSON_THROW_ON_ERROR);
            \assert(\is_array($photo));
            $photos[$row['venue_id']][] = CardPhoto::fromRow($numbers[$row['venue_id']], $photo, $row['alt']);
        }

        return $photos;
    }

    /**
     * @param array<string, mixed>           $row
     * @param array<string, list<CardPhoto>> $photos
     */
    private function card(array $row, array $photos): ListingCard
    {
        \assert(\is_string($row['id']));
        \assert(\is_int($row['number']));
        \assert(\is_string($row['slug']));
        \assert(\is_string($row['name']));
        \assert(\is_string($row['package']));
        \assert(null === $row['award'] || \is_string($row['award']));
        \assert(null === $row['capacity_min'] || \is_int($row['capacity_min']));
        \assert(\is_int($row['capacity_max']));
        \assert(null === $row['town_name'] || \is_string($row['town_name']));
        \assert(null === $row['canton_code'] || \is_string($row['canton_code']));
        \assert(null === $row['region'] || \is_string($row['region']));
        \assert(\is_string($row['summary']));
        \assert(null === $row['price_level'] || \is_string($row['price_level']));
        \assert(null === $row['ambience'] || \is_string($row['ambience']));
        \assert(null === $row['main_kind'] || \is_string($row['main_kind']));
        \assert(\is_string($row['styles']));
        \assert(\is_bool($row['expert_recommended']));

        return new ListingCard(
            $row['id'],
            $row['number'],
            $row['slug'],
            $row['name'],
            Package::from($row['package']),
            null === $row['award'] ? null : Award::from($row['award']),
            $row['capacity_min'],
            $row['capacity_max'],
            VenuePlace::of($row['town_name'], $row['canton_code'], $row['region']),
            $row['summary'],
            null === $row['price_level'] ? null : PriceLevel::from($row['price_level']),
            $row['ambience'],
            $row['main_kind'],
            '' === $row['styles'] ? [] : explode(',', $row['styles']),
            $photos[$row['id']] ?? [],
            $row['expert_recommended'],
        );
    }
}
