<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Admin\ValueObject\AdminRole;
use App\Factory\VenueFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Media\MediaPaths;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Cms\ResetsContentBlocks;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\TermGroup;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Zenstruck\Foundry\Test\Factories;

/**
 * The public Ratgeber of #80 (Done-when, R-38, R-39): an editor writes an author and a guide in `/admin/ratgeber`,
 * then the guide page, the index, the author page and `/ueber-uns` show them. The venue list is the stored
 * `/locations` query (`ceremony[]=free_ceremony`), so of two venues only the one with the term is a card.
 */
final class GuidePagesTest extends WebTestCase
{
    use AdminSession {
        setUp as private startAdminSession;
        tearDown as private endAdminSession;
    }
    use Factories;
    use ImportsTownDataset;
    use ResetsContentBlocks;

    protected function setUp(): void
    {
        $this->startAdminSession();
        $this->resetContentBlocks();
    }

    protected function tearDown(): void
    {
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        MediaFiles::removeDirectory($paths->mediaRoot().'/articles');
        MediaFiles::removeDirectory($paths->articleImageDirectory());
        $this->resetContentBlocks();
        $this->endAdminSession();
    }

    public function test_a_guide_written_in_the_back_office_is_live_with_its_venues_faq_author_and_structured_data(): void
    {
        $free = $this->venue('Scheune Freiluft', TermGroup::Ceremony, 'free_ceremony');
        $this->venue('Kapelle Klein', TermGroup::Ceremony, 'chapel');
        $this->logInAs(AdminRole::Editor);
        $author = $this->createAuthor('toni-muster', 'Toni Muster');
        $this->createGuide($author, [
            'guide[body]' => "## Was ist eine freie Trauung?\n\nEine Zeremonie ohne Standesamt.\n\n### Wo?\n\nFast überall.\n\n<script>alert(1)</script>",
        ]);

        $crawler = $this->client->request('GET', '/ratgeber/freie-trauung');

        self::assertResponseIsSuccessful();
        self::assertSame('Freie Trauung in der Schweiz', $crawler->filter('h1')->text());
        $body = $crawler->filter('article.guide__body');
        self::assertSame('Was ist eine freie Trauung?', $body->filter('h2')->text());
        self::assertSame('Wo?', $body->filter('h3')->text());
        self::assertStringNotContainsString('<script', $body->html());
        self::assertStringContainsString('&lt;script&gt;', $body->html());

        $venues = $crawler->filter('.guide__venues');
        self::assertSame('Locations mit freier Trauung', $venues->filter('h2')->text());
        self::assertSame(
            [(string) $free->number()],
            $venues->filter('article.card')->each(static fn (Crawler $card): string => (string) $card->attr('data-stats-venue')),
        );
        self::assertSame('/locations?ceremony%5B0%5D=free_ceremony', $venues->filter('.guide__all a')->attr('href'));

        self::assertSame(['Geht das draussen?', 'Wer traut uns?'], $crawler->filter('.landing__faq summary')->each(static fn (Crawler $q): string => $q->text()));
        self::assertSame('überall', $crawler->filter('.landing__faq em')->text());

        $box = $crawler->filter('aside.author-box');
        self::assertSame('Toni Muster', $box->filter('.author-box__name')->text());
        self::assertSame('/ratgeber/autor/toni-muster', $box->filter('a.author-box__link')->attr('href'));

        $nodes = $this->jsonLd($crawler);
        $types = array_map(static fn (array $node): mixed => $node['@type'] ?? null, $nodes);
        foreach (['WebSite', 'Organization', 'BreadcrumbList', 'Article', 'FAQPage'] as $type) {
            self::assertContains($type, $types);
        }
        $index = array_search('Article', $types, true);
        self::assertIsInt($index);
        $article = $nodes[$index];
        self::assertIsArray($article['author'] ?? null);
        self::assertSame('Person', $article['author']['@type'] ?? null);
        self::assertSame('Toni Muster', $article['author']['name'] ?? null);
        self::assertIsArray($article['publisher'] ?? null);
        self::assertIsString($article['publisher']['@id'] ?? null);
        self::assertStringEndsWith('#organization', $article['publisher']['@id']);
    }

