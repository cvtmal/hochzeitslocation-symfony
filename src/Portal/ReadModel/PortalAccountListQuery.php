<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Portal\Extension\OrderedPackages;
use App\Portal\ValueObject\EntryScreen;
use App\Portal\ValueObject\PortalAccountFilter;
use App\Portal\ValueObject\PortalAccountState;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The staff list of manager accounts, the last active first: COUNT, one page of accounts, then the entries of that
 * page. The search folds like the CRM lists, over one key of name and address. There is no index on it: a table of a
 * few hundred accounts needs none.
 */
final class PortalAccountListQuery
{
    public const int PER_PAGE = 50;

    /**
     * Every line of every account except «Noch kein Eintrag», which is an account without a line. A published Location
     * is online whatever its review says; one without a review was taken over by a claim.
     */
    private const string ENTRIES = <<<'SQL'
        WITH entries AS (
            SELECT u.id AS portal_user_id, 0 AS part, 'unconfirmed' AS state, NULL::int AS number, NULL::text AS name,
                   NULL::text AS screen, NULL::text AS package, false AS only_requested, NULL::timestamptz AS updated_at, NULL::timestamptz AS created_at
            FROM portal_users u
            WHERE u.email_verified_at IS NULL
            UNION ALL
            SELECT a.portal_user_id, 1,
                   CASE WHEN v.status = 'published' THEN 'online'
                        WHEN s.status IN ('submitted', 'rejected') THEN s.status
                        ELSE 'started' END,
                   v.number, v.name, s.current_screen,
                   CASE WHEN v.status = 'published' THEN v.package
                        ELSE COALESCE(s.requested_package, NULLIF(v.package, 'free'),
                                      CASE WHEN s.status IN ('submitted', 'rejected') THEN 'free' END) END,
                   v.status <> 'published' AND s.status = 'submitted' AND s.requested_package IS NOT NULL AND s.first_submitted_at IS NULL,
                   v.updated_at, NULL
            FROM portal_venue_access a
            JOIN venues v ON v.id = a.venue_id
            LEFT JOIN portal_submissions s ON s.venue_id = v.id
            WHERE a.status = 'active'
            UNION ALL
            SELECT d.portal_user_id, 2, 'started', NULL, d.answers->>'name', d.current_screen, NULL, false, d.updated_at, d.created_at
            FROM portal_entry_drafts d
        )

        SQL;

    private const string SEARCH = <<<'SQL'
        geo_fold_de(:q) <> ''
        AND (geo_search_key(u.first_name || ' ' || u.last_name || ' ' || u.email) LIKE '%' || geo_fold_de(:q) || '%'
             OR geo_search_key(u.first_name || ' ' || u.last_name || ' ' || u.email) LIKE '%' || geo_fold(:q) || '%')
        SQL;

    public function __construct(
        private readonly Connection $connection,
        private readonly OrderedPackages $orders,
    ) {
    }

    public function search(PortalAccountFilter $filter, int $page): PortalAccountPage
    {
        [$where, $parameters] = self::where($filter);

        $total = (int) $this->connection->fetchOne(self::ENTRIES.'SELECT COUNT(*) FROM portal_users u'.$where, $parameters);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        // The URL's page, clamped to what exists: a huge value would overflow the offset into a float.
        $page = min(max(1, $page), $lastPage);

        $rows = $total > 0 ? $this->rows($where, $parameters, ($page - 1) * self::PER_PAGE) : [];

        return new PortalAccountPage($rows, $total, $page, self::PER_PAGE, $lastPage);
    }

