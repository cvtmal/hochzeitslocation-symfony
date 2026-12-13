<?php

declare(strict_types=1);

namespace App\Search;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The URL of a `landing_pages` row (#66, D1): `/{slug}` (`listing_landing`), or for the combination
 * `<region>/hochzeitssaal` its own route `listing_landing_combo`. The one place that maps a stored
 * slug to a route, for the page, its breadcrumb and "Verwandte Seiten".
 */
final readonly class LandingPageUrls
{
    public const string COMBO_SUFFIX = '/hochzeitssaal';

    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function path(string $slug, int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH): string
    {
        if (str_ends_with($slug, self::COMBO_SUFFIX)) {
            return $this->urls->generate('listing_landing_combo', ['region' => substr($slug, 0, -\strlen(self::COMBO_SUFFIX))], $referenceType);
        }

        return $this->urls->generate('listing_landing', ['slug' => $slug], $referenceType);
    }
}
