<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * A region without a region page, as the landing editor (#76) presets a new one: slug and
 * name of the region, and the slug of its parent region's page (the breadcrumb), if any.
 */
final readonly class NewRegionPage
{
    public function __construct(
        public string $regionSlug,
        public string $name,
        public ?string $parentSlug,
    ) {
    }
}
