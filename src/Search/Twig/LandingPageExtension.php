<?php

declare(strict_types=1);

namespace App\Search\Twig;

use App\Search\LandingPageHeading;
use App\Search\LandingPageUrls;
use App\Search\ReadModel\LandingPageView;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The landing page's heading, `landing_page_heading(page)`, and its links (#66): `landing_page_path(slug)` and `landing_page_breadcrumb(page, chain)`,
 * the items of `components/_breadcrumb.html.twig` and `breadcrumb_jsonld()`: Home, the parent chain
 * (top first, LandingPageQuery::related()'s `breadcrumb`), the page itself without a URL. URLs are
 * absolute, as the BreadcrumbList needs them.
 */
final class LandingPageExtension
{
    public function __construct(
        private readonly LandingPageUrls $urls,
        private readonly UrlGeneratorInterface $router,
        private readonly TranslatorInterface $translator,
        private readonly LandingPageHeading $heading,
    ) {
    }

    #[AsTwigFunction('landing_page_heading')]
    public function heading(LandingPageView $page): string
    {
        return $this->heading->for($page);
    }

    #[AsTwigFunction('landing_page_path')]
    public function path(string $slug): string
    {
        return $this->urls->path($slug);
    }

    /**
     * @param list<LandingPageView> $chain
     *
     * @return list<array{name: string, url?: string}>
     */
    #[AsTwigFunction('landing_page_breadcrumb')]
    public function breadcrumb(LandingPageView $page, array $chain): array
    {
        $items = [['name' => $this->translator->trans('landing.breadcrumb_home', [], 'search'), 'url' => $this->router->generate('home', [], UrlGeneratorInterface::ABSOLUTE_URL)]];
        foreach ($chain as $parent) {
            $items[] = ['name' => $parent->name, 'url' => $this->urls->path($parent->slug, UrlGeneratorInterface::ABSOLUTE_URL)];
        }
        $items[] = ['name' => $page->name];

        return $items;
    }
}
