<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\GuideQuery;
use App\Search\ReadModel\GuideView;
use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\ListingPage;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Shared\Http\PublicCache;
use App\Shared\Translation\LocalizedRoutes;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * One guide (#80, R-38, D3, D4): the article, then at most LIMIT venues of its stored `/locations`
 * query with a link to all of them, the FAQ and the author box. An unknown or not yet published
 * guide is a 404 with the kernel's `no-cache, private`; a 200 is cached until the next Zurich
 * midnight (P2), with `$now` taken before the queries (the listing's day seed).
 * The staff preview of a saved one lives here because Cms may not use Search (issue #36); its
 * `/admin` path gives it the firewall and the `no-store` and `noindex` headers.
 */
final class GuideController extends AbstractController
{
    public const int LIMIT = 12;

    private const string SLUG = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public function __construct(
        private readonly GuideQuery $guides,
        private readonly ListingQuery $listing,
        private readonly KnownTermsQuery $knownTerms,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: ['de' => '/ratgeber/{slug}'], name: 'guide', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function __invoke(Request $request, string $slug): Response
    {
        $now = $this->clock->now();
        $guide = $this->guides->bySlug($slug, $now);
        if (null === $guide) {
            throw $this->createNotFoundException();
        }

        return $this->render('search/guide/show.html.twig', ['guide' => $guide, ...$this->venues($guide, $request->getLocale())])
            ->setCache(PublicCache::listing($now));
    }

    #[Route('/admin/ratgeber/{id}/vorschau', name: 'admin_guides_preview', requirements: ['id' => Requirement::UUID], methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    #[IsGranted('ROLE_EDITOR')]
    public function preview(Request $request, string $id): Response
    {
        $guide = $this->guides->byId($id, $this->clock->now());
        if (null === $guide) {
            throw $this->createNotFoundException();
        }

        return $this->render('admin/cms/guides/preview.html.twig', ['guide' => $guide, 'id' => $id, ...$this->venues($guide, $request->getLocale())]);
    }

    /**
     * The venues of the guide's stored query, null for none, and that query for the link to all of them.
     *
     * @return array{listing: ListingPage|null, listing_query: array<string, string|list<string>>}
     */
    private function venues(GuideView $guide, string $locale): array
    {
        $listing = null;
        $listingQuery = [];
        if ([] !== $guide->criteria) {
            /** @var InputBag<string> $selection a query of `/locations` (texts and lists of texts), as the request's would be */
            $selection = new InputBag($guide->criteria);
            $criteria = SearchCriteria::fromQuery($selection, $this->knownTerms->all());
            $listingQuery = $criteria->toQuery();
            // A stored query whose every value was dropped would list every venue: show none instead.
            if ([] !== $listingQuery) {
                $listing = $this->listing->top($criteria, self::LIMIT, $locale);
                if ([] === $listing->cards) {
                    $listing = null;
                }
            }
        }

        return ['listing' => $listing, 'listing_query' => $listingQuery];
    }
}
