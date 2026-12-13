<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\WhereSuggestion;
use App\Search\ReadModel\WhereSuggestionQuery;
use App\Shared\Http\PublicCache;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The home search's "Wo?" suggestions (#72): `GET /_search/wo?q=` → `{"suggestions": [...]}` with
 * entries `{"type": "region"|"lake"|"town", "label", "hint", "value"}`, regions first. The hint
 * is translated here, so the script carries no copy. Unlocalized, noindex, no session, publicly
 * cacheable like `_search_places`.
 */
final class WhereSuggestionsController extends AbstractController
{
    public function __construct(
        private readonly WhereSuggestionQuery $query,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/_search/wo', name: '_search_where', methods: ['GET'])]
    #[Cache(maxage: PublicCache::PLACES_BROWSER_TTL, smaxage: PublicCache::PAGE_TTL, public: true)]
    public function __invoke(Request $request): JsonResponse
    {
        // all() never throws; get('q') would answer ?q[]=x with a 400.
        $q = $request->query->all()['q'] ?? '';
        $suggestions = \is_string($q) ? $this->query->suggest($q) : [];

        return new JsonResponse(
            ['suggestions' => array_map($this->entry(...), $suggestions)],
            headers: ['X-Robots-Tag' => 'noindex'],
        );
    }

    /**
     * @return array{type: string, label: string, hint: string, value: string}
     */
    private function entry(WhereSuggestion $suggestion): array
    {
        return [
            'type' => $suggestion->type,
            'label' => $suggestion->label,
            'hint' => $this->translator->trans('home.search.hint.'.$suggestion->type, [], 'search'),
            'value' => $suggestion->value,
        ];
    }
}
