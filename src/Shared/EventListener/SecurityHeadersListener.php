<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use App\Shared\Security\ContentSecurityPolicy;
use App\Shared\Security\CspNonce;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * SEC-1 on every main response, `/admin` included. The priority puts it after ResponseListener
 * (0), which fills in Content-Type, and before Symfony's own CSP removal and the toolbar (-128):
 * ErrorListener and ProfilerController already lift the policy from debug pages, so there is no
 * debug branch here, and a page re-rendered at 422 keeps its CSP.
 *
 * One route (`nearby`, #52) opts in through its `_csp` default; the detail page's rating (#53) sets
 * `google_places` and a region page with a map (GH-98) `region_map` per response; the venue editors (#85) opt into `pinmap`, which is `POLICY` with the
 * swisstopo tile host in `img-src` and keeps the nonce; the invitation screen (#105) opts into
 * `uploaded_videos`, which is `POLICY` with `media-src 'self'`; everything else keeps `POLICY`.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -10)]
final class SecurityHeadersListener
{
    private const string POLICY = "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-src https://www.google.com https://www.youtube-nocookie.com https://player.vimeo.com; frame-ancestors 'none'";

    public function __construct(
        private readonly CspNonce $nonce,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $csp = $event->getRequest()->attributes->get(ContentSecurityPolicy::ROUTE_ATTRIBUTE);
        $maps = ContentSecurityPolicy::GOOGLE_MAPS === $csp;
        $headers = $event->getResponse()->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        // Not no-referrer: #13's no-JS toggle and #14's CSRF fallback read the same-origin Referer.
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', $maps ? ContentSecurityPolicy::GOOGLE_MAPS_PERMISSIONS : 'camera=(), microphone=(), geolocation=(), payment=()');

        if ($event->getRequest()->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        if (str_starts_with((string) $headers->get('Content-Type'), 'text/html')) {
            // Neither Google policy takes a nonce: one would disable its style 'unsafe-inline'.
            $headers->set('Content-Security-Policy', match (true) {
                $maps, ContentSecurityPolicy::REGION_MAP === $csp => ContentSecurityPolicy::GOOGLE_MAPS_POLICY,
                ContentSecurityPolicy::GOOGLE_PLACES === $csp => ContentSecurityPolicy::GOOGLE_PLACES_POLICY,
                default => $this->policy($csp),
            });
        }
    }

    private function policy(mixed $csp): string
    {
        $policy = match ($csp) {
            ContentSecurityPolicy::PIN_MAP => str_replace("img-src 'self'", "img-src 'self' ".ContentSecurityPolicy::PIN_MAP_TILE_HOST, self::POLICY),
            ContentSecurityPolicy::UPLOADED_VIDEOS => self::POLICY."; media-src 'self'",
            default => self::POLICY,
        };

        if (!$this->nonce->used()) {
            return $policy;
        }

        return str_replace("script-src 'self'", \sprintf("script-src 'self' 'nonce-%s'", $this->nonce->value()), $policy);
    }
}
