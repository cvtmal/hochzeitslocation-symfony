<?php

declare(strict_types=1);

namespace App\Seo\Twig;

use App\Search\ReadModel\AuthorView;
use App\Search\ReadModel\ExpertReportView;
use App\Search\ReadModel\GuideView;
use App\Search\ReadModel\LandingFooter;
use App\Search\ReadModel\LandingPageView;
use App\Search\ReadModel\ListingPage;
use App\Search\ReadModel\SearchCriteria;
use App\Seo\AboutPageJsonLd;
use App\Seo\ArticleJsonLd;
use App\Seo\BreadcrumbJsonLd;
use App\Seo\ExpertReportMeta;
use App\Seo\FaqPageJsonLd;
use App\Seo\GuideMeta;
use App\Seo\HomeMeta;
use App\Seo\JsonLdScript;
use App\Seo\LandingPageMeta;
use App\Seo\ListingJsonLd;
use App\Seo\ListingMeta;
use App\Seo\MetaDescription;
use App\Seo\PersonJsonLd;
use App\Seo\SiteJsonLd;
use App\Seo\ValueObject\PageMeta;
use App\Seo\ValueObject\VenueDescriptionFacts;
use App\Seo\ValueObject\VenueFacts;
use App\Seo\VenueDescription;
use App\Seo\VenueJsonLd;
use App\Seo\VenueMeta;
use App\Shared\Markdown\MarkdownRenderer;
use App\Venues\ReadModel\VenueDetail;
use App\Venues\ReadModel\VenueSnippetFactsQuery;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\UrlHelper;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The seam between pages and Seo. Search and Venues never depend on Seo in PHP: their templates
 * call these functions.
 *
 * - `listing_seo(criteria, page)`, `venue_seo(venue)`: the PageMeta for `seo/_meta.html.twig`.
 * - `home_seo()`: the same for the home page (#36).
 * - `site_jsonld()`, `venue_jsonld(venue)`, `breadcrumb_jsonld(items)`, `listing_jsonld(page)`:
 *   a ready script block; `listing_jsonld` is empty for a page without cards.
 * - `faq_jsonld(items)`: the FAQPage script block (#69), empty for an empty list; the items are
 *   `{question, answer}` in page order (the detail page takes them from `venue_faq()`).
 * - `venue_breadcrumb(venue)`: the detail page's trail (#69), Startseite → primary region (else the
 *   full list) → venue; one list feeds the visible breadcrumb and `breadcrumb_jsonld()`.
 * - `landing_seo(page, count, has_query)`: the PageMeta of a landing page (#66); `faq_jsonld(faq, true)`
 *   takes its Markdown answers.
 * - `footer_landing_cantons()`: the hub regions' landing pages for the footer (#66), by name, from the
 *   cache item only, never a query (error pages render it).
 * - `guide_seo(guide)`: the PageMeta of a guide (#80); `guide_jsonld(guide)` its Article,
 *   `author_jsonld(author)` an author page's ProfilePage with the Person, `about_jsonld()` the
 *   AboutPage of `/ueber-uns`. The Organization they reference stays in `site_jsonld()` alone.
 * - `expert_report_seo(report)`, `expert_report_jsonld(report)`: the same two for an Erfahrungsbericht
 *   (#22), the Article with the cover as its image.
 */
final class SeoExtension
{
    private const int JSON_LD_IMAGES = 3;

    /** @var \WeakMap<VenueDetail, VenueFacts> a page asks twice, for its meta and its JSON-LD */
    private \WeakMap $venueFacts;

    public function __construct(
        private readonly ListingMeta $listingMeta,
        private readonly HomeMeta $homeMeta,
        private readonly VenueMeta $venueMeta,
        private readonly SiteJsonLd $siteJsonLd,
        private readonly VenueJsonLd $venueJsonLd,
        private readonly ListingJsonLd $listingJsonLd,
        private readonly LandingPageMeta $landingMeta,
        private readonly MarkdownRenderer $markdown,
        #[Autowire('%landing.min_venues%')]
        private readonly int $minVenues,
        private readonly UrlGeneratorInterface $urls,
        private readonly UrlHelper $urlHelper,
        private readonly LandingFooter $landingFooter,
        private readonly TranslatorInterface $translator,
        private readonly GuideMeta $guideMeta,
        private readonly ExpertReportMeta $expertReportMeta,
        private readonly VenueDescription $venueDescription,
        private readonly VenueSnippetFactsQuery $snippetFacts,
    ) {
        $this->venueFacts = new \WeakMap();
    }

    /**
     * @return list<array{name: string, slug: string}>
     */
    #[AsTwigFunction('footer_landing_cantons')]
    public function footerLandingCantons(): array
    {
        $hubs = $this->landingFooter->hubs();
        $collator = new \Collator($this->translator->getLocale());
        usort($hubs, static fn (array $a, array $b): int => (int) $collator->compare($a['name'], $b['name']));

        return $hubs;
    }

    #[AsTwigFunction('listing_seo')]
    public function listingSeo(SearchCriteria $criteria, ListingPage $page): PageMeta
    {
        return $this->listingMeta->for($criteria, $page);
    }

    #[AsTwigFunction('home_seo')]
    public function homeSeo(): PageMeta
    {
        return $this->homeMeta->for();
    }

    #[AsTwigFunction('venue_seo')]
    public function venueSeo(VenueDetail $venue): PageMeta
    {
        return $this->venueMeta->for($this->facts($venue));
    }

    #[AsTwigFunction('site_jsonld', isSafe: ['html'])]
    public function siteJsonLd(): string
    {
        return JsonLdScript::render($this->siteJsonLd->build());
    }

    #[AsTwigFunction('venue_jsonld', isSafe: ['html'])]
    public function venueJsonLd(VenueDetail $venue): string
    {
        return JsonLdScript::render($this->venueJsonLd->build($this->facts($venue)));
    }

    /**
     * @param list<array{name: string, url?: string}> $items
     */
    #[AsTwigFunction('breadcrumb_jsonld', isSafe: ['html'])]
    public function breadcrumbJsonLd(array $items): string
    {
        return JsonLdScript::render(BreadcrumbJsonLd::build($items));
    }

    /**
     * Absolute URLs, so the same items serve the page and the BreadcrumbList; the venue, last, has none.
     *
     * @return list<array{name: string, url?: string}>
     */
    #[AsTwigFunction('venue_breadcrumb')]
    public function venueBreadcrumb(VenueDetail $venue): array
    {
        $region = $venue->primaryRegion;

        return [
            ['name' => $this->translator->trans('breadcrumb.home', [], 'seo'), 'url' => $this->urls->generate('home', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            null === $region
                ? ['name' => $this->translator->trans('breadcrumb.listing', [], 'seo'), 'url' => $this->urls->generate('listing', [], UrlGeneratorInterface::ABSOLUTE_URL)]
                : ['name' => $region->name, 'url' => $this->urls->generate('listing_landing', ['slug' => $region->slug], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['name' => $venue->name],
        ];
    }

    /**
     * @param list<array{question: string, answer: string}> $items
     * @param bool                                          $markdown the answers are Markdown (a landing page, #66): render them to HTML, which the FAQ rich result accepts
     */
    #[AsTwigFunction('faq_jsonld', isSafe: ['html'])]
    public function faqJsonLd(array $items, bool $markdown = false): string
    {
        if ([] === $items) {
            return '';
        }
        if ($markdown) {
            $items = array_map(
                fn (array $item): array => ['question' => $item['question'], 'answer' => trim($this->markdown->render($item['answer']))],
                $items,
            );
        }

        return JsonLdScript::render(FaqPageJsonLd::build($items));
    }

    #[AsTwigFunction('listing_jsonld', isSafe: ['html'])]
    public function listingJsonLd(ListingPage $page): string
    {
        $data = $this->listingJsonLd->build($page);

        return null === $data ? '' : JsonLdScript::render($data);
    }

    #[AsTwigFunction('landing_seo')]
    public function landingSeo(LandingPageView $page, int $count, bool $hasQuery): PageMeta
    {
        return $this->landingMeta->for($page, $count, $hasQuery, $this->minVenues);
    }

    #[AsTwigFunction('guide_seo')]
    public function guideSeo(GuideView $guide): PageMeta
    {
        return $this->guideMeta->for($guide);
    }

    #[AsTwigFunction('guide_jsonld', isSafe: ['html'])]
    public function guideJsonLd(GuideView $guide): string
    {
        return JsonLdScript::render(ArticleJsonLd::build(
            $guide,
            $this->urls->generate('guide', ['slug' => $guide->slug], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->urls->generate('guide_author', ['slug' => $guide->author->slug], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->home(),
        ));
    }

    #[AsTwigFunction('expert_report_seo')]
    public function expertReportSeo(ExpertReportView $report): PageMeta
    {
        return $this->expertReportMeta->for($report);
    }

    #[AsTwigFunction('expert_report_jsonld', isSafe: ['html'])]
    public function expertReportJsonLd(ExpertReportView $report): string
    {
        return JsonLdScript::render(ArticleJsonLd::build(
            $report,
            $this->urls->generate('expert_report', ['slug' => $report->slug], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->urls->generate('guide_author', ['slug' => $report->author->slug], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->home(),
            null === $report->cover ? null : $this->urlHelper->getAbsoluteUrl($report->cover->shareImage()->url),
        ));
    }

    #[AsTwigFunction('author_jsonld', isSafe: ['html'])]
    public function authorJsonLd(AuthorView $author): string
    {
        return JsonLdScript::render(PersonJsonLd::build(
            $author,
            $this->urls->generate('guide_author', ['slug' => $author->slug], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->home(),
            null === $author->photo ? null : $this->urlHelper->getAbsoluteUrl($author->photo->largestUrl()),
        ));
    }

    #[AsTwigFunction('about_jsonld', isSafe: ['html'])]
    public function aboutJsonLd(): string
    {
        return JsonLdScript::render(AboutPageJsonLd::build(
            $this->urls->generate('about', [], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->home(),
        ));
    }

    private function home(): string
    {
        return $this->urls->generate('home', [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function facts(VenueDetail $venue): VenueFacts
    {
        return $this->venueFacts[$venue] ??= VenueFacts::fromDetail(
            $venue,
            $this->urls->generate('venue_show', ['slug' => $venue->slug], UrlGeneratorInterface::ABSOLUTE_URL),
            null === $venue->metaDescription
                ? $this->venueDescription->build(VenueDescriptionFacts::fromDetail($venue, $this->snippetFacts->for($venue->id)))
                : MetaDescription::fit($venue->metaDescription),
            array_map($this->urlHelper->getAbsoluteUrl(...), $venue->imageUrls(self::JSON_LD_IMAGES)),
        );
    }
}
