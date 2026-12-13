<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\CuratedEntry;
use App\Search\ReadModel\CuratedListQuery;
use App\Search\ReadModel\ListingCard;
use App\Search\ReadModel\ListingPage;
use App\Search\ReadModel\ListingQuery;
use App\Shared\Http\PublicCache;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * `/die-schoensten-hochzeitslocations` (#81, R-40): the staff's hand-picked venues in their order,
 * each with its text. Not a filter result: the list is `curated_list_entries`. Always 200, also
 * without an entry (P9); `noindex, follow` below `%landing.min_venues%` visible entries (D6).
 */
final class CuratedListController extends AbstractController
{
    public function __construct(
        private readonly CuratedListQuery $curated,
        private readonly ListingQuery $listing,
    ) {
    }

    #[Route(path: ['de' => '/die-schoensten-hochzeitslocations'], name: 'curated_list', methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::PAGE_TTL, staleWhileRevalidate: PublicCache::STALE_TTL, staleIfError: PublicCache::STALE_TTL)]
    public function __invoke(Request $request): Response
    {
        $entries = $this->curated->entries();
        $cards = $this->listing->cardsByNumbers(
            array_map(static fn (CuratedEntry $entry): int => $entry->number, $entries),
            $request->getLocale(),
            1,
        );
        $byNumber = [];
        foreach ($cards as $card) {
            $byNumber[$card->number] = $card;
        }

        /** @var list<array{card: ListingCard, text: string}> $items a card the listing no longer has drops its entry */
        $items = [];
        foreach ($entries as $entry) {
            if (isset($byNumber[$entry->number])) {
                $items[] = ['card' => $byNumber[$entry->number], 'text' => $entry->text];
            }
        }
        $count = \count($items);

        return $this->render('search/curated.html.twig', [
            'items' => $items,
            'listing' => ListingPage::of(array_column($items, 'card'), $count, 1, max(1, $count)),
            'indexable' => $this->curated->isIndexable(),
        ]);
    }
}
