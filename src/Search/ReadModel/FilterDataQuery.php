<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Shared\Translation\EnabledLocale;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Whether a filter has anything to filter on: at least one published venue, by ListingSql's
 * definition, that carries the data. A control shows when it has data or is active (the caller
 * adds what is active, or a hidden active value would be dropped on the next submit), and it
 * comes back by itself once a venue has the data. Not faceted: other active filters hide nothing.
 *
 * One flags statement and one terms statement per request, however many filters are asked;
 * tagged kernel.reset by autoconfiguration, so a long-running worker asks again.
 */
final class FilterDataQuery implements ResetInterface
{
    /** The `access.*` and `price.*` keys are built from SearchCriteria::ACCESS and ::PRICES, because each needs a bound value. */
    private const FILTERS = [
        // The radius search measures from the venue's own coordinates, so a canton-only venue with a pin is found.
        'place' => 'v.lat IS NOT NULL AND v.lng IS NOT NULL',
        // Radius 0 matches the venue's town or ZIP; without a venue that has a town it would match nothing.
        'town' => 'v.town_id IS NOT NULL',
        'curfew' => 'v.has_curfew = FALSE',
        'party' => ListingSql::PARTY,
        'kids' => ListingSql::KIDS,
        // D-035: a Gratis venue's menu price is not shown, so it is no filter value either.
        'menu' => 'v.menu_from_rappen IS NOT NULL AND '.ListingSql::SHOWS_PRICES,
    ];

    /** @var array<string, bool>|null */
    private ?array $answers = null;

