<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use Doctrine\DBAL\Connection;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The counts beside "Prüfung" in the sidebar: the open access requests and the locations that wait for staff. The
 * dashboard widget reuses the first, so a page runs the statement at most once. The partner submissions that wait
 * (#84, "Partner" in the sidebar) ride on the same statement, so that badge costs no query of its own.
 *
 * @phpstan-type Counts array{requests: int, submissions: int, partners: int}
 */
final class PortalAccessRequestBadge implements ResetInterface
{
    private const string COUNTS = <<<'SQL'
        SELECT (SELECT COUNT(*) FROM portal_venue_access WHERE status = 'pending') AS requests,
               (SELECT COUNT(*) FROM portal_submissions s JOIN venues v ON v.id = s.venue_id
                WHERE s.status = 'submitted' AND v.status = 'unpublished') AS submissions,
               (SELECT COUNT(*) FROM partner_submissions WHERE status = 'submitted') AS partners
        SQL;

    /** @var Counts|null */
    private ?array $counts = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * The access requests alone: the widget's total stays theirs.
     */
    public function count(): int
    {
        return $this->counts()['requests'];
    }

    public function submissions(): int
    {
        return $this->counts()['submissions'];
    }

    /**
     * The partner submissions that wait for a decision; not part of total().
     */
    public function partners(): int
    {
        return $this->counts()['partners'];
    }

    public function total(): int
    {
        return $this->count() + $this->submissions();
    }

    public function reset(): void
    {
        $this->counts = null;
    }

    /**
     * At most one statement per request.
     *
     * @return Counts
     */
    private function counts(): array
    {
        if (null === $this->counts) {
            $row = $this->connection->fetchAssociative(self::COUNTS);
            \assert(false !== $row);
            $this->counts = [
                'requests' => (int) $row['requests'],
                'submissions' => (int) $row['submissions'],
                'partners' => (int) $row['partners'],
            ];
        }

        return $this->counts;
    }
}
