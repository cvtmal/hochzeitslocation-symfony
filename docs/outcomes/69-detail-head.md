# #69 detail-head — outcome (2026-12-13)

## Delivered
The venue page head of R-29. The title is "<Name> – Hochzeitslocation in <Ort> (<Kanton>)". When that is too long, it drops the canton, then the place, then falls back to the bare name, cut at a word. A visible breadcrumb sits above the H1: Startseite → primary region (→ Hochzeitslocations without one) → venue. It has the same items as the `BreadcrumbList`. The page has an FAQ of the 8 «FAQ» "Location-Profil" questions, built from data fields and showing only answered ones. The same Q&A appears on the page, in the Markdown twin and as `FAQPage` JSON-LD. The venue read model reads the regions (the first public reader of `venue_regions`). The CMS regions card no longer refuses unticking a stated, unlocked primary (D6, proven red first). Demo venue `festsaal-sonnenberg` (#61) answers all 8 questions.

## Interfaces
- `Seo\VenueMeta::patterns()`: chains of `seo` keys `venue.title_town_canton`, `title_town`, `title_canton`, `title_generic`, `title_name`; `title_town_long` deleted. `canton_label` = "LU" or, for LI, "Liechtenstein".
- `Seo\TitleChain::fit(..., ?string $lastResort)`: last-resort key, default `title.last_resort` ('{name} | {site}', the old text). Only VenueMeta passes `venue.title_name`.
- Twig `venue_breadcrumb(VenueDetail): list<array{name, url?}>` (absolute URLs; region via route `listing_landing` + `slug`) in `Seo\Twig\SeoExtension`; key `seo` `breadcrumb.home`.
- Twig `faq_jsonld(list<array{question, answer}>): string` ('' when empty) + `Seo\FaqPageJsonLd::build(array): array`.
- Twig `venue_faq(VenueDetail): list<array{question, answer}>` in `Venues\Twig\VenueFaqExtension` (plain text, order Q1–Q8). Keys `venues` `detail.faq.*` (questions with `{name}`, answer sentences, `sentence: '{text}.'`).
- `Venues\ReadModel\DetailRegion` (slug, name); `VenueDetail::$primaryRegion` (?DetailRegion), `::$regionNames` (list<string>, primary first, then by name): one `jsonb_agg` sub-select in `VenueDetailQuery::detail()`, no extra query. `VenueDetail::hasFaq()` deleted.
- Templates: `venues/detail/_head` (breadcrumb in `div.venue-head__breadcrumb`, first child), `_faq` (`.venue-faq__item` rows + `.venue-faq__daylight`), `show` (`breadcrumb`, `faq` set once), `seo/venue.md.twig`.
- `Cms\Form\VenueRegionsData::from()`: primary and primaryLocked are loaded only when locked.

## How to use it
- #66: keep one `faq_jsonld` (same name and item shape). Landing answers are Markdown and need plain text before `faq_jsonld`. Merge the two definitions when the second cycle lands.
- #71 (package visibility): gate `{% if faq %}` in `templates/venues/detail/show.html.twig` and the twin with `Package::showsFaq()`.
- #70/#77: a new FAQ field adds one answer method in `src/Venues/Twig/VenueFaqExtension.php` plus its keys.

## Decisions
- Daylight (CTO change to P5): it stays on the page and in the twin as the last FAQ row (`.venue-faq__daylight`), outside `venue_faq()` and `FAQPage`. Undo: drop the row in `_faq`.
- `TitleChain` gets a `$lastResort` argument, so home and landing titles keep '{name} | {site}' (LandingTitleTest). Every venue chain ends with `venue.title_name` as a normal pattern, so a name of up to 60 characters stands whole.
- Q2 shows when any of its sentences has data; "Region"/"Regionen" by ICU plural; Q1 says "Bis {max} Gäste." when min ≥ max.
- `trans()` calls use literal keys and the literal domain 'venues', because the translation-key scan reads helper methods and constant domains as `messages` keys.
- The demo venue also sets daylight = true, to show the daylight row.

## Deviations
- The P3 SCSS rule went into `assets/styles/venues/detail/_head.scss` (where every `.venue-head*` rule lives), not `_layout.scss`.
- `VenueRegionsCardTest::test_the_card_lists_the_regions_with_their_source` now asserts that no option is selected; the empty "Automatisch (Vorschlag)" option has no `selected` attribute.
- `module-geo.md`: one stale line ("no public page shows a region") corrected.

## Carried forward
- The region link is `/hochzeitslocations/<slug>` until #66 lands, then `/<slug>` by route. The second lander checks it opens.
- The `place.canton` caller list (module-seo #46) and `CantonWordingTest`'s call-site docblock do not name `VenueFaqExtension` yet — not scheduled.
- Q8 shows the parking text exactly as entered ("Ja. 40 Parkplätze vor dem Haus", no full stop) — not scheduled.
- The station distance reads "1.2 km" (the existing `detail.location.station` format) — not scheduled.
- Review (minor): the regions card loads an unlocked primary as the placeholder, so locking the current proposal needs picking it in the select first — not scheduled.
- Review: the purge after a hand-run `recompute-regions` (research D8) belongs to #66's purge work.

## Verification
- `make cs-fix` 0 files; `make lint` exit 0; `make test` exit 0 (PHPUnit OK, 6261 tests; Vitest 35 files); `make perf-check` exit 0.
- `make validate-html URL=/location/festsaal-sonnenberg`: no errors. `make lighthouse`: performance 96, accessibility 100, best practices 100, SEO 69. The SEO score is the dev-wide `X-Robots-Tag: noindex` (home and listing send it too); the next step is to re-check on the perf stack.
- Headless Chrome with a DevTools viewport at 390 and 1440 on :8002: `festsaal-sonnenberg` shows the breadcrumb left-aligned before the H1, Startseite → Luzern → name, 8 FAQ rows + daylight, the FAQ in the 3-column grid at 1440, and no horizontal overflow. `alpstube-seeblick` (no region) goes → Hochzeitslocations. Breadcrumb links are Tab stops right before the H1.
- Not checked: the browser extension was not connected, and the pages refuse framing, so the iframe phone page could not be used. A focus ring under real keyboard focus is pending a human.
