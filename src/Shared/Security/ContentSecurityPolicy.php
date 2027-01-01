<?php

declare(strict_types=1);

namespace App\Shared\Security;

/**
 * The maps policy (#52, owner Q1): the near-me page loads the Google Maps JavaScript API.
 * It is Google's documented allowlist variant without a nonce, because a nonce would make the cached
 * page impossible (`CspNonce`), and without script `'unsafe-inline'`, because our loader is a file.
 * Its `style-src 'unsafe-inline'` works only while no hash or nonce sits in `style-src` (MDN: either
 * makes the browser ignore `'unsafe-inline'`), so this policy must never take one.
 *
 * A route opts in through its `_csp` default; `SecurityHeadersListener` reads it. `geolocation=(self)`
 * is granted on that route only.
 *
 * `REGION_MAP` (GH-98) is the same policy without `geolocation`, for a region page that shows the map. It is set per
 * response by `LandingPageController`, not as a route default: the landing route serves every other landing page too,
 * and without a key or a venue a region page has no map.
 *
 * The detail page's Google rating (#53) is not a route default: `venue_google_rating()` sets the same
 * request attribute to `GOOGLE_PLACES` only when it renders Google's element, so keyless detail pages,
 * venues without a place ID and hidden ratings keep the site policy; `geolocation` stays `()`.
 * `GOOGLE_PLACES_POLICY` is the maps policy plus the one Google-owned source Google's CSP guide lists
 * beyond it, `frame-src https://*.google.com` (developers.google.com/maps/documentation/javascript/
 * content-security-policy, allowlist variant, verified 2026-11-05). Same rule: no nonce, no hash.
 * It also carries the site policy's video hosts in `frame-src` (#77): the detail page loads a venue's
 * YouTube or Vimeo frame only after the visitor's click, and that page may carry this policy.
 *
 * `PIN_MAP` (#85) is a route default on the two venue editors (`/admin/locations/{number}` and
 * `/konto/locations/{number}`, every route of each, because a failed card save re-renders the whole
 * editor with the address card): the site policy with the swisstopo tile host added to `img-src`, so
 * the `pin-map` island's `<img>` tiles load. It keeps the site policy's nonce.
 *
 * `UPLOADED_VIDEOS` (#105) is a route default on the screen of one invitation (`admin_invitations_show`) only: the site
 * policy with `media-src 'self'`, so that staff can play the videos an invited person uploaded. No public page plays
 * a video of our own.
 */
final class ContentSecurityPolicy
{
    public const string ROUTE_ATTRIBUTE = '_csp';
    public const string GOOGLE_MAPS = 'google_maps';
    public const string GOOGLE_MAPS_POLICY = "default-src 'none'; script-src 'self' 'unsafe-eval' blob: https://*.googleapis.com https://*.gstatic.com https://*.google.com https://*.ggpht.com https://*.googleusercontent.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; img-src 'self' data: https://*.googleapis.com https://*.gstatic.com https://*.google.com https://*.googleusercontent.com; font-src 'self' https://fonts.gstatic.com; connect-src 'self' data: blob: https://*.googleapis.com https://*.google.com https://*.gstatic.com; worker-src blob:; form-action 'self'; base-uri 'none'; frame-src https://www.google.com; frame-ancestors 'none'";
    public const string REGION_MAP = 'region_map';
    public const string GOOGLE_PLACES = 'google_places';
    public const string GOOGLE_PLACES_POLICY = "default-src 'none'; script-src 'self' 'unsafe-eval' blob: https://*.googleapis.com https://*.gstatic.com https://*.google.com https://*.ggpht.com https://*.googleusercontent.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; img-src 'self' data: https://*.googleapis.com https://*.gstatic.com https://*.google.com https://*.googleusercontent.com; font-src 'self' https://fonts.gstatic.com; connect-src 'self' data: blob: https://*.googleapis.com https://*.google.com https://*.gstatic.com; worker-src blob:; form-action 'self'; base-uri 'none'; frame-src https://www.google.com https://*.google.com https://www.youtube-nocookie.com https://player.vimeo.com; frame-ancestors 'none'";
    public const string PIN_MAP = 'pinmap';
    public const string PIN_MAP_TILE_HOST = 'https://wmts.geo.admin.ch';
    public const string UPLOADED_VIDEOS = 'uploaded_videos';
    public const string GOOGLE_MAPS_PERMISSIONS = 'camera=(), microphone=(), geolocation=(self), payment=()';
}
