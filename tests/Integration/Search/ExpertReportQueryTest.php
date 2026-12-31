<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Factory\VenueFactory;
use App\Search\ReadModel\AuthorQuery;
use App\Search\ReadModel\AuthorSummary;
use App\Search\ReadModel\ExpertReportQuery;
use App\Search\ReadModel\ExpertReportSummary;
use App\Search\ReadModel\VenueExpertReport;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The public Erfahrungsbericht read model (#22) against `app_test`: what is published, the order,
 * the fields, an author's reports, and an author who has only reports.
 */
final class ExpertReportQueryTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    private const string DJ = '01890000-0000-7000-8000-000000000001';
    private const string PHOTOGRAPHER = '01890000-0000-7000-8000-000000000002';
    private const string DRAFTS_ONLY = '01890000-0000-7000-8000-000000000003';
    private const string COVER = '01890000-0000-7000-8000-0000000000f1';

    /** 15 June 2026, 10:00 in Zurich. */
    private const string TODAY = '2026-06-15 08:00:00+00:00';

    private int $venueNumber;

    public function test_drafts_and_future_reports_are_hidden_and_the_newest_is_first(): void
    {
        $this->seed();
        $query = new ExpertReportQuery($this->connection);

        self::assertSame(['heute', 'gestern-a', 'gestern-b'], $this->slugs($query->published($this->today())));
        foreach (['entwurf', 'morgen', 'gibt-es-nicht'] as $slug) {
            self::assertNull($query->bySlug($slug, $this->today()), $slug);
        }
        // 23:30 UTC on 15 June is already 16 June in Zurich.
        self::assertNotNull($query->bySlug('morgen', new \DateTimeImmutable('2026-06-15 23:30:00+00:00')));
        self::assertSame(['gestern-a', 'gestern-b', 'heute'], array_column($query->sitemap($this->today()), 'slug'));
    }

    public function test_a_report_carries_its_fields(): void
    {
        $this->seed();

        $report = (new ExpertReportQuery($this->connection))->bySlug('heute', $this->today());

        self::assertNotNull($report);
        self::assertSame(['Titel', 'Meta', 'Heute', 'Intro', 'Text'], [$report->title, $report->metaDescription, $report->h1, $report->intro, $report->body]);
        self::assertSame('https://vimeo.com/76979871', $report->video?->url());
        self::assertSame($this->venueNumber, $report->venueNumber);
        self::assertSame('2026-06-15 00:00 Europe/Zurich', $report->publishedOn->format('Y-m-d H:i e'));
        self::assertSame(['dj', 'DJ Junus', 'Hochzeits-DJ', 'https://example.ch/dj'], [$report->author->slug, $report->author->name, $report->author->role, $report->author->linkUrl]);
        self::assertNotNull($report->cover);
        $share = $report->cover->shareImage();
        self::assertSame(['/media/articles/'.self::COVER.'-1280.jpg', 1280, 640], [$share->url, $share->width, $share->height]);

        $bare = (new ExpertReportQuery($this->connection))->bySlug('gestern-b', $this->today());
        self::assertNotNull($bare);
        self::assertSame([null, null, null, null], [$bare->title, $bare->video, $bare->cover, $bare->author->linkUrl]);
    }

    public function test_a_venues_published_reports_newest_first(): void
    {
        $this->seed();
        $this->connection->executeStatement("UPDATE expert_reports SET quote = 'Voll bis zum Schluss.' WHERE slug = 'gestern-a'");
        $query = new ExpertReportQuery($this->connection);

        $reports = $query->forVenue($this->venueNumber, $this->today());

        self::assertSame(['heute', 'gestern-a', 'gestern-b'], array_map(static fn (VenueExpertReport $report): string => $report->slug, $reports));
        self::assertSame(['Heute', null, true, 'DJ Junus', 'Hochzeits-DJ'], [$reports[0]->h1, $reports[0]->quote, $reports[0]->hasVideo, $reports[0]->authorName, $reports[0]->authorRole]);
        self::assertSame(self::COVER, $reports[0]->cover?->basename);
        self::assertSame(['Voll bis zum Schluss.', null, false], [$reports[1]->quote, $reports[1]->cover, $reports[1]->hasVideo]);
        self::assertSame([], $query->forVenue(VenueFactory::createOne()->number(), $this->today()));
    }

    public function test_a_cover_of_another_shape_is_no_cover(): void
    {
        $this->seed();
        $this->connection->executeStatement("UPDATE expert_reports SET cover = '{\"basename\": \"x\", \"width\": 0}' WHERE slug = 'heute'");

        self::assertNull((new ExpertReportQuery($this->connection))->bySlug('heute', $this->today())?->cover);
    }

    public function test_an_author_with_only_reports_is_listed_and_one_with_drafts_is_not(): void
    {
        $this->seed();
        $reports = new ExpertReportQuery($this->connection);
        $authors = new AuthorQuery($this->connection);

        self::assertSame(['heute', 'gestern-a'], $this->slugs($reports->byAuthor('dj', $this->today())));
        self::assertSame([], $reports->byAuthor('nur-entwuerfe', $this->today()));
        self::assertSame(['dj', 'foto'], array_map(static fn (AuthorSummary $author): string => $author->slug, $authors->withPublishedArticles($this->today())));
        $sitemap = $authors->sitemap($this->today());
        self::assertSame(['dj', 'foto'], array_column($sitemap, 'slug'));
        self::assertSame('2026-06-14', $sitemap[0]['updatedAt']->format('Y-m-d'));
    }

    public function test_by_id_finds_a_draft_with_todays_date_a_future_report_with_its_own_and_no_unknown_id(): void
    {
        $this->seed();
        $query = new ExpertReportQuery($this->connection);
        $byId = function (string $slug) use ($query) {
            $id = $this->connection->fetchOne('SELECT id FROM expert_reports WHERE slug = ?', [$slug]);
            self::assertIsString($id);

            return $query->byId($id, $this->today());
        };

        self::assertSame('2026-06-15', $byId('entwurf')?->publishedOn->format('Y-m-d'));
        self::assertSame('2026-06-16', $byId('morgen')?->publishedOn->format('Y-m-d'));
        self::assertNotNull($byId('heute'));
        self::assertEquals($query->bySlug('heute', $this->today()), $byId('heute'));
        self::assertNull($query->byId('01890000-0000-7000-8000-00000000ffff', $this->today()));
        self::assertNull($query->bySlug('entwurf', $this->today()));
    }

    private function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::TODAY);
    }

    /**
     * @param list<ExpertReportSummary> $reports
     *
     * @return list<string>
     */
    private function slugs(array $reports): array
    {
        return array_map(static fn (ExpertReportSummary $report): string => $report->slug, $reports);
    }

    private function seed(): void
    {
        $venue = VenueFactory::createOne();
        $this->venueNumber = $venue->number();
        foreach ([[self::DJ, 'dj', 'DJ Junus', 'Hochzeits-DJ', 'https://example.ch/dj'], [self::PHOTOGRAPHER, 'foto', 'Foto', null, null], [self::DRAFTS_ONLY, 'nur-entwuerfe', 'Nur Entwürfe', null, null]] as $author) {
            $this->connection->executeStatement("INSERT INTO authors (id, slug, name, role, link_url, updated_at) VALUES (?, ?, ?, ?, ?, '2026-01-01 10:00:00+00')", $author);
        }
        foreach ([
            ['entwurf', 'Entwurf', self::DRAFTS_ONLY, null],
            ['morgen', 'Morgen', self::DJ, '2026-06-16'],
            ['gestern-b', 'Gestern B', self::PHOTOGRAPHER, '2026-06-14'],
            ['gestern-a', 'Gestern A', self::DJ, '2026-06-14'],
            ['heute', 'Heute', self::DJ, '2026-06-15'],
        ] as $row) {
            $this->connection->executeStatement(
                "INSERT INTO expert_reports (id, slug, h1, author_id, published_on, venue_id, updated_at) VALUES (uuidv7(), ?, ?, ?, ?, ?, '2026-06-14 10:00:00+00')",
                [...$row, $venue->id()],
            );
        }
        $this->connection->executeStatement(
            "UPDATE expert_reports SET title = 'Titel', meta_description = 'Meta', intro = 'Intro', body = 'Text', video_url = 'https://vimeo.com/76979871', cover = ?, cover_extension = 'jpg' WHERE slug = 'heute'",
            [json_encode(['width' => 1600, 'height' => 800, 'dominantColor' => '#aabbcc', 'variants' => ['widths' => [360, 1280], 'formats' => ['webp', 'jpg']], 'basename' => self::COVER], \JSON_THROW_ON_ERROR)],
        );
    }
}
