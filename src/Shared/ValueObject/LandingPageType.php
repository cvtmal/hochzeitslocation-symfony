<?php

declare(strict_types=1);

namespace App\Shared\ValueObject;

/**
 * What a landing page lists (#66): a region's venues, the venues of a kind or of a modifier
 * (both a stored search), or a region's venues narrowed by such a search. Stored in
 * `landing_pages.type` (chk_landing_pages_type); chk_landing_pages_shape ties the type to
 * the page's region and criteria.
 *
 * It lives in Shared because the entity (Cms) and the public read model (Search) both name
 * it and neither module may use the other.
 */
enum LandingPageType: string
{
    case Region = 'region';
    case Kind = 'kind';
    case Modifier = 'modifier';
    case Combo = 'combo';
}
