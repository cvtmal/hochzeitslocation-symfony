<?php

declare(strict_types=1);

namespace App\Search;

use App\Search\ReadModel\LandingPageView;
use App\Shared\ValueObject\LandingPageType;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The heading of a `landing_pages` row: the h1 staff wrote, else `landing.h1.*` built from the
 * page's name. The one place for this rule, for the page itself, its row on the home page and
 * the back office's preview.
 */
final readonly class LandingPageHeading
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function for(LandingPageView $page): string
    {
        return $page->h1 ?? $this->translator->trans(
            LandingPageType::Region === $page->type ? 'landing.h1.region' : 'landing.h1.other',
            ['name' => $page->name],
            'search',
        );
    }
}
