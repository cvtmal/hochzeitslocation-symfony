<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Portal\ValueObject\EntryScreen;
use App\Portal\ValueObject\SubmissionStatus;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Where a location's review stands. A location a manager did not enter has no row until its first submit.
 */
final readonly class SubmissionQuery
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(string $venueId): ?SubmissionState
    {
        $row = $this->connection->fetchAssociative('SELECT status, reject_reason, requested_package, first_submitted_at FROM portal_submissions WHERE venue_id = ?', [$venueId]);

        if (false === $row) {
            return null;
        }

        return new SubmissionState(
            SubmissionStatus::from((string) $row['status']),
            null === $row['reject_reason'] ? null : (string) $row['reject_reason'],
            null === $row['requested_package'] ? null : Package::from((string) $row['requested_package']),
            null === $row['first_submitted_at'] ? null : new \DateTimeImmutable((string) $row['first_submitted_at']),
        );
    }

    /**
     * Where the entry flow goes on (#97); null for a location without a row and for one whose screen is not known.
     */
    public function currentScreen(string $venueId): ?EntryScreen
    {
        $screen = $this->connection->fetchOne('SELECT current_screen FROM portal_submissions WHERE venue_id = ?', [$venueId]);

        return \is_string($screen) ? EntryScreen::from($screen) : null;
    }

    /**
     * @param list<int> $numbers
     *
     * @return array<int, SubmissionStatus> by venue number
     */
    public function statuses(array $numbers): array
    {
        if ([] === $numbers) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT v.number, s.status FROM portal_submissions s JOIN venues v ON v.id = s.venue_id WHERE v.number IN (?)',
            [$numbers],
            [ArrayParameterType::INTEGER],
        );

        $statuses = [];
        foreach ($rows as $row) {
            $statuses[(int) $row['number']] = SubmissionStatus::from((string) $row['status']);
        }

        return $statuses;
    }
}