    public function test_uploaded_images_and_a_video_show_in_the_guide(): void
    {
        $this->logInAs(AdminRole::Editor);
        $basename = $this->uploadImage();
        $this->createGuide($this->createAuthor('toni-muster', 'Toni Muster'), [
            'guide[body]' => "Vorher.\n\n![Ein \"Saal\" & Garten](bild:{$basename})\n\n![Weg](bild:01890000-0000-7000-8000-000000000000)\n\nNachher.",
            'guide[videoUrl]' => 'https://youtu.be/dQw4w9WgXcQ',
        ]);

        $crawler = $this->client->request('GET', '/ratgeber/freie-trauung');

        self::assertResponseIsSuccessful();
        $image = $crawler->filter('article.guide__body img');
        self::assertCount(1, $image);
        self::assertSame('Ein "Saal" & Garten', $image->attr('alt'));
        self::assertSame(['800', '400', 'lazy'], [$image->attr('width'), $image->attr('height'), $image->attr('loading')]);
        self::assertSame("/media/articles/{$basename}-640.jpg", $image->attr('src'));
        self::assertStringNotContainsString('bild:', $crawler->filter('article.guide__body')->html());

        $video = $crawler->filter('section.guide__video[data-venue-video]');
        self::assertCount(1, $video);
        self::assertCount(1, $crawler->filter('iframe'));
        self::assertCount(1, $video->filter('template[data-venue-video-frame] iframe[src^="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"]'));
        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $video->filter('.venue-video__open a')->attr('href'));
        self::assertCount(1, $crawler->filter('script[type="module"][src*="venue-video"]'));
    }

    public function test_a_guide_without_a_video_loads_no_player(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->createGuide($this->createAuthor('toni-muster', 'Toni Muster'));

        $crawler = $this->client->request('GET', '/ratgeber/freie-trauung');

        self::assertCount(0, $crawler->filter('.guide__video, script[src*="venue-video"]'));
    }

    public function test_a_draft_a_future_guide_and_an_unknown_slug_are_404(): void
    {
        $this->logInAs(AdminRole::Editor);
        $author = $this->createAuthor('toni-muster', 'Toni Muster');
        $this->createGuide($author, ['guide[slug]' => 'entwurf', 'guide[publishedOn]' => '']);
        $this->createGuide($author, ['guide[slug]' => 'morgen', 'guide[publishedOn]' => self::day('+1 day')]);

        foreach (['/ratgeber/entwurf', '/ratgeber/morgen', '/ratgeber/gibts-nicht'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }
    }

    public function test_the_venue_section_shows_only_with_criteria_that_match(): void
    {
        $this->venue('Scheune Freiluft', TermGroup::Ceremony, 'free_ceremony');
        $this->logInAs(AdminRole::Editor);
        $author = $this->createAuthor('toni-muster', 'Toni Muster');
        $this->createGuide($author, ['guide[slug]' => 'ohne-liste', 'guide[criteria]' => '', 'guide[listHeading]' => '']);
        $this->createGuide($author, ['guide[slug]' => 'ohne-treffer', 'guide[criteria]' => '/locations?ceremony%5B%5D=chapel']);

        foreach (['/ratgeber/ohne-liste', '/ratgeber/ohne-treffer'] as $url) {
            $crawler = $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            self::assertCount(0, $crawler->filter('.guide__venues'), $url);
            self::assertCount(0, $crawler->filter('article.card'), $url);
        }
    }

    public function test_the_index_lists_published_guides_newest_first_and_has_an_empty_state(): void
    {
        $crawler = $this->client->request('GET', '/ratgeber');
        self::assertResponseIsSuccessful();
        self::assertSame('Hier erscheinen bald die ersten Beiträge.', $crawler->filter('.guides__empty')->text());

        $this->logInAs(AdminRole::Editor);
        $author = $this->createAuthor('toni-muster', 'Toni Muster');
        $this->createGuide($author, ['guide[slug]' => 'aelter', 'guide[h1]' => 'Der ältere Beitrag', 'guide[publishedOn]' => self::day('-3 days')]);
        $this->createGuide($author, ['guide[slug]' => 'neuer', 'guide[h1]' => 'Der neuere Beitrag']);
        $this->createGuide($author, ['guide[slug]' => 'entwurf', 'guide[h1]' => 'Ein Entwurf', 'guide[publishedOn]' => '']);

        $crawler = $this->client->request('GET', '/ratgeber');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.guides__empty'));
        self::assertSame(
            [['Der neuere Beitrag', '/ratgeber/neuer'], ['Der ältere Beitrag', '/ratgeber/aelter']],
            $crawler->filter('.guides__item a.guide-card__link')->each(static fn (Crawler $link): array => [$link->text(), (string) $link->attr('href')]),
        );
    }

    public function test_the_author_page_is_a_profile_page_with_same_as(): void
    {
        $this->logInAs(AdminRole::Editor);
        $author = $this->createAuthor('toni-muster', 'Toni Muster', ['author[role]' => 'Hochzeitsplanerin', 'author[linkUrl]' => 'https://example.com/toni', 'author[instagram]' => '@toni.muster']);
        $this->createGuide($author);

        $crawler = $this->client->request('GET', '/ratgeber/autor/toni-muster');

        self::assertResponseIsSuccessful();
        self::assertSame('Toni Muster', $crawler->filter('h1')->text());
        self::assertSame(
            [['Website', 'https://example.com/toni'], ['Instagram', 'https://www.instagram.com/toni.muster']],
            $crawler->filter('.author__link a')->each(static fn (Crawler $link): array => [$link->text(), (string) $link->attr('href')]),
        );
        self::assertSame(['/ratgeber/freie-trauung'], $crawler->filter('.author__guides a.guide-card__link')->each(static fn (Crawler $link): string => (string) $link->attr('href')));
        $nodes = $this->jsonLd($crawler);
        $profile = array_values(array_filter($nodes, static fn (array $node): bool => 'ProfilePage' === ($node['@type'] ?? null)));
        self::assertCount(1, $profile);
        $person = $profile[0]['mainEntity'] ?? null;
        self::assertIsArray($person);
        self::assertSame('Person', $person['@type'] ?? null);
        self::assertSame('Toni Muster', $person['name'] ?? null);
        self::assertSame(['https://example.com/toni'], $person['sameAs'] ?? null);

        $this->client->request('GET', '/ratgeber/autor/niemand');
        self::assertResponseStatusCodeSame(404);
    }

    public function test_an_author_without_a_published_article_has_no_page(): void
    {
        $this->logInAs(AdminRole::Editor);
        $author = $this->createAuthor('toni-muster', 'Toni Muster');
        $this->createGuide($author, ['guide[slug]' => 'entwurf', 'guide[publishedOn]' => '']);
        $this->createGuide($author, ['guide[slug]' => 'morgen', 'guide[publishedOn]' => self::day('+1 day')]);

        $this->client->request('GET', '/ratgeber/autor/toni-muster');

        self::assertResponseStatusCodeSame(404);
    }

    public function test_the_about_page_shows_the_default_text_then_the_saved_block_and_the_authors(): void
    {
        $crawler = $this->client->request('GET', '/ueber-uns');

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('Hinter hochzeitslocation.ch steht', $crawler->filter('.about__text p')->first()->text());
        self::assertContains('AboutPage', array_map(static fn (array $node): mixed => $node['@type'] ?? null, $this->jsonLd($crawler)));
        self::assertCount(0, $crawler->filter('.author-cards__item'));

        $this->logInAs(AdminRole::Editor);
        $this->createGuide($this->createAuthor('toni-muster', 'Toni Muster'));
        $this->createAuthor('ohne-beitrag', 'Ohne Beitrag');
        $form = $this->client->request('GET', '/admin/textbausteine/ueber_uns.text')->filter('form#text-block-form')->form();
        $this->client->submit($form, ['text_block[locales][de][body]' => 'Wir sind **zwei** Leute aus Zürich.']);
        self::assertResponseStatusCodeSame(303);

        $crawler = $this->client->request('GET', '/ueber-uns');

        self::assertResponseIsSuccessful();
        self::assertSame('Wir sind zwei Leute aus Zürich.', $crawler->filter('.about__text')->text());
        self::assertSame('zwei', $crawler->filter('.about__text strong')->text());
        self::assertSame(['Toni Muster'], $crawler->filter('.author-cards__item .author-card__name')->each(static fn (Crawler $name): string => $name->text()));
    }

    public function test_the_footer_links_the_ratgeber(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame('Hochzeitstipps', $crawler->filter('.site-footer a[href="/ratgeber"]')->text());
    }

    /**
     * A published venue with one term.
     */
    private function venue(string $name, TermGroup $group, string $code): Venue
    {
        $venue = VenueFactory::createOne(['name' => $name]);
        VenueTranslationFactory::createOne(['venue' => $venue]);
        VenueTermFactory::new()->term($group, $code)->create(['venue' => $venue]);

        return $venue;
    }

    /**
     * Uploads an 800×400 image on the images screen and answers its basename.
     */
    private function uploadImage(): string
    {
        $upload = (string) tempnam(sys_get_temp_dir(), 'guide-image-');
        file_put_contents($upload, TestImages::jpeg(800, 400));
        $form = $this->client->request('GET', '/admin/ratgeber/bilder')->filter('form#article-image-form')->form();
        $file = $form['article_image[file]'];
        self::assertInstanceOf(FileFormField::class, $file);
        $file->upload($upload);
        $this->client->submit($form);
        @unlink($upload);
        self::assertResponseStatusCodeSame(303);
        $basename = $this->connection->fetchOne('SELECT basename FROM article_images');
        self::assertIsString($basename);

        return $basename;
    }

    /**
     * Creates the author through the form and answers its id.
     *
     * @param array<string, string> $more
     */
    private function createAuthor(string $slug, string $name, array $more = []): string
    {
        $form = $this->client->request('GET', '/admin/ratgeber/autoren/neu')->filter('form#author-form')->form();
        $this->client->submit($form, ['author[name]' => $name, 'author[slug]' => $slug, ...$more]);
        self::assertResponseStatusCodeSame(303);

        return substr((string) $this->client->getResponse()->headers->get('Location'), \strlen('/admin/ratgeber/autoren/'));
    }

    /**
     * Creates a guide through the form, published today unless overridden.
     *
     * @param array<string, string> $overrides
     */
    private function createGuide(string $author, array $overrides = []): void
    {
        $form = $this->client->request('GET', '/admin/ratgeber/neu')->filter('form#guide-form')->form();
        $this->client->submit($form, [
            'guide[h1]' => 'Freie Trauung in der Schweiz',
            'guide[slug]' => 'freie-trauung',
            'guide[title]' => 'Freie Trauung: Locations und Tipps',
            'guide[metaDescription]' => 'Wo eine freie Trauung möglich ist und was du planen musst.',
            'guide[intro]' => 'Eine freie Trauung passt zu dir?',
            'guide[body]' => "## Was ist eine freie Trauung?\n\nEine Zeremonie ohne Standesamt.",
            'guide[criteria]' => 'https://hochzeitslocation.ch/locations?ceremony%5B%5D=free_ceremony',
            'guide[listHeading]' => 'Locations mit freier Trauung',
            'guide[authorId]' => $author,
            'guide[publishedOn]' => self::day('today'),
            'guide[faqRows][0][question]' => 'Geht das draussen?',
            'guide[faqRows][0][answer]' => 'Ja, *überall*.',
            'guide[faqRows][1][question]' => 'Wer traut uns?',
            'guide[faqRows][1][answer]' => 'Eine Traurednerin.',
            ...$overrides,
        ]);
        self::assertResponseStatusCodeSame(303);
    }

    /**
     * Every JSON-LD node of the page: each script must decode; a `@graph` is unpacked.
     *
     * @return list<array<mixed>>
     */
    private function jsonLd(Crawler $crawler): array
    {
        $nodes = [];
        foreach ($crawler->filter('script[type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($data);
            $graph = $data['@graph'] ?? [$data];
            self::assertIsArray($graph);
            foreach ($graph as $node) {
                self::assertIsArray($node);
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    private static function day(string $modifier): string
    {
        return new \DateTimeImmutable($modifier, new \DateTimeZone('Europe/Zurich'))->format('Y-m-d');
    }
}
