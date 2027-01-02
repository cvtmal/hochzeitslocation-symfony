---
paths:
  - "src/Search/**"
  - "templates/search/**"
  - "assets/styles/search/**"
  - "assets/js/region-filter.js"
  - "assets/js/near-me.js"
  - "assets/js/region-map.js"
  - "assets/js/live-count.js"
  - "assets/js/overlay.js"
  - "assets/js/overlay-form.js"
  - "assets/js/carousel.js"
  - "translations/search*"
  - "tests/Support/Search/**"
  - "admin-ui/tests/public/region-filter.test.js"
  - "admin-ui/tests/public/overlay-form.test.js"
  - "tests/{Unit,Integration,Application}/Search/**"
---

### Search

History and details: `docs/reference/module-history/search.md` (grep it, do not read it whole).

Home page, listing `/locations`, filters, landing pages, near-me page, guides, Profi-Empfehlungen, curated list, similar venues, autocomplete endpoints.

#### Filter state (`ReadModel\SearchCriteria`)

- It is the filter state and the URL codec, and the only owner of the parameter names. Filter UIs render it, never parse. Build it with `none()`, `fromQuery($query, $knownTermsQuery->all())`, `withPage()` or `withCanton()`; the class docblock has the grammar.
- Invalid, removed or unknown values are dropped silently, never a 4xx/5xx and never a redirect. Read `$query->all()` once and type-check; `get('q')` throws a 400 on `?q[]=`.
- `toQuery()` is canonical (fixed key order, sorted lists, defaults omitted). Build every URL from it (`listing_path()`, `http_build_query($criteria->toQuery())`).
- The filter set is column E «Suchfilter» of the workbook «Ausstattung» and nothing more (#78). `FilterSet::FIELDS` and `tests/Fixtures/Search/ausstattung-suchfilter.csv` hold it, `FilterSetTest` pins the codec to both. A new filter needs a field there. One exception: the price levels `medium` and `exclusive` (issue #24; the sheet asks for «günstig» only).
- `FILTER_CODES` lists the only codes that filter in a group; `offers()` is the one check. A code the URL accepts must have a control, or it narrows the results invisibly.
- `ALIAS_CODES`: `amenity=external_caterers` has no `taxonomy_terms` row; it matches `venues.catering` through `ListingSql::alias()`, so saved URLs keep working (#83). An alias needs a predicate there and a place in `FilterDataQuery::aliasBefore()`.
- `guests` takes any count 1–50000 and buckets it into a `GuestBand` on `capacity_max` alone; the column `capacity_min` is not read. The parameter `capacity_min` means `capacity_max >= N`.
- `region` is a string for one region (`region=zuerich`) and a list for several (`region[]=…`, sorted, at most `MAX_REGIONS`): OR among them, AND with every other filter; a lake is a region too (#20). It matches a `venue_regions` row of exactly that region: do not walk children, the region rules already give a venue both rows. Each region has its own chip; the controls are the checkboxes `region[]` in `filter/_where` and `filter/_lakes`, plus one for an active region without a popular chip.
- `capacity_min` has a chip but no control (landing pages set it).

#### Filter SQL and order

- The filter lives once in `ListingSql`, shared by cards, count, filter data, landing pages, near-me and similar venues. Its published predicate (`status = 'published'` plus a default-locale translation) is the only definition of "published" here; reuse `new ListingSql(SearchCriteria::none(), …)`.
- Groups combine with AND. Inside a group: OR for a descriptive facet (`setting`, `kind`, `style`, `price`; `ListingSql::OR_GROUPS` for the term groups), AND for a feature group (what a venue has) and `access`. A new term filter follows this rule (#59).
- `kind` matches the Haupt-Art (`venues.main_kind`) or a `kind` term. `free_ceremony` matches indoors or outdoors, `free_ceremony_outdoor` outdoors only. `kids` is a kids' room or a playground.
- NULL is unknown and never matches (`curfew`, `party`, `menu`, `catering`).
- D-035: `price[]` and `menu` match, and count as data, only for a venue that shows prices (`ListingSql::SHOWS_PRICES`, mirrors `Package::showsPrices()`). A test fixture for either needs a paid package.
- The radius centre must stay a joined `MATERIALIZED` CTE (`CROSS JOIN centre c`), or the planner skips `idx_venues_earth`. Name search folds through `geo_fold_de`/`geo_fold`; keep the guard `geo_fold_de(:q) <> ''`, or `LIKE '%%'` matches everything.
- Venues can lack a town, canton or pin. Always `LEFT JOIN towns`, and rank a nullable comparison with `IS TRUE` (NULL sorts first under `DESC`).
- Order (S6): `package_rank`, then `md5(id || day seed)` in Europe/Zurich from `ClockInterface`, then `id`. The one `ORDER BY` is in `ListingQuery::statementFor()`; `results()`, `all()`, `first()` and `top()` share it. Near-me (distance only, D-016), similar venues and the Merkliste keep their own order.
- `ListingQuery` entry points: `results()` listing page, `all()` every match for a landing page, `first()` home Spotlight, `heads()` the home page's rows, `top()` a guide's venues, `cardsByNumbers()` given numbers in the given order (Merkliste, near-me, curated list; unpublished ones are left out). Card columns and the town join are shared constants; change them there.
- Card photos are venue-level only (`room_id IS NULL`) and never more than `Package::photoLimit()` (S19). Visibility by package always goes through `Package` methods, never through a compared value in SQL, Twig or JS; `ListingSql::SHOWS_PRICES` is the one mirror.
- No card shows a rating; the Google rating is on the detail page only (D5 of #53).

#### Cache, sessions, headers

- Public pages here start no session and set no cookie.
- A page that shows the day's order or date-dependent content (listing, landing pages, home, guides) sets `PublicCache::listing($now)`, with `$now` taken before the query, or a render over midnight stores yesterday's order for a day. Near-me and the 301s use `PublicCache::page()`; the curated list has a day (`PAGE_TTL`).
- A thrown 404 gets its hour from `#[Cache(smaxage: PublicCache::MISSING_TTL)]`. An unknown landing slug or guide stays `no-cache, private` on purpose.
- Endpoints under `/_search/` are unlocalized, `X-Robots-Tag: noindex`, public. A new one needs rows in `PublicCacheHeadersTest`, `SecurityHeadersTest` and `PublicPagesStartNoSessionTest::INTERNAL_ROUTES`.

#### Routes and old URLs

- `listing_landing` (`/{slug}`) and `listing_landing_combo` (`/{region}/hochzeitssaal`) have `priority: -100` and must stay the last public routes, the only ones with a placeholder first segment (`LandingRoutesAreLastTest`). A new root route must not take a landing slug: see `ReservedPaths` in `### Shared`.
- A landing page is a row of Cms's `landing_pages`, read by SQL in `LandingPageQuery` (Search never uses a Cms class; the same holds for `guides`, `expert_reports`, `authors` and `curated_list_entries`). It lists its stored selection without pagination; the request's query never changes the list, and the page's region wins over the criteria.
- `LandingPageUrls` is the one slug → route mapping; in Twig `landing_page_path(slug)`.
- A former slug answers one 301 through `currentSlugFor()` (asked only after `bySlug()` misses), never a chain. A two-segment slug must end in `hochzeitssaal`, or no route reaches it.
- Only the clean `/locations` is indexable; every query, `page` included, is `noindex, follow` without canonical. A page past the last is a 404, never a redirect (S5).
- A filter state never moves onto a landing page's path (#66).
- "Verwandte Seiten" (`LandingPageQuery::related()`): hub regions whose rules share a canton are `siblings` of each other, so a rule edited in the CMS can change these links.
- `%landing.min_venues%` venues make a landing page indexable (`LandingPageQuery::indexable()`); the curated list uses the same number through `CuratedListQuery::isIndexable()`, the one rule for its robots tag, JSON-LD, sitemap and llms.txt.
- Old paths live only in the legacy controllers (`LegacyListingPathController`, `LegacyNearbyPathController` here); `NoOldPathLiteralTest` fails on `/hochzeitslocations` or `/hochzeitslocation-in-meiner-naehe` anywhere else, templates and catalogues included. The plain list and near-me 301s keep the query, landing paths drop it. Targets: `LegacyLandingTargets`. Old Wix venue URLs `/hochzeitslocations/<venue-slug>` stay a 404 (D-017).
- `LandingFooter` keeps the footer's hub links in the pool `cache.landing_pages`, because the footer must render without a query, on error pages too. `LandingPageQuery::regions()` writes it; a cold pool renders nothing.

#### Filter bar and overlays

- Never edit `search/_filter_bar.html.twig`; each slot file `search/filter/_{region,guests,more}.html.twig` is included twice (`part` `chips`, then `trigger`) and renders `<li class="filter-bar__item">`s.
- Every overlay is a plain GET form that works without JS. Its submit button sits in the overlay footer and joins through `form="<form id>"`. Take action, `except` and count URL from `listing_form(criteria, params)` and include `_hidden_state` with that `except`, or the other groups' filters are lost (the region form writes its own). `page` is never carried.
- Hiding rule: a control shows when a published venue has the data or the value is active, per value for terms and `access` (`filter_has_data()`, `filter_terms()` on `FilterDataQuery`). Without the "active" half, the value is dropped on the next submit, because `_hidden_state` skips the slot's own params. Data is not faceted. Only "Name eingeben" always shows. An unknown key throws.
- `_more.html.twig`'s `params` array drives the pill's N, its × link, the reset link and `_hidden_state`: a new filter in More goes in there. N counts params, not values.
- Filter labels with column-E wording are `filter.label.*` in `search`; the `venues` term labels belong to the detail page.
- Region form: `region-filter.js` reads its elements unguarded, so hide or disable, never remove one. Without any venue pin the form is canton-only; without any venue town the radius starts at 1, because radius 0 means "this town or ZIP only".
- Never write "Karte" as visible text in the filter bar (`ListingControllerTest`); the map's name stays in `aria-label`. Liechtenstein is an option but has no map path.
- `overlay-form.js` (`data-overlay-form`, `data-overlay-clear`): clear empties the visible controls and stays open, closing resets the form, hidden inputs are never touched. So a JS reset keeps a `capacity_min`, which has no control; only its chip's × (or the link without JS) drops it. Live count contract: `.claude/rules/frontend.md` (Overlays).
- The guests form has no submit button of its own, and each radio sits inside its label, so a Tab stop scrolls to its bubble.
- CSP: scripts position through `el.style.left/top`, never `setAttribute('style')`; no `style` attribute in templates.

#### Cards

- `search/_card` serves the listing, Merkliste, home Spotlight and near-me; include it with `only`. A change re-checks `/` at 390 and 1440, because `_home.scss` restyles it under `.home-spotlight`, and `/merkliste`. A page that stacks the card sets its own `flex`, width and height on `.card__media`.
- `search/landing/_card` is the lean card for landing pages, guides and the curated list. A rule on badges, price or picking applies to both cards (`CardPartialTest`).
- The title link stretches over the card and is its one accessible link and tab stop. Photo links carry `tabindex="-1" aria-hidden="true"`; buttons and the pick label sit above the overlay by `z-index`. The similar-venues card does the same with `.card__link`.
- Only the first slide keeps its alt (real alts are about 19 KB gzip on a full listing, #41). Image `sizes` follow the photo column in `_card.scss`: change both together.
- Index 0 is the LCP image (priority), index 1 is eager at low priority, the rest lazy. Do not raise the second one: it counts in the LCP.
- Pass `scrollable: false` to `_carousel` for one photo, or its track is a nameless tab stop. Test the flag with `??`, never `|default` (it turns `false` into the default).
- `heading` must be h1 to h6; the template prints `h` and the level apart because `RawTextScanner` reads a tag that starts with an expression as copy. `stats_page` blocks set a variable first for the same reason.
- The badges leave the heart's corner free and may take two lines (`.card__badges`): at 390 px a card is 173 px wide, so check a new badge there. The similar-venues card uses the same class.
- The price tag renders only through `card.package.showsPrices()`.
- `data-stats-venue` on the card counts impressions (`### Stats`): keep it on every list card.
- Optional card inputs (`distance`, `pick_form`) leave the markup unchanged when absent. `pick_form: 'anfrage-auswahl'` joins the checkboxes to `search/_pick_bar`, which must directly follow `.listing__results` (the sticky rule is a sibling selector). Ticks do not survive pagination.
- `card_picture()` returns null for a photo without variants; build a `Picture` only through it or after `hasVariants()`.
- `SimilarVenuesController` has no route on purpose: the Venues detail template embeds it with `render(controller(…))`, only when `Package::showsSimilar()` (Gratis), so Venues never depends on Search in PHP.

#### Home page and home search

- The home form goes to the resolver `home_search` (`/_search/suche`), which answers a 302. Every target rule is in `HomeSearchTarget::for()`, never in JS or Twig. It also takes the topics `setting[]`, `ceremony[]` and `amenity[]`, with the listing's codes; a region with a topic goes to `/locations`, not to its landing page.
- `WhereSuggestionQuery` finds a region by its name or one of its `regions.aliases` and always shows the name. `byValue()` re-checks the posted `ort`; a stale or tampered value falls back to the typed `wo`. A non-UUID must never reach a `uuid` column (SQLSTATE 22P02).
- Each `HomeCategory` needs a landing page in `HomeController::CATEGORY_PAGES`; `HomeController::SEARCH_KINDS` fixes the kind select.
- `HomeController` passes `rows` (`HomeRowsQuery`: `slug`, `label` (the page's name), `heading` (its h1, the row's title), `href`, `cards` with one photo each, for the pages in `ROW_PAGES`) and `guides` (the 3 newest). A page without a published venue has no row, and neither has a page whose slug staff changed: update `ROW_PAGES` then. A venue can stand in several rows.
- Between the rows stand three blocks: the kinds after the third row, the teasers after the sixth, the regions (`#regionen`, linked from the footer) after the ninth; with fewer rows each follows the last.
- The region tiles come from `LandingPageQuery::regions()`: every hub, and an area once it has a published venue. The picture is `LandingPageView::illustration()`, shared with the region page's head: a new picture needs both files in `assets/images/regions/` and its slug in `LandingPageView::ILLUSTRATED`. A region without one shows `images/teasers/karte.webp`.
- A landing page's heading (staff's `h1`, else `landing.h1.*`) comes from `LandingPageHeading`, in Twig `landing_page_heading(page)`: never repeat the fallback.
- The hero photo is the parameter `home.hero_photo` (hash of the original file); it shows only while its venue is published, then the first card's photo takes over.
- The photos of the 13 kind tiles are the parameter `home.tile_photos` (kind => hash, the hero's rule; ships empty), read by `HomeTilePhotosQuery` in one query, none without an entry. A kind without an entry, or whose photo is gone, keeps its illustration. A test sets entries by replacing that service before the first request.

#### Near-me page

- Without `GOOGLE_MAPS_JS_KEY` the page has no map element, no pins and no Google string. `nearby` is the only route with the `_csp` default `google_maps`; the legacy 301 has none, and a region page sets `region_map` per response (below).
- Key and Map ID are in the cached HTML: changing either needs a cache purge (`docs/operations.md`).
- A visitor's position is rounded to 2 decimals in `NearbyPoint::fromQuery()` and refused outside Switzerland plus 30 km; a typed town's centre is not rounded. States with a parameter (`lat`, `lng`, `ort`, `package`, whatever its value) are `noindex, follow` with the bare canonical.
- `?package=premium` (only that value) keeps the Premium venues, as pins and in the list: the filter is in `NearbyVenuesQuery`, before the cap. Both forms carry it as a hidden input, so `near-me.js` knows nothing of it. A new message with a venue count there takes `package`, as the headings do.
- `near-me.js` builds the map from the `callback`, never from the script's `load` event, which fires before `google.maps.importLibrary` exists. Names go in through `textContent`; no `innerHTML`, no `style`.
- Every pin of the whole-Switzerland map is in the page's `data-near-me-pins` attribute, up to `NearbyVenuesQuery::ALL_CAP` (1500). `NearbyHtmlBudgetTest` holds 1,000 pins at about 55 KB of the 60 KB budget; the site has about 900 venues since the eventlokale listings. When the test fails, load the pins from `/_search/pins` (the region pages' route) instead of raising the budget.
- With the position already allowed, `near-me.js` leaves the plain page for the located one by itself (`location.replace`), unless the visitor clicks or types first. The map waits for that decision, because every start is a paid map load.
- Pins group by point and package, so each pin has one package style. The map box is visible at a fixed height from the first paint, so nothing shifts.

#### Map of a region page (GH-98)

- Only a page of type `region` has it, with a `GOOGLE_MAPS_JS_KEY` and at least one venue; otherwise the page is the four-column list without a script. `LandingPageController` decides and sets the CSP (`region_map`: the maps policy, geolocation closed); never make it a route default, the landing route serves every landing page.
- The pins come from `/_search/pins?<listing query>` (`PinsController`, `NearbyVenuesQuery::matching()` on `ListingSql`), so list and map cannot disagree. Another page type needs only the condition in the controller.
- `near-me.js` draws both maps. `data-near-me-src` switches it to the region's rules: start after the page's load and once the box is in view, pins before Google, all packages at every zoom, the pin of the hovered or focused card raised. Every start is a paid map load, so never start it earlier.
- Below lg the panel is `display: none` until `region-map.js` sets `data-open`; a hidden box is never in view, which is what keeps the phone from loading the map before the tap. What the open map covers is `inert`.
- `sizes` of the cards beside the map is set in `landing.html.twig` and follows the grid in `_landing.scss`.

#### Guides, curated list, text blocks

- A guide is public from its `published_on` date in Europe/Zurich; drafts and future guides are 404. Guide pages have no `stats_page` block (P8 of #80).
- A guide whose stored query loses every value shows no venues; else it would list all of them.
- A guide's body renders through `article_body` (`Search\Twig\ArticleBodyExtension`): `staff_markdown`, then each `bild:<basename>` image as a `<picture>` (`search/guide/_article_image`); an unknown one prints nothing. Its pattern reads CommonMark's own `<img>`, pinned in `ArticleBodyExtensionTest`. `staff_markdown` alone leaves a `bild:` address in the page, so a new article-like page uses `article_body`.
- The video player is `components/_video.html.twig`, shared with the venue page: wrap it in an element with `data-venue-video` and load `js/venue-video.js`. A new place for videos updates `legal.privacy.videos.text`.
- `/profi-empfehlungen` and `/profi-empfehlungen/{slug}` (#22, `ExpertReportQuery`) follow the guide: the same date rule, cache and 404s, the guide's classes and `article_body`. The page shows the video above the h1 and the card of its one venue, none while that is unpublished.
- The badge «Von Profis empfohlen» on the profile (`badge.expert_recommended`), «Profi-Empfehlung» on cards (`badge.expert_recommended_short`), is derived, never stored: a venue has it while a report about it is published, whatever its package. The rule is `ExpertReportQuery::VENUE_IS_RECOMMENDED` (bind `:today`) for every card, repeated in `VenueDetailQuery` for the profile: keep both equal. The profile embeds `VenueExpertReportsController` (no route), only for a recommended venue.
- The staff previews `admin_guides_preview` and `admin_expert_reports_preview` (`/admin/…/{id}/vorschau`) are actions of `GuideController` and `ExpertReportController`, the only `/admin` routes in a public module, because Cms may not use Search. They read with `byId()`, which ignores the publication date and gives a draft today's date, and set no cache: the path gives `no-store` and `noindex`. A change to how `__invoke` builds its template variables applies to `preview` too.
- An author's page, `/ueber-uns` and the author sitemap count guides and Erfahrungsberichte (`AuthorQuery::PUBLISHED_ARTICLES`). An author without a published one has no page (404), so a new author can be saved before the article is out. The author's own website link is followed, on the author page and in the author box; Instagram shows on the author page only.
- The curated list always answers 200; an unpublished venue drops its entry.
- Staff text renders through `staff_markdown` or `content_block()`; style it with the mixin `staff-text.flow`. Without staff text a landing page builds fallbacks from its name.
- A block with several default paragraphs (`HomeTextBlock`, `AboutTextBlock`) keeps them in `DEFAULT_PARAGRAPHS` (`ContentBlockPageDefault`), read by template and editor: add a paragraph there, not in the template. `listing.intro` shows only on the clean page 1.
- Sitemap entries come from `Extension\*SitemapSource`, ordered by `#[AsTaggedItem(priority:)]`.

#### Styles

- `[hidden]` has no global rule: a class that sets `display` needs its own `&[hidden] { display: none; }`. Overlay layout belongs under `:popover-open`, or a closed popover shows.
- Checks on chips and tiles are the CSS mixin `check.mark` (`abstracts/_check.scss`), never an icon per checkbox (HTML budget).
- Keep the overflow and focus rules; they look odd but are tested or measured (#37, #38): `scroll-padding-inline: 50%` and `outline-offset: 0` in the filter bar; the `.filter-bar__item .overlay` reset (else overlays inherit `nowrap`); corners on `.carousel__track`, not `overflow: hidden` on `.card__media` (cuts the focus ring); the two separate `:has(:focus-visible…)` rules in `_filter-more.scss` (`MoreSelectTapCssTest`); the guests scroll padding (`GuestsFocusCssTest`).
- Only the More overlay has a sticky white footer. "Filter löschen" is `--c-accent-strong-hover` in Region and Guests, because `--c-accent-strong` fails 4.5:1 on the circle.
- `.filter-more__tile` is deliberately not the `.tile` component.

#### Tests and budgets

- `overlay.js` + `live-count.js` + `region-filter.js` share 6 KB gzip and are almost full: no guards or features there without removing bytes (`AssetBudgetTest`). `near-me.js` has 4 KB, page JS 15 KB.
- HTML budget is 60 KB gzip per page. Landing pages (250 lean cards) are the tightest, about 3 KB left at #74: measure any addition to `landing/_card`. The size moves with Faker's seed, so one run against a base proves little.
- Query counts are pinned (`MoreFilterTest`, `HomePageTest`, `LandingPageTest`): the listing runs 6 warm, 7 with a place or a region. Refresh `ContentBlocks` before counting, or a cold snapshot adds four.
- `ListingQueryPerformanceTest` holds the heaviest filter under 20 ms at DemoStory ×10; `SEARCH_PERF_REPORT=1` prints timings and sizes.
- `ListingHtmlBudgetTest` pins the checkbox count and renders every tag: update its worst-case venue with a new filter or tag.
