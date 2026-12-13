<?php

declare(strict_types=1);

namespace App\Shared\ValueObject;

/**
 * One landing page as the back office previews it (#76, LandingPagePreview): its path, the
 * venues it lists, and the title, meta description and h1 the public page shows while staff
 * wrote none. Shared holds it because LandingPagePreview returns it and Shared uses no module.
 */
final readonly class LandingPageFacts
{
    public function __construct(
        public string $path,
        public int $count,
        public string $defaultTitle,
        public string $defaultDescription,
        public string $defaultH1,
    ) {
    }
}
