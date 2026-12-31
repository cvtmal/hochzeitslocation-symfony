<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveExpertReport;
use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Media\MediaPaths;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * The public «Profi-Empfehlungen» (#22): the single page with its video, venue card, author and
 * structured data, the overview, the author page, and what stays a 404.
 */
final class ExpertReportPagesTest extends WebTestCase
{
    use AdminSession {
        setUp as private startAdminSession;
        tearDown as private endAdminSession;
    }
    use Factories;

    private string $upload;

    protected function setUp(): void
    {
        $this->startAdminSession();
        $this->upload = (string) tempnam(sys_get_temp_dir(), 'report-cover-');
        file_put_contents($this->upload, TestImages::jpeg(800, 400));
    }

    protected function tearDown(): void
    {
        @unlink($this->upload);
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        MediaFiles::removeDirectory($paths->mediaRoot().'/articles');
        MediaFiles::removeDirectory($paths->articleImageDirectory());
        $this->endAdminSession();
    }

    public function test_a_report_shows_its_video_article_author_and_the_card_of_its_venue(): void
    {
        $this->venue('Andere Scheune');
        $venue = $this->venue('Moschti Stäfa');
        $this->report('moschti', $venue, $this->author());

        $crawler = $this->client->request('GET', '/profi-empfehlungen/moschti');

        self::assertResponseIsSuccessful();
        self::assertSame('Heiraten in der Moschti', $crawler->filter('h1')->text());
        self::assertSame('Heiraten in der Moschti | Hochzeitslocation', $crawler->filter('title')->text());
        self::assertSame('Die Tanzfläche', $crawler->filter('article.guide__body h2')->text());

        $video = $crawler->filter('section[data-venue-video]');
        self::assertCount(1, $video);
        self::assertCount(1, $crawler->filter('iframe'));
        self::assertCount(1, $video->filter('template[data-venue-video-frame] iframe[src^="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"]'));
        self::assertCount(1, $crawler->filter('script[type="module"][src*="venue-video"]'));
        $html = $crawler->html();
        self::assertLessThan(strpos($html, '<h1'), strpos($html, 'data-venue-video'), 'The video stands above the h1.');

        self::assertSame([(string) $venue->number()], $crawler->filter('.expert-report__venue article.card')->each(static fn (Crawler $card): string => (string) $card->attr('data-stats-venue')));

        $box = $crawler->filter('aside.author-box');
        self::assertSame('Hochzeits-DJ', $box->filter('.author-box__role')->text());
        self::assertSame('noopener', $box->filter('a[href="https://example.ch/dj"]')->attr('rel'));
        self::assertCount(1, $box->filter('a[href="/ratgeber/autor/dj-junus"]'));

        $article = $this->article($crawler);
        self::assertSame('http://localhost/profi-empfehlungen/moschti', $article['mainEntityOfPage'] ?? null);
        $image = $article['image'] ?? null;
        self::assertIsString($image);
        self::assertStringStartsWith('http://localhost/media/articles/', $image);
        self::assertSame($image, $crawler->filter('meta[property="og:image"]')->attr('content'));
    }

    public function test_a_report_about_an_unpublished_venue_has_no_card_and_without_a_video_no_player(): void
    {
        $this->report('moschti', $this->venue('Moschti Stäfa', VenueStatus::Unpublished), $this->author(), videoUrl: null);

        $crawler = $this->client->request('GET', '/profi-empfehlungen/moschti');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('article.card, .expert-report__venue, [data-venue-video], script[src*="venue-video"]'));
    }

    public function test_a_draft_a_future_report_and_an_unknown_slug_are_404(): void
    {
        $venue = $this->venue('Moschti Stäfa');
        $author = $this->author();
        $this->report('entwurf', $venue, $author, publishedOn: null);
        $this->report('morgen', $venue, $author, publishedOn: self::day('+1 day'));

        foreach (['entwurf', 'morgen', 'gibts-nicht'] as $slug) {
            $this->client->request('GET', '/profi-empfehlungen/'.$slug);
            self::assertResponseStatusCodeSame(404, $slug);
        }
    }

    public function test_the_overview_lists_published_reports_newest_first_and_has_an_empty_state(): void
    {
        $crawler = $this->client->request('GET', '/profi-empfehlungen');
        self::assertResponseIsSuccessful();
        self::assertSame('Hier erscheinen bald die ersten Erfahrungsberichte.', $crawler->filter('.guides__empty')->text());

        $venue = $this->venue('Moschti Stäfa');
        $author = $this->author();
        $this->report('aelter', $venue, $author, publishedOn: self::day('-3 days'));
        $this->report('neuer', $venue, $author);
        $this->report('entwurf', $venue, $author, publishedOn: null);

        $crawler = $this->client->request('GET', '/profi-empfehlungen');

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['/profi-empfehlungen/neuer', '/profi-empfehlungen/aelter'],
            $crawler->filter('.guides__item a.guide-card__link')->each(static fn (Crawler $link): string => (string) $link->attr('href')),
        );
        self::assertSame('von DJ Junus, Hochzeits-DJ', $crawler->filter('.guide-card__author')->first()->text());
        self::assertSame('', $crawler->filter('.expert-report-card__cover img')->first()->attr('alt'));
    }

    public function test_the_author_page_lists_the_reports_without_a_guide(): void
    {
        $this->report('moschti', $this->venue('Moschti Stäfa'), $this->author());

        $crawler = $this->client->request('GET', '/ratgeber/autor/dj-junus');

        self::assertResponseIsSuccessful();
        self::assertSame('Erfahrungsberichte von DJ Junus', $crawler->filter('.author__reports h2')->text());
        self::assertSame(['/profi-empfehlungen/moschti'], $crawler->filter('.author__reports a.guide-card__link')->each(static fn (Crawler $link): string => (string) $link->attr('href')));
        self::assertCount(0, $crawler->filter('.author__guides'));
        self::assertSame(['DJ Junus'], $this->client->request('GET', '/ueber-uns')->filter('.author-card__name')->each(static fn (Crawler $name): string => $name->text()));
    }

    public function test_an_author_with_only_a_draft_has_no_page(): void
    {
        $this->report('moschti', $this->venue('Moschti Stäfa'), $this->author(), publishedOn: null);

        $this->client->request('GET', '/ratgeber/autor/dj-junus');

        self::assertResponseStatusCodeSame(404);
    }

    public function test_the_footer_links_the_overview(): void
    {
        self::assertSame('Location-Empfehlungen', $this->client->request('GET', '/')->filter('.site-footer a[href="/profi-empfehlungen"]')->text());
    }

    private function venue(string $name, VenueStatus $status = VenueStatus::Published): Venue
    {
        $venue = VenueFactory::createOne(['name' => $name, 'status' => $status]);
        VenueTranslationFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    private function author(): string
    {
        $id = $this->dispatch(new SaveAuthor(null, 'dj-junus', 'DJ Junus', 'Hochzeits-DJ', null, 'https://example.ch/dj'));
        self::assertIsString($id);

        return $id;
    }

    private function report(string $slug, Venue $venue, string $author, ?string $videoUrl = 'https://youtu.be/dQw4w9WgXcQ', ?string $publishedOn = 'today'): void
    {
        $this->dispatch(new SaveExpertReport(
            null, $slug, null, 'Was ihr wissen solltet.', 'Heiraten in der Moschti', 'Ich lege hier oft auf.', "## Die Tanzfläche\n\nIn der Mitte.", 'Voll bis zum Schluss.',
            $videoUrl, $venue->number(), $author, 'today' === $publishedOn ? self::day('today') : $publishedOn, $this->upload, 'image/jpeg',
        ));
    }

    private function dispatch(object $command): mixed
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus->dispatch($command)->last(HandledStamp::class)?->getResult();
    }

    /**
     * @return array<mixed>
     */
    private function article(Crawler $crawler): array
    {
        foreach ($crawler->filter('script[type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true, flags: \JSON_THROW_ON_ERROR);
            if (\is_array($data) && 'Article' === ($data['@type'] ?? null)) {
                return $data;
            }
        }

        self::fail('The page has no Article.');
    }

    private static function day(string $modifier): string
    {
        return new \DateTimeImmutable($modifier, new \DateTimeZone('Europe/Zurich'))->format('Y-m-d');
    }
}
