<?php

declare(strict_types=1);

namespace App\Seo;

/**
 * `/ueber-uns` (#80, D7): an AboutPage about the site's Organization, which SiteJsonLd defines
 * once; this page only references its `@id`.
 */
final class AboutPageJsonLd
{
    /**
     * @param string $url     the page's absolute URL
     * @param string $homeUrl the home page's absolute URL
     *
     * @return array<string, mixed>
     */
    public static function build(string $url, string $homeUrl): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'AboutPage',
            'url' => $url,
            'about' => ['@id' => $homeUrl.'#organization'],
        ];
    }
}