    /** @var array<string, array<string, bool>>|null TermGroup value → code → has data, in vocabulary order */
    private ?array $terms = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly EnabledLocale $enabledLocale,
    ) {
    }

    /**
     * @throws \InvalidArgumentException for a filter that does not exist: a template's typo
     */
    public function has(string $filter): bool
    {
        $this->answers ??= $this->loadAnswers();

        return $this->answers[$filter] ?? throw new \InvalidArgumentException(\sprintf('Unknown filter "%s".', $filter));
    }

    /**
     * The group's codes that have data or are active, in vocabulary order (position). A kind
     * has data when it is a published venue's Haupt-Art or one of its weitere Arten; the ceremony
     * free_ceremony when a venue has it drinnen or draussen (ListingSql::FREE_CEREMONY); an alias
     * code (SearchCriteria::ALIAS_CODES) when a venue matches ListingSql::alias(), at its place of
     * aliasBefore(). A group that is not a listing filter has none.
     *
     * @param list<string> $active
     *
     * @return list<string>
     */
    public function terms(TermGroup $group, array $active = []): array
    {
        $this->terms ??= $this->loadTerms();

        $codes = [];
        foreach ($this->terms[$group->value] ?? [] as $code => $hasData) {
            if ($hasData || \in_array($code, $active, true)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    public function flagsStatement(): SqlStatement
    {
        $published = new ListingSql(SearchCriteria::none(), $this->enabledLocale->default());
        $params = $published->params;
        foreach (SearchCriteria::ACCESS as $access) {
            $params['km_'.$access->value] = $access->maxDistanceKm();
        }
        foreach (SearchCriteria::PRICES as $price) {
            $params['price_'.$price->value] = $price->value;
        }

        $columns = array_map(
            static fn (string $predicate): string => "EXISTS (SELECT 1 FROM {$published->from} WHERE {$published->where} AND {$predicate})",
            $this->predicates(),
        );

        return new SqlStatement('SELECT '.implode(",\n", $columns), $params, $published->types);
    }

    public function termsStatement(): SqlStatement
    {
        $published = new ListingSql(SearchCriteria::none(), $this->enabledLocale->default());
        $freeCeremony = ListingSql::FREE_CEREMONY;

        $params = $published->params + ['groups' => array_map(static fn (TermGroup $group): string => $group->value, array_values(SearchCriteria::PARAMS))];
        $types = $published->types + ['groups' => ArrayParameterType::STRING];
        $aliases = '';
        $n = 0;
        foreach (SearchCriteria::ALIAS_CODES as $group => $codes) {
            foreach ($codes as $code) {
                $key = 'alias_'.$n++;
                $predicate = ListingSql::alias(TermGroup::from($group), $code);
                $params += [$key.'_group' => $group, $key.'_code' => $code, $key.'_before' => self::aliasBefore($group, $code)];
                $aliases .= <<<SQL

                    UNION ALL
                    SELECT CAST(:{$key}_group AS VARCHAR), CAST(:{$key}_code AS VARCHAR), COALESCE((
                        SELECT a.position - 0.5 FROM taxonomy_terms a WHERE a.term_group = :{$key}_group AND a.code = :{$key}_before
                    ), 1000000), EXISTS (
                        SELECT 1 FROM {$published->from} WHERE {$predicate} AND {$published->where}
                    )
                    SQL;
            }
        }

        return new SqlStatement(
            <<<SQL
                SELECT term_group, code, has_data FROM (
                    SELECT t.term_group, t.code, CAST(t.position AS NUMERIC) AS sort, EXISTS (
                        SELECT 1 FROM venue_terms x JOIN {$published->from} ON v.id = x.venue_id
                        WHERE x.term_group = t.term_group AND x.term_code = t.code AND {$published->where}
                    ) OR (t.term_group = 'kind' AND EXISTS (
                        SELECT 1 FROM {$published->from} WHERE v.main_kind = t.code AND {$published->where}
                    )) OR (t.term_group = 'ceremony' AND t.code = 'free_ceremony' AND EXISTS (
                        SELECT 1 FROM {$published->from} WHERE {$freeCeremony} AND {$published->where}
                    )) AS has_data
                    FROM taxonomy_terms t
                    WHERE t.term_group IN (:groups){$aliases}
                ) terms
                ORDER BY term_group, sort
                SQL,
            $params,
            $types,
        );
    }

    public function reset(): void
    {
        $this->answers = null;
        $this->terms = null;
    }

    /**
     * The code an alias's chip comes before: the place the deleted term had in the vocabulary (#83).
     * Without that code (or without an entry) the alias comes last in its group.
     */
    private static function aliasBefore(string $group, string $code): string
    {
        return match ($group.'.'.$code) {
            'amenity.external_caterers' => 'corkage',
            default => '',
        };
    }

    /**
     * @return array<string, string> filter key → predicate on `v`
     */
    private function predicates(): array
    {
        $predicates = [];
        foreach (SearchCriteria::ACCESS as $access) {
            $predicates['access.'.$access->value] = \sprintf('v.%s <= :km_%s', ListingSql::accessColumn($access), $access->value);
        }
        foreach (SearchCriteria::PRICES as $price) {
            $predicates['price.'.$price->value] = 'v.price_level = :price_'.$price->value.' AND '.ListingSql::SHOWS_PRICES;
        }

        return $predicates + self::FILTERS;
    }

    /**
     * @return array<string, bool>
     */
    private function loadAnswers(): array
    {
        $statement = $this->flagsStatement();
        $row = $this->connection->fetchNumeric($statement->sql, $statement->params, $statement->types);
        \assert(false !== $row);

        return array_map(static fn (mixed $flag): bool => true === $flag, array_combine(array_keys($this->predicates()), $row));
    }

    /**
     * @return array<string, array<string, bool>>
     */
    private function loadTerms(): array
    {
        $statement = $this->termsStatement();

        $terms = [];
        foreach ($this->connection->fetchAllAssociative($statement->sql, $statement->params, $statement->types) as $row) {
            \assert(\is_string($row['term_group']) && \is_string($row['code']));
            if (SearchCriteria::offers(TermGroup::from($row['term_group']), $row['code'])) {
                $terms[$row['term_group']][$row['code']] = true === $row['has_data'];
            }
        }

        return $terms;
    }
}
