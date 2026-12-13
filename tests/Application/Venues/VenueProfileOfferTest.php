<?php

declare(strict_types=1);

namespace App\Tests\Application\Venues;

use App\Shared\Uid\EntityId;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VideoLink;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * #77 Done when: prices, Hochzeitspakete, partners and the video follow the package (S19, R-8), a Gratis
 * profile's HTML holds none of them, and nothing is requested from a video host on page load. The venue has
 * every field filled: DetailVenues::withPricesAndLists() plus a third package and two more partners, so that
 * Standard's limits (1 package, 3 partners) cut something. Debug is off, so the CSP header is the real one.
 */
final class VenueProfileOfferTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;

    private const string URL = '/location/'.DetailVenues::FULL_SLUG;
    private const array PACKAGE_TITLES = ['Ganztag', 'Abendpaket', 'Brunch'];
    private const array PARTNER_NAMES = ['Foto Muster', 'DJ Beat', 'Blumen Rot', 'Pfarrerin Wort'];
    private const array VIDEO_HOSTS = ['youtube-nocookie.com', 'player.vimeo.com'];

    private KernelBrowser $client;
    private Connection $connection;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient(['debug' => false]);
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_a_gratis_profile_holds_no_prices_packages_partners_or_video(): void
    {
        $this->venue(Package::Free);

        $crawler = $this->page();
        // The inquiry form's budget choices ("unter CHF 120") are the couple's, on every profile (#14), not the venue's.
        $html = (string) $this->client->getResponse()->getContent();
        self::assertSame(1, preg_match('#<select id="inquiry_budget".*?</select>#s', $html));
        $html = (string) preg_replace('#<select id="inquiry_budget".*?</select>#s', '', $html);

        foreach (['Saalmiete', 'CHF', 'Preisniveau', 'Mindestumsatz', "1'500", ...self::PACKAGE_TITLES, ...self::PARTNER_NAMES, 'foto.example'] as $needle) {
            self::assertStringNotContainsString($needle, $html, $needle);
        }
        foreach (['vimeo', 'youtube'] as $needle) {
            self::assertStringNotContainsStringIgnoringCase($needle, $html, $needle);
        }
        foreach (['.venue-prices', '.venue-packages', '.venue-partners', '.venue-video', 'script[src*="venue-video"]'] as $selector) {
            self::assertCount(0, $crawler->filter($selector), $selector);
        }
        self::assertCount(1, $crawler->filter('.venue-story'), 'the three answers show on every package');
        self::assertSame(['Der Blick über den See.', 'Am Steg'], $crawler->filter('.venue-story dd')->each(static fn (Crawler $dd): string => $dd->text()));
    }

    public function test_a_standard_profile_shows_prices_one_package_and_three_partners_without_video(): void
    {
        $this->venue(Package::Standard);

        $crawler = $this->page();

        self::assertSame(
            ['Saalmiete' => "CHF 1'500 – 4'000", 'Menü' => 'ab CHF 145 pro Person', 'Mindestumsatz' => "CHF 5'000"],
            $this->facts($crawler->filter('.venue-prices')),
        );
        self::assertSame(['Ganztag'], $crawler->filter('.venue-package .venue-package__title')->each(static fn (Crawler $h): string => $h->text()));
        self::assertStringContainsString('CHF 185', $crawler->filter('.venue-package__price')->text());
        self::assertSame('ab 40 Gästen', $crawler->filter('.venue-package__guests')->text());
        self::assertCount(0, $crawler->filter('.venue-packages--highlighted'));
        self::assertSame(['Foto Muster', 'DJ Beat', 'Blumen Rot'], $this->partnerNames($crawler));
        self::assertCount(0, $crawler->filter('.venue-video'));
        self::assertCount(0, $crawler->filter('script[src*="venue-video"]'));
        self::assertStringNotContainsStringIgnoringCase('vimeo', (string) $this->client->getResponse()->getContent());
        self::assertCount(1, $crawler->filter('.venue-story'));
    }

    public function test_a_premium_profile_shows_every_package_highlighted_every_partner_and_the_video(): void
    {
        $this->venue(Package::Premium);

        $crawler = $this->page();

        self::assertCount(1, $crawler->filter('.venue-prices'));
        self::assertCount(1, $crawler->filter('section.venue-packages.venue-packages--highlighted'));
        self::assertSame(self::PACKAGE_TITLES, $crawler->filter('.venue-package .venue-package__title')->each(static fn (Crawler $h): string => $h->text()));
        self::assertStringContainsString("CHF 12'500", $crawler->filter('.venue-package__price')->eq(1)->text());
        self::assertSame(self::PARTNER_NAMES, $this->partnerNames($crawler));
        self::assertCount(1, $crawler->filter('section.venue-video[data-venue-video]'));
        self::assertCount(1, $crawler->filter('script[type="module"][src*="venue-video"]'));
        self::assertCount(1, $crawler->filter('.venue-story'));
    }

    public function test_a_partner_with_a_website_is_a_nofollow_link_and_one_without_is_plain_text(): void
    {
        $this->venue(Package::Premium);

        $crawler = $this->page();

        $links = $crawler->filter('.venue-partner a');
        self::assertCount(1, $links, 'only "Foto Muster" has a website');
        self::assertSame('https://foto.example', $links->attr('href'));
        self::assertSame('nofollow noopener', $links->attr('rel'));
        self::assertSame('_blank', $links->attr('target'));
        self::assertSame('Fotografie', $crawler->filter('.venue-partner__category')->first()->text());
        self::assertSame('span', $crawler->filter('.venue-partner__name')->eq(1)->nodeName());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function videos(): iterable
    {
        yield 'YouTube' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ'];
        yield 'Vimeo' => ['https://vimeo.com/76979871'];
    }

    #[DataProvider('videos')]
    public function test_nothing_is_requested_from_a_video_host_on_page_load(string $input): void
    {
        $video = VideoLink::fromInput($input);
        self::assertNotNull($video);
        $venue = $this->venue(Package::Premium);
        $venue->changeVideo($video);
        $this->em->flush();

        $crawler = $this->page();
        $html = (string) $this->client->getResponse()->getContent();

        $outside = (string) preg_replace('#<template\b[^>]*>.*?</template>#s', '', $html);
        self::assertNotSame($html, $outside, 'the frame sits in a <template>');
        foreach (self::VIDEO_HOSTS as $host) {
            self::assertStringNotContainsString($host, $outside, $host);
        }
        self::assertDoesNotMatchRegularExpression('#<iframe\b[^>]*(youtube|vimeo)#i', $outside);
        self::assertDoesNotMatchRegularExpression('#<link\b[^>]*(preconnect|dns-prefetch|preload|prefetch)[^>]*(youtube|vimeo)#i', $html);
        self::assertDoesNotMatchRegularExpression('#<link\b[^>]*(youtube|vimeo)#i', $html);

        $frame = $crawler->filter('template[data-venue-video-frame]');
        self::assertCount(1, $frame);
        self::assertStringContainsString('src="'.htmlspecialchars($video->embedUrl()).'"', $frame->html());

        $watch = $crawler->filter('.venue-video__open a');
        self::assertSame($video->url(), $watch->attr('href'));
        self::assertSame('noopener', $watch->attr('rel'));

        $policy = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
        self::assertMatchesRegularExpression('#(^|;)\s*frame-src [^;]*https://www\.youtube-nocookie\.com#', $policy);
        self::assertMatchesRegularExpression('#(^|;)\s*frame-src [^;]*https://player\.vimeo\.com#', $policy);
    }

    /**
     * The full venue with prices, a video, two answers, three Hochzeitspakete (positions 2, 1, 3 in insert order)
     * and four partners (positions 2, 1, 3, 4), on the given package.
     */
    private function venue(Package $package): Venue
    {
        $venue = DetailVenues::withPricesAndLists($this->em, DetailVenues::full($this->em));
        $venue->changePackage($package, null);
        $this->em->flush();

        $this->connection->insert('venue_wedding_packages', ['id' => EntityId::generate(), 'venue_id' => $venue->id(), 'position' => 3, 'title' => 'Brunch', 'price_rappen' => 6_000, 'price_unit' => 'per_guest', 'content' => null, 'min_guests' => null]);
        foreach ([[3, 'flowers_decor', 'Blumen Rot'], [4, 'officiant', 'Pfarrerin Wort']] as [$position, $category, $name]) {
            $this->connection->insert('venue_partners', ['id' => EntityId::generate(), 'venue_id' => $venue->id(), 'position' => $position, 'category' => $category, 'name' => $name, 'website' => null]);
        }

        return $venue;
    }

    private function page(): Crawler
    {
        $crawler = $this->client->request('GET', self::URL);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @return list<string>
     */
    private function partnerNames(Crawler $crawler): array
    {
        return $crawler->filter('.venue-partner__name')->each(static fn (Crawler $name): string => trim((string) preg_replace('/\s*\(öffnet in neuem Tab\)$/u', '', $name->text())));
    }

    /**
     * @return array<string, string>
     */
    private function facts(Crawler $section): array
    {
        self::assertCount(1, $section);
        $facts = [];
        foreach ($section->filter('.venue-facts__row') as $row) {
            $row = new Crawler($row);
            $facts[$row->filter('dt')->text()] = $row->filter('dd')->text();
        }

        return $facts;
    }
}
