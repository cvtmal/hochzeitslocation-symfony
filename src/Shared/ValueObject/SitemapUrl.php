<?php

declare(strict_types=1);

namespace App\Shared\ValueObject;

/**
 * One `<url>` of a sitemap. All URLs are absolute. Shared holds it because SitemapSource
 * returns it and Shared uses no module (#66).
 */
final readonly class SitemapUrl
{
    /**
     * @param list<string> $images
     */
    public function __construct(
        public string $loc,
        public ?\DateTimeImmutable $lastmod,
        public array $images = [],
    ) {
    }
}