    /**
     * @return list<string> the sources that occur, for the filter
     */
    public function sources(): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn(
            'SELECT DISTINCT signup_source FROM portal_users WHERE signup_source IS NOT NULL ORDER BY signup_source',
        ));
    }

    /**
     * @return array{string, array<string, string>}
     */
    private static function where(PortalAccountFilter $filter): array
    {
        $conditions = [];
        $parameters = [];

        if (null !== $filter->q) {
            $conditions[] = self::SEARCH;
            $parameters['q'] = $filter->q;
        }

        if (PortalAccountState::NoEntry === $filter->state) {
            $conditions[] = 'u.id NOT IN (SELECT portal_user_id FROM entries)';
        } elseif (null !== $filter->state) {
            $conditions[] = 'u.id IN (SELECT portal_user_id FROM entries WHERE state = :state)';
            $parameters['state'] = $filter->state->value;
        }

        if (PortalAccountFilter::WITHOUT_SOURCE === $filter->source) {
            $conditions[] = 'u.signup_source IS NULL';
        } elseif (null !== $filter->source) {
            $conditions[] = 'u.signup_source = :source';
            $parameters['source'] = $filter->source;
        }

        return [[] === $conditions ? '' : ' WHERE '.implode(' AND ', $conditions), $parameters];
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return list<PortalAccountRow>
     */
    private function rows(string $where, array $parameters, int $offset): array
    {
        $rows = $this->connection->fetchAllAssociative(
            self::ENTRIES.<<<SQL
                SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.is_active, u.created_at, u.signup_source, u.signup_package,
                       GREATEST(u.created_at, u.last_login_at, e.updated_at) AS last_activity_at
                FROM portal_users u
                LEFT JOIN (SELECT portal_user_id, MAX(updated_at) AS updated_at FROM entries GROUP BY portal_user_id) e ON e.portal_user_id = u.id
                {$where}
                ORDER BY last_activity_at DESC, u.id DESC
                LIMIT :limit OFFSET :offset
                SQL,
            $parameters + ['limit' => self::PER_PAGE, 'offset' => $offset],
            ['limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );
        $entries = $this->entries(array_map(static fn (array $row): string => (string) $row['id'], $rows));

        return array_map(static fn (array $row): PortalAccountRow => new PortalAccountRow(
            (string) $row['id'],
            $row['first_name'].' '.$row['last_name'],
            (string) $row['email'],
            null === $row['phone'] ? null : (string) $row['phone'],
            (bool) $row['is_active'],
            new \DateTimeImmutable((string) $row['created_at']),
            null === $row['signup_source'] ? null : (string) $row['signup_source'],
            null === $row['signup_package'] ? null : Package::from((string) $row['signup_package']),
            new \DateTimeImmutable((string) $row['last_activity_at']),
            $entries[(string) $row['id']] ?? [new PortalAccountEntry(PortalAccountState::NoEntry)],
        ), $rows);
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, non-empty-list<PortalAccountEntry>> by account id
     */
    private function entries(array $ids): array
    {
        $rows = $this->connection->fetchAllAssociative(
            self::ENTRIES.'SELECT portal_user_id, state, number, name, screen, package, only_requested FROM entries WHERE portal_user_id IN (:ids) ORDER BY part, number, created_at',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::STRING],
        );

        $numbers = array_values(array_map(intval(...), array_filter(array_column($rows, 'number'), static fn (mixed $number): bool => null !== $number)));
        $ordered = [] === $numbers ? [] : $this->orders->waiting($numbers);

        $entries = [];
        foreach ($rows as $row) {
            $state = PortalAccountState::from((string) $row['state']);
            $order = $ordered[(int) $row['number']] ?? null;
            $entries[(string) $row['portal_user_id']][] = new PortalAccountEntry(
                $state,
                null === $row['number'] ? null : (int) $row['number'],
                null === $row['name'] ? null : (string) $row['name'],
                // The bookmark stays in the row after the submit, where it says nothing any more.
                PortalAccountState::Started === $state && null !== $row['screen'] ? EntryScreen::from((string) $row['screen']) : null,
                $order ?? (null === $row['package'] ? null : Package::from((string) $row['package'])),
                null !== $order,
                null === $order && (bool) $row['only_requested'],
            );
        }

        return $entries;
    }
}
