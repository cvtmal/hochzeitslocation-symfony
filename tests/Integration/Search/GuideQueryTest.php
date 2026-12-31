<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Media\ValueObject\ImageFormat;
use App\Search\ReadModel\AuthorQuery;
use App\Search\ReadModel\AuthorSummary;
use App\Search\ReadModel\GuideQuery;
use App\Search\ReadModel\GuideSummary;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The public guide and author read models (#80) against `app_test`: what is published (a date
 * not after today in Europe/Zurich), the order, an author's guides, lenient JSONB and the photo.
 */
final class GuideQueryTest extends KernelTestCase
{
    use RollsBackDatabase;

    private const string TONI = '01890000-0000-7000-8000-000000000001';
    private const string ANNA = '01890000-0000-7000-8000-000000000002';
    private const string DRAFTS_ONLY = '01890000-0000-7000-8000-000000000003';
    private const string PHOTO_BASENAME = '01890000-0000-7000-8000-0000000000f1';

    /** 15 June 2026, 10:00 in Zurich. */
    private const string TODAY = '2026-06-15 08:00:00+00:00';

    public function test_drafts_and_future_guides_are_hidden_and_today_shows(): void
    {
        $this->seed();
        $query = new GuideQuery($this->connection);

        self::assertSame(['heute', 'gestern-a', 'gestern-b', 'alt'], $this->slugs($query->published($this->today())));
        self::assertNull($query->bySlug('entwurf', $this->today()));
        self::assertNull($query->bySlug('morgen', $this->today()));
        self::assertNull($query->bySlug('gibt-es-nicht', $this->today()));
        self::assertNotNull($query->bySlug('heute', $this->today()));
    }

    public function test_a_limit_keeps_the_newest_published_guides(): void
    {
        $this->seed();

        self::assertSame(['heute', 'gestern-a'], $this->slugs((new GuideQuery($this->connection))->published($this->today(), 2)));
    }

    public function test_today_is_the_date_in_zurich(): void
    {
        $this->seed();
        $query = new GuideQuery($this->connection);

        // 23:30 UTC on 15 June is already 16 June in Zurich: tomorrow's guide is live.
        $lateEvening = new \DateTimeImmutable('2026-06-15 23:30:00+00:00');
        self::assertSame('2026-06-16', GuideQuery::date($lateEvening));
        self::assertNotNull($query->bySlug('morgen', $lateEvening));
    }

    public function test_the_order_is_newest_date_first_then_h1(): void
    {
        $this->seed();

        $guides = (new GuideQuery($this->connection))->published($this->today());

        self::assertSame(['Heute', 'Gestern A', 'Gestern B', 'Alt'], array_map(static fn (GuideSummary $guide): string => $guide->h1, $guides));
        self::assertSame('Ein Ratgeber', $guides[0]->metaDescription);
        self::assertSame('2026-06-15', $guides[0]->publishedOn->format('Y-m-d'));
        self::assertSame(['Toni Muster', 'toni'], [$guides[0]->authorName, $guides[0]->authorSlug]);
    }

