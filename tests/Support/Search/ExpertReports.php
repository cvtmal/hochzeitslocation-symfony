<?php

declare(strict_types=1);

namespace App\Tests\Support\Search;

use App\Venues\Entity\Venue;
use Doctrine\DBAL\Connection;

/**
 * Erfahrungsberichte (#22) by SQL, for tests of what a venue shows of them. The test rolls back.
 */
final class ExpertReports
{
    /**
     * A report about the venue by the author "DJ Junus" (created once), with the slug as its h1.
     *
     * @param string|null $publishedOn `Y-m-d`, null for a draft
     */
    public static function insert(Connection $connection, Venue $venue, ?string $publishedOn, string $slug = 'bericht', ?string $quote = null, ?string $videoUrl = null): void
    {
        $connection->executeStatement("INSERT INTO authors (id, slug, name, role) VALUES (uuidv7(), 'dj-junus', 'DJ Junus', 'Hochzeits-DJ') ON CONFLICT (slug) DO NOTHING");
        $connection->executeStatement(
            "INSERT INTO expert_reports (id, slug, h1, quote, video_url, author_id, published_on, venue_id) SELECT uuidv7(), ?, ?, ?, ?, a.id, ?, ? FROM authors a WHERE a.slug = 'dj-junus'",
            [$slug, $slug, $quote, $videoUrl, $publishedOn, $venue->id()],
        );
    }

    /**
     * Today in Europe/Zurich, as the pages compare it.
     */
    public static function day(string $modify = 'today'): string
    {
        return (new \DateTimeImmutable($modify, new \DateTimeZone('Europe/Zurich')))->format('Y-m-d');
    }
}
