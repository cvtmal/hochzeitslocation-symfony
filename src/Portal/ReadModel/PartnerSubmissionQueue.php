<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Media\MediaPaths;
use App\Media\ValueObject\ImageFormat;
use App\Portal\ValueObject\PartnerCategory;
use App\Portal\ValueObject\PartnerLinkState;
use App\Portal\ValueObject\PartnerStatus;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Uid\Uuid;

/**
 * The partner submissions for staff (#84, R-51), one status at a time, newest first, and the count beside "Partner"
 * in the sidebar.
 */
final class PartnerSubmissionQueue
{
    public const int PER_PAGE = 50;

    /** The nightly link check's batch: at 20 s a site at worst, a run stays near an hour. */
    public const int LINK_CHECK_LIMIT = 200;

    private const string ROWS = <<<'SQL'
        SELECT p.id, p.name, p.website, p.email, p.category, p.venue_kind, r.name AS region_name, p.submitted_at,
               p.link_state, p.link_checked_at, p.status
        FROM partner_submissions p
        LEFT JOIN regions r ON r.id = p.region_id
        WHERE p.status = :status
        ORDER BY p.submitted_at DESC, p.id DESC
        LIMIT :limit OFFSET :offset
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @param int $page from 1; a page past the end is empty
     *
     * @return list<PartnerSubmissionRow>
     */
    public function byStatus(PartnerStatus $status, int $page): array
    {
        $rows = $this->connection->fetchAllAssociative(
            self::ROWS,
            ['status' => $status->value, 'limit' => self::PER_PAGE, 'offset' => (max(1, $page) - 1) * self::PER_PAGE],
            ['limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );

        return array_map(static fn (array $row): PartnerSubmissionRow => new PartnerSubmissionRow(
            (string) $row['id'],
            (string) $row['name'],
            (string) $row['website'],
            (string) $row['email'],
            PartnerCategory::from((string) $row['category']),
            null === $row['venue_kind'] ? null : VenueKind::from((string) $row['venue_kind']),
            null === $row['region_name'] ? null : (string) $row['region_name'],
            MediaPaths::partnerLogoUrl((string) $row['id'], 360, ImageFormat::Jpeg),
            new \DateTimeImmutable((string) $row['submitted_at']),
            null === $row['link_state'] ? null : PartnerLinkState::from((string) $row['link_state']),
            null === $row['link_checked_at'] ? null : new \DateTimeImmutable((string) $row['link_checked_at']),
            PartnerStatus::from((string) $row['status']),
        ), $rows);
    }

    public function count(PartnerStatus $status): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM partner_submissions WHERE status = ?', [$status->value]);
    }

    /**
     * The status of one submission, null when there is none: the queue reads it before a decision, so a second
     * click dispatches nothing and leaves no second audit row.
     */
    public function status(string $id): ?PartnerStatus
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $status = $this->connection->fetchOne('SELECT status FROM partner_submissions WHERE id = ?', [$id]);

        return false === $status ? null : PartnerStatus::from((string) $status);
    }

    /**
     * The partners the nightly link check visits (#84): every one not rejected, never checked first, then the
     * least recently checked, then the oldest submission.
     *
     * @return list<array{id: string, website: string}>
     */
    public function dueForLinkCheck(int $limit = self::LINK_CHECK_LIMIT): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT id, website FROM partner_submissions WHERE status <> 'rejected'
             ORDER BY link_checked_at ASC NULLS FIRST, submitted_at ASC, id ASC LIMIT :limit",
            ['limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );

        return array_map(
            static fn (array $row): array => ['id' => (string) $row['id'], 'website' => (string) $row['website']],
            $rows,
        );
    }
}
