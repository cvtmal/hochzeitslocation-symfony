<?php

declare(strict_types=1);

namespace App\Venues\Command;

/**
 * Purge the listing, the landing pages (#66) and the sitemaps from the HTTP cache
 * (HttpCachePurger::purgeListings()). Dispatch it from a Venues handler with
 * DispatchAfterCurrentBusStamp, so it runs only after the change committed.
 */
final readonly class PurgeListingsCache
{
}
