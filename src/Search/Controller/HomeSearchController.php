<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\HomeSearchTarget;
use App\Search\LandingPageUrls;
use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\LandingPageQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Search\ReadModel\WhereSuggestion;
use App\Search\ReadModel\WhereSuggestionQuery;
use App\Search\ValueObject\GuestBand;
use App\Shared\Http\PublicCache;
use App\Venues\ValueObject\VenueKind;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The home search's target (#72, D1): `GET /_search/suche?ort=&wo=&kind=&guests=` plus the topics
 * `setting[]`, `ceremony[]` and `amenity[]` answers a 302 to a landing page or to `/locations`
 * (rules in HomeSearchTarget). `ort` is the chosen suggestion's
 * value; without a valid one the typed `wo` takes its first suggestion, so the form works without
 * JS. A parameter that is not a string, an unknown kind, band or topic, counts as absent: never a 4xx.
 */
final class HomeSearchController extends AbstractController
{
    /** The parameters of `/locations` that the search passes on as topics ("Am See", "Freie Trauung", "Draussen"). */
    private const array TOPICS = ['setting', 'ceremony', 'amenity'];

    public function __construct(
        private readonly WhereSuggestionQuery $suggestions,
        private readonly LandingPageQuery $landingPages,
        private readonly LandingPageUrls $landingPageUrls,
        private readonly KnownTermsQuery $knownTerms,
    ) {
    }

    #[Route('/_search/suche', name: 'home_search', methods: ['GET'])]
    #[Cache(maxage: PublicCache::PLACES_BROWSER_TTL, smaxage: PublicCache::PAGE_TTL, public: true)]
    public function __invoke(Request $request): RedirectResponse
    {
        $query = $request->query->all();
        $text = mb_substr(trim(self::string($query['wo'] ?? null)), 0, WhereSuggestionQuery::MAX_INPUT);

        $ort = self::string($query['ort'] ?? null);
        $where = '' === $ort ? null : $this->suggestions->byValue($ort);
        if (null === $where && '' !== $text) {
            $where = $this->suggestions->first($text);
        }

        $kind = VenueKind::tryFrom(self::string($query['kind'] ?? null));
        $guestsRaw = self::string($query['guests'] ?? null);
        $guests = 1 === preg_match('/^\d{1,6}$/D', $guestsRaw) ? GuestBand::tryFrom((int) $guestsRaw) : null;

        $topics = $this->topics($query);

        $target = HomeSearchTarget::for($where, $text, $kind, $guests, $this->hallCombo($where, $kind, $guests), $topics);
        $url = null !== $target['slug']
            ? $this->landingPageUrls->path($target['slug'])
            : $this->generateUrl($target['route'], $target['parameters']);

        return new RedirectResponse($url, 302, ['X-Robots-Tag' => 'noindex']);
    }

    /**
     * The topics as the listing's codec reads and writes them, so a value it would drop never reaches the URL.
     *
     * @param array<mixed> $query
     *
     * @return array<string, string|list<string>>
     */
    private function topics(array $query): array
    {
        $raw = array_intersect_key($query, array_flip(self::TOPICS));
        if ([] === $raw) {
            return [];
        }
        /** @var InputBag<string> $selection a query of `/locations` (texts and lists of texts), as the request's would be */
        $selection = new InputBag($raw);

        return SearchCriteria::fromQuery($selection, $this->knownTerms->all())->toQuery();
    }

    private function hallCombo(?WhereSuggestion $where, ?VenueKind $kind, ?GuestBand $guests): bool
    {
        if (null === $where || !$where->isRegion() || VenueKind::Hall !== $kind || null !== $guests) {
            return false;
        }
        \assert(null !== $where->pageSlug);

        return null !== $this->landingPages->bySlug($where->pageSlug.LandingPageUrls::COMBO_SUFFIX);
    }

    private static function string(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
