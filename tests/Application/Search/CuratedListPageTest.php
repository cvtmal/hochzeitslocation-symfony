<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Search\Extension\CuratedIntroBlock;
use App\Search\Extension\CuratedOutroBlock;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Cms\ResetsContentBlocks;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * `/die-schoensten-hochzeitslocations` (#81, R-40): the staff's venues in their order with their texts,
 * `noindex, follow` and no sitemap or llms.txt entry below three visible entries (D6), always 200 (P9).
 * The client shares the test's connection (no reboot), so the rows written here are visible to the
 * request and rolled back.
 */
final class CuratedListPageTest extends WebTestCase
{
    use Factories;
    use ResetsContentBlocks;

    private const string PAGE = '/die-schoensten-hochzeitslocations';

    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $this->resetContentBlocks();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        $this->resetContentBlocks();
        parent::tearDown();
    }

    public function test_visible_entries_show_in_staff_order_with_their_texts(): void
    {
        $this->entry($this->venue('Schloss am See', VenueStatus::Published), 1, 'Ein Schloss mit **Seeblick**.');
        $this->entry($this->venue('Versteckte Scheune', VenueStatus::Unpublished), 2, 'Noch nicht online.');
        $this->entry($this->venue('Alpenhof', VenueStatus::Published), 3, 'Mitten in den Bergen.');

        $crawler = $this->get();

        self::assertSame(['Schloss am See', 'Alpenhof'], $crawler->filter('.curated__item article.card .card__link')->each(static fn (Crawler $link): string => $link->text()));
        self::assertSame(['Ein Schloss mit Seeblick.', 'Mitten in den Bergen.'], $crawler->filter('.curated__item .curated__text')->each(static fn (Crawler $text): string => $text->text()));
        self::assertCount(1, $crawler->filter('.curated__text strong'));
        self::assertStringNotContainsString('Noch nicht online', (string) $this->client->getResponse()->getContent());
        self::assertSelectorTextSame('h1', 'Die schönsten Hochzeitslocations der Schweiz');
        self::assertSelectorTextSame('title', 'Die schönsten Hochzeitslocations der Schweiz');
        self::assertSame('http://localhost'.self::PAGE, $crawler->filter('link[rel="canonical"]')->attr('href'));
    }

    public function test_below_three_visible_entries_the_page_is_noindex_and_unlisted(): void
    {
        $this->entry($this->venue('Eins', VenueStatus::Published), 1, 'Text eins.');
        $this->entry($this->venue('Zwei', VenueStatus::Published), 2, 'Text zwei.');
        $this->entry($this->venue('Drei', VenueStatus::Unpublished), 3, 'Text drei.');

        $crawler = $this->get();

        self::assertSame('noindex, follow', $crawler->filter('meta[name="robots"]')->attr('content'));
        self::assertStringNotContainsString('"ItemList"', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString(self::PAGE, $this->body('/sitemap-pages.xml'));
        self::assertStringNotContainsString(self::PAGE, $this->body('/llms.txt'));
    }

    public function test_with_three_visible_entries_the_page_is_indexable_and_listed(): void
    {
        foreach (['Eins', 'Zwei', 'Drei'] as $index => $name) {
            $this->entry($this->venue($name, VenueStatus::Published), $index + 1, 'Text '.$name.'.');
        }

        $crawler = $this->get();

        self::assertCount(0, $crawler->filter('meta[name="robots"]'));
        self::assertStringContainsString('"ItemList"', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('<loc>http://localhost'.self::PAGE.'</loc>', $this->body('/sitemap-pages.xml'));
        self::assertStringContainsString('- [Die schönsten Hochzeitslocations der Schweiz](http://localhost'.self::PAGE.'): ', $this->body('/llms.txt'));
    }

    public function test_an_empty_list_answers_200_with_its_note_and_the_placeholders(): void
    {
        $crawler = $this->get();

        self::assertCount(0, $crawler->filter('.curated__item'));
        self::assertSelectorTextSame('.curated__empty', 'Unsere Auswahl ist noch in Arbeit. Schau bald wieder vorbei.');
        self::assertSelectorTextContains('.listing-hero__intro', 'Hier findest du unsere Auswahl');
        self::assertSelectorTextContains('.curated__outro', 'Nichts Passendes dabei?');
        self::assertSame('noindex, follow', $crawler->filter('meta[name="robots"]')->attr('content'));
    }

    public function test_the_staff_intro_and_outro_replace_the_placeholders(): void
    {
        $this->block(CuratedIntroBlock::KEY, 'Unsere **zwanzig** Favoriten.');
        $this->block(CuratedOutroBlock::KEY, "## So haben wir ausgewählt\n\nNach Lage und Küche.");

        $crawler = $this->get();

        self::assertSelectorTextSame('.listing-hero__intro', 'Unsere zwanzig Favoriten.');
        self::assertCount(1, $crawler->filter('.listing-hero__intro strong'));
        self::assertSelectorTextSame('.curated__outro h2', 'So haben wir ausgewählt');
        self::assertStringNotContainsString('Hier findest du unsere Auswahl', (string) $this->client->getResponse()->getContent());
    }

    public function test_the_page_is_cached_for_a_day_and_sets_no_cookie(): void
    {
        $this->get();

        $response = $this->client->getResponse();
        self::assertSame('public, s-maxage=86400, stale-if-error=86400, stale-while-revalidate=86400', $response->headers->get('Cache-Control'));
        self::assertFalse($response->headers->has('Set-Cookie'));
        self::assertSame([], $this->client->getCookieJar()->all());
    }

    public function test_the_footer_links_the_page(): void
    {
        $crawler = $this->client->request('GET', '/impressum');

        self::assertResponseIsSuccessful();
        self::assertSame('Die schönsten Hochzeitslocations', $crawler->filter('.site-footer a[href="'.self::PAGE.'"]')->text());
    }

    private function get(): Crawler
    {
        $crawler = $this->client->request('GET', self::PAGE);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function body(string $uri): string
    {
        $this->client->request('GET', $uri);
        self::assertResponseIsSuccessful($uri);

        return (string) $this->client->getResponse()->getContent();
    }

    private function venue(string $name, VenueStatus $status): Venue
    {
        $venue = VenueFactory::new()->withoutLocation(null)->create(['name' => $name, 'status' => $status]);
        VenueTranslationFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    private function entry(Venue $venue, int $position, string $text): void
    {
        $this->connection->insert('curated_list_entries', ['id' => EntityId::generate(), 'venue_id' => $venue->id(), 'position' => $position, 'text' => $text]);
    }

    private function block(string $key, string $body): void
    {
        $this->connection->insert('content_blocks', ['key' => $key, 'locale' => 'de', 'body_markdown' => $body, 'updated_at' => '2026-12-13 08:00:00+00']);
    }
}
