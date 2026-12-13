# #66 landing-pages — outcome (2026-12-13)

## Delivered
The list moved from `/hochzeitslocations` to `/locations`, and 52 landing pages (37 region, 11 kind, 3 modifier, 1 combo) now live at `/<slug>`, built from the owner's workbook and stored in the new table `landing_pages`. Each page is the listing's hero band, an unpaginated lean card list of its selection, staff texts, sections, an FAQ (with `FAQPage` JSON-LD) and "Verwandte Seiten". A page with fewer than 3 venues is `noindex, follow`; a filtered `/locations` URL is `noindex, follow` without canonical. v1's canton/town/kind landing machinery, its back-office screens and its `landing.*` text blocks are gone; the texts of single-canton pages and of eight kinds are carried into `landing_pages` by a migration. Every old URL (`/hochzeitslocations`, `/hochzeitslocations/<canton|kind>`, `/hochzeitslocations/<canton>/<town>`) answers one cacheable 301 to a 200. The sitemap lists the indexable landing pages and `/fuer-locations`; `llms.txt` lists both. A changed venue region set now purges the listings cache.

## Interfaces
- Routes: `listing` `/locations`; `listing_landing` `/{slug}` and `listing_landing_combo` `/{region}/hochzeitssaal` (priority -100, last); `legacy_listing`, `legacy_listing_landing` `/hochzeitslocations/{slug}`, `legacy_listing_town` `/hochzeitslocations/{canton}/{town}` (`Search\Controller\LegacyListingPathController`).
- Table `landing_pages` (migration `Version20261212234056`, 52 seeded rows from `data/landing/seed.json`); `Version20261213024154` carries `landing.canton|kind.*` texts and deletes every `content_blocks` row under `landing.%` (runbook `docs/operations.md` § Landing pages (#66)).
- `Shared\ValueObject\LandingPageType`; `Shared\Extension\SitemapSource` (tagged, ordered by priority).
- `Cms\Entity\LandingPage`, `Cms\Repository\LandingPageRepository`, `Cms\Command\SaveLandingPage` (+ handler, reserved first segments refused).
- `Search\ReadModel\LandingPageQuery` (`bySlug`, `hubs`, `related`, `all`) → `LandingPageView` (`selection()`); `ListingQuery::all()` (no LIMIT); `SearchCriteria::$region`, `$capacityMin` (`region`, `capacity_min`).
- `Search\LegacyLandingTargets` (canton → region / canton filter, old kind slug → kind, kind → page), `Search\ReadModel\LegacyTownLookup::id()`.
- `Seo\LandingPageMeta`; Twig `landing_seo(page, count, has_query)`, `faq_jsonld(items, markdown = false)` (one builder `Seo\FaqPageJsonLd`, shared with #69's detail page), `staff_markdown` filter, `Search\LandingPageUrls`.
- `Portal\Extension\OfferSitemapSource`; parameter `landing.min_venues: 3` in every environment.
- Templates `search/landing.html.twig`, `search/landing/_card.html.twig` (lean card); SCSS `search/_landing.scss`.
- `AssignVenueRegions` gained `bool $purgeListings = true`.

## How to use it
- New landing page or text change: dispatch `SaveLandingPage` (`src/Cms/Command/SaveLandingPage.php`); a back-office screen is not built (#76).
- New criteria for a page: extend `LandingPageView::selection()` and `SearchCriteria` (`src/Search/ReadModel/`).
- Another public page for the sitemap: implement `Shared\Extension\SitemapSource` in its module (see `src/Portal/Extension/OfferSitemapSource.php`).

## Decisions
- Lean card (P7): `_card` at 250 cards is 60.2 KB gzip; the lean card holds 54.8 KB with full texts. Undo: switch the template include.
- `faq_jsonld` twin merged (D-020): #69's `FaqPageJsonLd` kept, #66's `FaqJsonLd` deleted; the landing page passes `true` so Markdown answers render to HTML.
- Old kind slugs of kind `special` go to `/besondere-locations` (the plan had them on `/locations?kind[0]=special`); one line in `LegacyLandingTargets::KIND_PAGE`.
- Town URLs go to `/locations?place=<id>&radius=0` as planned, even where a town landing page exists (e.g. Winterthur shows 0 results there, `/winterthur` has venues). Undo: map towns with a page in `LegacyLandingTargets`.
- `ChangeVenueRegionsHandler` purges listings on every change; relocate/import pass `purgeListings: false` (they purge once per run themselves); `app:venues:recompute-regions` lost its own lake purge.
- Landing hero from md: its band keeps the page ground off its last 2.25rem (no filter bar straddles it).

## Deviations
- 404s of the legacy routes follow `LegacyVenuePathController` (the plan named `LegacyNearbyPathController`, which has none).
- Extra `LegacyTownLookupTest` (read-model rule). `LlmsTxtTest`'s link count was already off on main (#68 `/am-see`); set to 22.
- `/fuer-locations` added to sitemap and `llms.txt` here instead of carried forward (#67 had landed).

## Carried forward
- `templates/layout/_header.html.twig:3` names the deleted route `listing_town` in `on_listing` (#67 hotspot; harmless, remove).
- Footer partial `seo/_footer_cantons.html.twig` keeps its old file name (#67 hotspot).
- Chips and controls for `region` and `capacity_min`; the slot resets do not drop them (#78).
- Lean card's tier badge call (`templates/search/landing/_card.html.twig`) sits on its own line; #65 aligns it with `_card` when it lands (#65 is not on main).
- Old Wix venue URLs (D-017); `/im-freien` without "Garten" (O1).
- Fallback copy reads badly on modifier/kind pages ("Hochzeitssaal: Hochzeitslocations") (#76 or a copy pass).
- Town URL → town landing page where one exists (product decision, see Decisions).
- `tests/Load/live-canton.sql` stale (min_venues 5, no region recompute) — perf only.
- `MediaPublisherTest` flaky once (untouched). validate-html warning on `/locations` (aria-hidden + hidden in `search/filter/_region_form.html.twig:70`) also on main — not scheduled.
- Review minors, not scheduled: `/hochzeitslocations?_locale=xx` (or `_locale[]=`) answers 500 because the 301 passes the whole query to `generateUrl`; `SaveLandingPage` accepts any `a/b` slug although only `{region}/hochzeitssaal` has a route (latent until #75/#76 save pages); `SearchCriteria::MAX_REGION` 64 is below what a region slug may hold (latent, longest seeded 19).

## Verification
- Gates: see the Changes log of the plan (Segment 3) for `make cs-fix`, `lint`, `test`, `perf-check`, `deploy-test`, `release-check`, `workflow-lint`.
- Headless Chrome (CDP, real 390 px viewport) and 1440 px: `/zuerich`, `/vierwaldstaettersee`, `/hochzeitssaal`, `/zuerich/hochzeitssaal` (empty), `/aargau` (2 venues, noindex), `/locations`, `/locations?page=2`, `/`: no overflow, no break; one hero-edge issue fixed and re-shot.
- curl: `/hochzeitslocations` → `/locations`; `/hochzeitslocations/zuerich` → `/zuerich`; `/schloss`; `/zunfthaus` and `/besondere` → `/besondere-locations`; `/zuerich/winterthur` → `/locations?place=…&radius=0`: each one 301, target 200. Sitemaps hold no old URL; venue breadcrumbs link `/zuerichsee`, `/st-gallen`, `/am-rhein` (200).
- `make validate-html` `/zuerich`: clean; `/locations`: 0 errors, 1 warning (pre-existing).
- Pending a human: a real phone.
