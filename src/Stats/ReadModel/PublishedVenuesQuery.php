<?php

declare(strict_types=1);

namespace App\Stats\ReadModel;

use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;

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
                SELECT COUNT(*) FILTER (WHERE package = :premium) AS premium,
                       COUNT(*) FILTER (WHERE package = :standard) AS standard,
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
            (int) ($row['free'] ?? 0),
            (int) ($row['new'] ?? 0),
        );
    }
}
