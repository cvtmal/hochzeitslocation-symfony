<?php

declare(strict_types=1);

namespace App\Shared\Extension;

use App\Shared\ValueObject\LandingPageFacts;
use App\Shared\ValueObject\LandingPageType;

/**
 * What the back office's landing list and editor (#76) show of a landing page without
 * rendering it: each page's venue count, and for one page its path, count and the title,
 * description and h1 the public page falls back to while staff wrote none. Shared holds the
 * contract because Cms may not use Search or Seo, which count and build those texts; the one
 * implementation is `Seo\Extension\LandingPagePreviewProvider`, and autowiring aliases this
 * interface to it (the only implementation in `src/`).
 */
interface LandingPagePreview
{
    /**
     * The published venues of every stored page, counted as the public page lists them.
     *
     * @return array<string, int> slug → count
     */
    public function venueCounts(): array;

    /**
     * The facts of a page from its fields, so a page not yet saved (a new region page) has
     * them too. The texts are ignored: the defaults are those of a page without its own.
     *
     * @param array<string, string|list<string>> $criteria the stored query of `/locations`, none for a region page
     */
    public function facts(string $slug, string $name, LandingPageType $type, ?string $regionSlug, array $criteria): LandingPageFacts;
}
