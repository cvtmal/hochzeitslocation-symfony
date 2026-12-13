<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Shared\Http\PublicCache;
use App\Shared\ValueObject\PageLinks;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The full public list `/locations` (LP-1…LP-6; #66 moved it from the old plural path, which
 * answers a 301 through LegacyListingPathController). Every filter lives in the query string
 * (#6 codec). A page beyond the last answers 404, never a redirect (S5); invalid values are
 * ignored. No session, publicly cacheable (S10): a page until the next Zurich midnight (the day's
 * order seed), the thrown 404 for an hour (the attribute); no X-Robots-Tag: the template's robots
 * meta marks every URL with a query `noindex, follow` (#66, D10).
 */
final class ListingController extends AbstractController
{
    public function __construct(
        private readonly ListingQuery $listing,
        private readonly KnownTermsQuery $knownTerms,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: ['de' => '/locations'], name: 'listing', methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::MISSING_TTL)]
    public function __invoke(Request $request): Response
    {
        $criteria = SearchCriteria::fromQuery($request->query, $this->knownTerms->all());
        // Before the query, which takes its day seed then: a render crossing midnight must not
        // store yesterday's order with a full day's lifetime.
        $now = $this->clock->now();
        $page = $this->listing->results($criteria, $request->getLocale());
        if ($criteria->page > $page->lastPage) {
            throw $this->createNotFoundException();
        }

        $response = $this->render('search/listing.html.twig', [
            'criteria' => $criteria,
            'page' => $page,
            'page_links' => PageLinks::around($page->page, $page->lastPage),
        ]);

        return $response->setCache(PublicCache::listing($now));
    }
}
