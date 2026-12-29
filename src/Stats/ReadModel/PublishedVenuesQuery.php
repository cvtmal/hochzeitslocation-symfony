<?php

declare(strict_types=1);

namespace App\Stats\ReadModel;

use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;

/**
 * Premium and Standard count the bought packages only; a package the venue was given (issue #23) is no sale and
 * counts as `granted`, whichever package it is.
 */
final class PublishedVenuesQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function newSince(\DateTimeImmutable $since): PublishedVenues
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT COUNT(*) FILTER (WHERE package = :premium AND NOT package_granted) AS premium,
                       COUNT(*) FILTER (WHERE package = :standard AND NOT package_granted) AS standard,
                       COUNT(*) FILTER (WHERE package_granted) AS granted,
                       COUNT(*) FILTER (WHERE package = :free) AS free,
                       COUNT(*) FILTER (WHERE created_at >= :since) AS new
                FROM venues
                WHERE status = :published
                SQL,
            [
                'premium' => Package::Premium->value,
                'standard' => Package::Standard->value,
                'free' => Package::Free->value,
                'since' => $since->format('Y-m-d H:i:sP'),
                'published' => VenueStatus::Published->value,
            ],
        );

        return new PublishedVenues(
            (int) ($row['premium'] ?? 0),
            (int) ($row['standard'] ?? 0),
            (int) ($row['granted'] ?? 0),
            (int) ($row['free'] ?? 0),
            (int) ($row['new'] ?? 0),
        );
    }
}
