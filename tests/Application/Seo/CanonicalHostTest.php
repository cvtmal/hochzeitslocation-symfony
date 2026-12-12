<?php

declare(strict_types=1);

namespace App\Tests\Application\Seo;

use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Venues\DetailVenues;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * R-22 (#64): asked on the bare host over HTTPS, every canonical link and every sitemap entry is
 * on `https://hochzeitslocation.ch/`, never on `www`, and a venue lives at `/location/<slug>`.
 */
final class CanonicalHostTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;

    private const string HOST = 'hochzeitslocation.ch';
    private const string ORIGIN = 'https://'.self::HOST.'/';
    private const string VENUE_URL = self::ORIGIN.'location/'.DetailVenues::FULL_SLUG;

    private KernelBrowser $client;
    private Connection $connection;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient([], ['HTTP_HOST' => self::HOST, 'HTTPS' => 'on']);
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

    public function test_the_venue_canonical_is_its_location_url_on_the_bare_host(): void
    {
        DetailVenues::full($this->em);

        $canonical = $this->canonical('/location/'.DetailVenues::FULL_SLUG);

        $this->assertOnBareHost($canonical);
        self::assertSame(self::VENUE_URL, $canonical);
    }

    public function test_the_nearby_canonical_is_on_the_bare_host(): void
    {
        $canonical = $this->canonical('/in-meiner-naehe');

        $this->assertOnBareHost($canonical);
        self::assertSame(self::ORIGIN.'in-meiner-naehe', $canonical);
    }

    public function test_every_sitemap_entry_is_on_the_bare_host_and_the_venue_is_at_its_location_url(): void
    {
        DetailVenues::full($this->em);

        $index = $this->fetch('/sitemap.xml');
        self::assertSame('sitemapindex', $index->documentElement?->localName);
        $files = $this->locs($index);
        self::assertNotSame([], $files);

        $entries = [];
        foreach ($files as $file) {
            $this->assertOnBareHost($file);
            $path = parse_url($file, \PHP_URL_PATH);
            self::assertIsString($path, $file);
            $entries = [...$entries, ...$this->locs($this->fetch($path))];
        }

        self::assertNotSame([], $entries);
        foreach ($entries as $entry) {
            $this->assertOnBareHost($entry);
        }
        self::assertContains(self::VENUE_URL, $entries);
        self::assertContains(self::ORIGIN.'in-meiner-naehe', $entries);
        self::assertSame(
            [self::VENUE_URL],
            array_values(array_filter($entries, static fn (string $entry): bool => str_contains($entry, DetailVenues::FULL_SLUG) && !str_contains($entry, '/media/'))),
        );
    }

    private function assertOnBareHost(string $url): void
    {
        self::assertStringStartsWith(self::ORIGIN, $url);
        self::assertStringNotContainsString('www.', $url);
    }

    private function canonical(string $path): string
    {
        $crawler = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful($path);
        $links = $crawler->filter('link[rel="canonical"]');
        self::assertCount(1, $links, $path);
        $href = $links->attr('href');
        self::assertNotNull($href, $path);

        return $href;
    }

    private function fetch(string $path): \DOMDocument
    {
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful($path);

        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML((string) $this->client->getResponse()->getContent()), $path);

        return $xml;
    }

    /**
     * Every `loc` of the file, whatever its namespace: the sitemap's own and `image:loc`.
     *
     * @return list<string>
     */
    private function locs(\DOMDocument $xml): array
    {
        $values = [];
        foreach ($xml->getElementsByTagNameNS('*', 'loc') as $element) {
            $values[] = $element->textContent;
        }

        return $values;
    }
}