    public function test_a_guide_carries_its_fields_and_drops_malformed_json_items(): void
    {
        $this->seed();

        $guide = (new GuideQuery($this->connection))->bySlug('heute', $this->today());

        self::assertNotNull($guide);
        self::assertSame(
            ['heute', 'Titel', 'Ein Ratgeber', 'Heute', 'Intro', "## Teil\n\n### Unterteil", 'Passende Locations'],
            [$guide->slug, $guide->title, $guide->metaDescription, $guide->h1, $guide->intro, $guide->body, $guide->listHeading],
        );
        $criteria = $guide->criteria;
        ksort($criteria);
        self::assertSame(['canton' => 'zh', 'ceremony' => ['free_ceremony']], $criteria);
        self::assertSame([['question' => 'Wie?', 'answer' => 'So.']], $guide->faq);
        self::assertSame('2026-06-15', $guide->publishedOn->format('Y-m-d'));
        self::assertSame('2026-06-14T10:00:00+00:00', $guide->updatedAt->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame(['toni', 'Toni Muster', 'Redaktion', 'TM'], [$guide->author->slug, $guide->author->name, $guide->author->role, $guide->author->initials()]);
        self::assertNotNull($guide->author->photo);
        self::assertSame('https://example.ch/toni', $guide->author->linkUrl);
        self::assertSame('https://vimeo.com/76979871', $guide->video?->url());

        $bare = (new GuideQuery($this->connection))->bySlug('alt', $this->today());
        self::assertNotNull($bare);
        self::assertSame([[], [], null, null, ''], [$bare->criteria, $bare->faq, $bare->title, $bare->intro, $bare->body]);
        self::assertNull($bare->video);

        $anna = (new GuideQuery($this->connection))->bySlug('gestern-b', $this->today());
        self::assertNotNull($anna);
        self::assertSame(['anna', null, null], [$anna->author->slug, $anna->author->role, $anna->author->photo]);
    }

    public function test_by_author_lists_only_that_authors_published_guides(): void
    {
        $this->seed();
        $query = new GuideQuery($this->connection);

        self::assertSame(['heute', 'gestern-a', 'alt'], $this->slugs($query->byAuthor('toni', $this->today())));
        self::assertSame(['gestern-b'], $this->slugs($query->byAuthor('anna', $this->today())));
        self::assertSame([], $query->byAuthor('nur-entwuerfe', $this->today()));
    }

    public function test_the_sitemap_lists_published_guides_by_slug(): void
    {
        $this->seed();

        $entries = (new GuideQuery($this->connection))->sitemap($this->today());

        self::assertSame(['alt', 'gestern-a', 'gestern-b', 'heute'], array_column($entries, 'slug'));
        self::assertSame('2026-06-14', $entries[3]['updatedAt']->format('Y-m-d'));
    }

    public function test_authors_with_drafts_only_are_not_listed_but_have_a_page(): void
    {
        $this->seed();
        $query = new AuthorQuery($this->connection);

        self::assertSame(['anna', 'toni'], array_map(static fn (AuthorSummary $author): string => $author->slug, $query->withPublishedArticles($this->today())));
        self::assertSame(['anna', 'toni'], array_column($query->sitemap($this->today()), 'slug'));

        $draftsOnly = $query->bySlug('nur-entwuerfe');
        self::assertNotNull($draftsOnly);
        self::assertSame(['Nur Entwürfe', null, null, null, null, 'NE'], [$draftsOnly->name, $draftsOnly->role, $draftsOnly->bio, $draftsOnly->linkUrl, $draftsOnly->photo, $draftsOnly->initials()]);
        self::assertNull($query->bySlug('gibt-es-nicht'));
    }

    public function test_an_author_page_carries_its_fields_and_photo_urls(): void
    {
        $this->seed();

        $toni = (new AuthorQuery($this->connection))->bySlug('toni');

        self::assertNotNull($toni);
        self::assertSame(['toni', 'Toni Muster', 'Redaktion', 'Schreibt **gern**.', 'https://example.ch/toni'], [$toni->slug, $toni->name, $toni->role, $toni->bio, $toni->linkUrl]);
        $photo = $toni->photo;
        self::assertNotNull($photo);
        $base = '/media/authors/'.self::PHOTO_BASENAME;
        self::assertSame([800, 600], [$photo->width, $photo->height]);
        self::assertSame([ImageFormat::Webp], $photo->sourceFormats());
        self::assertSame($base.'-160.webp 160w, '.$base.'-320.webp 320w', $photo->srcset(ImageFormat::Webp));
        self::assertSame($base.'-160.jpg', $photo->fallbackUrl());
        self::assertSame($base.'-320.jpg', $photo->largestUrl());
    }

    public function test_a_photo_without_a_basename_or_with_a_broken_shape_is_no_photo(): void
    {
        $this->seed();
        $this->connection->executeStatement(
            "UPDATE authors SET photo = '{\"width\": 800, \"height\": 600, \"dominantColor\": \"#aabbcc\", \"variants\": {\"widths\": [160], \"formats\": [\"jpg\"]}}' WHERE id = ?",
            [self::TONI],
        );
        $this->connection->executeStatement(
            "UPDATE authors SET photo = '{\"basename\": \"x\", \"width\": 0}', photo_extension = 'jpg' WHERE id = ?",
            [self::ANNA],
        );
        $query = new AuthorQuery($this->connection);

        self::assertNull($query->bySlug('toni')?->photo);
        self::assertNull($query->bySlug('anna')?->photo);
    }

    public function test_initials_take_up_to_two_words(): void
    {
        self::assertSame('TM', AuthorSummary::initialsOf('Toni Muster'));
        self::assertSame('AL', AuthorSummary::initialsOf('anna-lena Meier'));
        self::assertSame('T', AuthorSummary::initialsOf('Toni'));
        self::assertSame('', AuthorSummary::initialsOf('  '));
    }

    public function test_by_id_finds_a_draft_with_todays_date_a_future_guide_with_its_own_and_no_unknown_id(): void
    {
        $this->seed();
        $query = new GuideQuery($this->connection);
        $byId = function (string $slug) use ($query) {
            $id = $this->connection->fetchOne('SELECT id FROM guides WHERE slug = ?', [$slug]);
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
     * @param list<GuideSummary> $guides
     *
     * @return list<string>
     */
    private function slugs(array $guides): array
    {
        return array_map(static fn (GuideSummary $guide): string => $guide->slug, $guides);
    }

    private function seed(): void
    {
        $photo = json_encode([
            'width' => 800,
            'height' => 600,
            'dominantColor' => '#aabbcc',
            'variants' => ['widths' => [160, 320], 'formats' => ['webp', 'jpg']],
            'basename' => self::PHOTO_BASENAME,
        ], \JSON_THROW_ON_ERROR);
        $this->connection->executeStatement(
            "INSERT INTO authors (id, slug, name, role, bio, link_url, photo, photo_extension) VALUES (?, 'toni', 'Toni Muster', 'Redaktion', 'Schreibt **gern**.', 'https://example.ch/toni', ?, 'jpg')",
            [self::TONI, $photo],
        );
        $this->connection->executeStatement("INSERT INTO authors (id, slug, name) VALUES (?, 'anna', 'Anna')", [self::ANNA]);
        $this->connection->executeStatement("INSERT INTO authors (id, slug, name) VALUES (?, 'nur-entwuerfe', 'Nur Entwürfe')", [self::DRAFTS_ONLY]);

        $guide = function (string $slug, string $h1, string $author, ?string $publishedOn, string $extra = '', array $values = []): void {
            $columns = 'id, slug, h1, author_id, published_on, updated_at'.('' === $extra ? '' : ', '.$extra);
            $placeholders = implode(', ', array_fill(0, 6 + \count($values), '?'));
            $this->connection->executeStatement(
                "INSERT INTO guides ({$columns}) VALUES ({$placeholders})",
                [self::id(), $slug, $h1, $author, $publishedOn, '2026-06-14 10:00:00+00', ...$values],
            );
        };
        $guide('entwurf', 'Entwurf', self::TONI, null);
        $guide('nur-entwurf', 'Nur Entwurf', self::DRAFTS_ONLY, null);
        $guide('morgen', 'Morgen', self::TONI, '2026-06-16');
        $guide('alt', 'Alt', self::TONI, '2025-01-01');
        $guide('gestern-b', 'Gestern B', self::ANNA, '2026-06-14');
        $guide('gestern-a', 'Gestern A', self::TONI, '2026-06-14');
        $guide(
            'heute',
            'Heute',
            self::TONI,
            '2026-06-15',
            'title, meta_description, intro, body, criteria, list_heading, faq, video_url',
            [
                'Titel', 'Ein Ratgeber', 'Intro', "## Teil\n\n### Unterteil",
                '{"ceremony": ["free_ceremony"], "canton": "zh", "bad": {"nested": 1}, "mixed": ["a", 2]}',
                'Passende Locations',
                '[{"question": "Wie?", "answer": "So."}, {"question": "Nur Frage"}, "text", {"question": 1, "answer": "x"}]',
                'https://vimeo.com/76979871',
            ],
        );
    }

    private static function id(): string
    {
        static $n = 0;

        return \sprintf('01890000-0000-7000-8000-00000001%04d', ++$n);
    }
}
