<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\HomeSearchTarget;
use App\Search\LandingPageUrls;
use App\Search\ReadModel\LandingPageQuery;
use App\Search\ReadModel\WhereSuggestion;
use App\Search\ReadModel\WhereSuggestionQuery;
use App\Search\ValueObject\GuestBand;
use App\Shared\Http\PublicCache;
use App\Venues\ValueObject\VenueKind;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The home search's target (#72, D1): `GET /_search/suche?ort=&wo=&kind=&guests=` answers a 302 to
 * a landing page or to `/locations` (rules in HomeSearchTarget). `ort` is the chosen suggestion's
 * value; without a valid one the typed `wo` takes its first suggestion, so the form works without
 * JS. A parameter that is not a string, an unknown kind or band, counts as absent: never a 4xx.
 */
final class HomeSearchController extends AbstractController
{
    public function __construct(
        private readonly WhereSuggestionQuery $suggestions,
        private readonly LandingPageQuery $landingPages,
        private readonly LandingPageUrls $landingPageUrls,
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

        $target = HomeSearchTarget::for($where, $text, $kind, $guests, $this->hallCombo($where, $kind, $guests));
        $url = null !== $target['slug']
            ? $this->landingPageUrls->path($target['slug'])
            : $this->generateUrl($target['route'], $target['parameters']);

        return new RedirectResponse($url, 302, ['X-Robots-Tag' => 'noindex']);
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
