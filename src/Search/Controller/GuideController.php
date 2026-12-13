<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\GuideQuery;
use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Shared\Http\PublicCache;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * One guide (#80, R-38, D3, D4): the article, then at most LIMIT venues of its stored `/locations`
 * query with a link to all of them, the FAQ and the author box. An unknown or not yet published
 * guide is a 404 with the kernel's `no-cache, private`; a 200 is cached until the next Zurich
 * midnight (P2), with `$now` taken before the queries (the listing's day seed).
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

        $listing = null;
        $listingQuery = [];
        if ([] !== $guide->criteria) {
            /** @var InputBag<string> $selection a query of `/locations` (texts and lists of texts), as the request's would be */
            $selection = new InputBag($guide->criteria);
            $criteria = SearchCriteria::fromQuery($selection, $this->knownTerms->all());
            $listingQuery = $criteria->toQuery();
            // A stored query whose every value was dropped would list every venue: show none instead.
            if ([] !== $listingQuery) {
                $listing = $this->listing->top($criteria, self::LIMIT, $request->getLocale());
                if ([] === $listing->cards) {
                    $listing = null;
                }
            }
        }

        return $this->render('search/guide/show.html.twig', [
            'guide' => $guide,
            'listing' => $listing,
            'listing_query' => $listingQuery,
        ])->setCache(PublicCache::listing($now));
    }
}
