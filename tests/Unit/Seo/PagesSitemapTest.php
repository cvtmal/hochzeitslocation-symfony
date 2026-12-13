<?php

declare(strict_types=1);

namespace App\Tests\Unit\Seo;

use App\Seo\PagesSitemap;
use App\Shared\Extension\SitemapSource;
use App\Shared\Translation\EnabledLocale;
use App\Shared\ValueObject\SitemapUrl;
use App\Venues\ReadModel\VenueSitemapQuery;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class PagesSitemapTest extends TestCase
{
    public function test_tagged_sources_follow_the_listing_and_precede_nearby_and_the_legal_pages(): void
    {
        $first = new SitemapUrl('https://example.test/zuerich', new \DateTimeImmutable('2026-12-01 10:00:00+00:00'));
        $second = new SitemapUrl('https://example.test/schloss', null);
        $third = new SitemapUrl('https://example.test/other', null);

        $sitemap = new PagesSitemap($this->urls(), $this->venues('2026-12-02 08:00:00+00'), [
            self::source([$first, $second]),
            self::source([]),
            self::source(new \ArrayIterator([$third])),
        ]);

        $urls = $sitemap->urls();

        self::assertSame(
            ['/home', '/listing', '/zuerich', '/schloss', '/other', '/nearby', '/impressum', '/datenschutz', '/agb'],
            array_map(static fn (SitemapUrl $url): string => substr($url->loc, \strlen('https://example.test')), $urls),
        );
        self::assertSame($first, $urls[2]);
        self::assertEquals(new \DateTimeImmutable('2026-12-02 08:00:00+00'), $urls[0]->lastmod);
        self::assertEquals(new \DateTimeImmutable('2026-12-02 08:00:00+00'), $urls[5]->lastmod);
        self::assertNull($urls[6]->lastmod);
    }

    public function test_without_sources_the_fixed_pages_remain(): void
    {
        $urls = new PagesSitemap($this->urls(), $this->venues(false), [])->urls();

        self::assertCount(6, $urls);
        self::assertNull($urls[0]->lastmod);
    }

    /**
     * @param iterable<SitemapUrl> $urls
     */
    private static function source(iterable $urls): SitemapSource
    {
        return new readonly class($urls) implements SitemapSource {
            /**
             * @param iterable<SitemapUrl> $urls
             */
            public function __construct(private iterable $urls)
            {
            }

            public function urls(): iterable
            {
                return $this->urls;
            }
        };
    }

    private function urls(): UrlGeneratorInterface
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $name): string => 'https://example.test/'.$name);

        return $urls;
    }

    private function venues(string|false $newest): VenueSitemapQuery
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn($newest);

        return new VenueSitemapQuery($connection, new EnabledLocale(['de'], 'de'));
    }
}
