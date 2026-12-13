# #72 home-search — outcome (2026-12-13)

## Delivered
The home page search is now "Wo?" + Location-Art (the ten R-28 kinds) + Anzahl Gäste (the four bands), Mentor T-19 / R-28. "Wo?" is a combobox over one new JSON endpoint that suggests regions, sub-areas and lakes first, then towns and postcodes, typo- and umlaut-tolerant like the place search. The form is a plain GET to one server-side resolver that redirects: a region to its landing page, region + Hochzeitssaal to the combination page where one exists, region + other filters to `/locations?region=`, a town or postcode to `/locations` around it (default radius), free text to `/locations?q=`. Without JS "Wo?" is a plain text field and the resolver takes its first match. The canton select and its query left the home page.

## Interfaces
- `GET /_search/wo?q=` — `_search_where`, `Search\Controller\WhereSuggestionsController`. JSON `{"suggestions":[{type, label, hint, value}]}`; `type` hub/area/lake/town; `value` `region:<slug>` or `town:<uuid>`; regions (≤ 4) before towns, 8 in all. Public cache like `_search_places`, `X-Robots-Tag: noindex`.
- `GET /_search/suche` — `home_search`, `Search\Controller\HomeSearchController`. Reads `ort`, `wo`, `kind`, `guests`; 302 to the target; same cache headers, noindex.
- `Search\ReadModel\WhereSuggestionQuery`: `suggest(string $q): list<WhereSuggestion>`, `first(string $q): ?WhereSuggestion`, `byValue(string $value): ?WhereSuggestion`; constants `LIMIT` 8, `REGIONS` 4, `MAX_INPUT` 100. View `WhereSuggestion` (`isRegion()`, `pageSlug`, `regionSlug`, `townId`, `label`, `hint`, `value`).
- `Search\HomeSearchTarget::for(?WhereSuggestion, string $text, ?VenueKind, ?GuestBand, bool $hallCombo): array{route, parameters, slug}` — the six target rules, pure.
- `HomeController::SEARCH_KINDS` (ten `VenueKind`s), template arg `search_kinds`. `FilterDataQuery::cantonsWithVenues()` removed.
- Form fields `wo`, `ort` (hidden), `kind` (single value), `guests`; listbox `ul#home-where-list.home-search__options`.
- `assets/js/home-search.js` (1,656 B gzip), loaded only by `search/home.html.twig`'s `scripts` block.
- Translations (`search`): `home.search.where`, `home.search.where_placeholder`, `home.search.hint.{region,lake,town}`; `home.search.canton*` removed.
- No table, column, migration, env variable or config change.

## How to use it
- A new target rule goes into `src/Search/HomeSearchTarget.php` (and `HomeSearchTargetTest`), never into JS or Twig.
- A new kind of "Wo?" suggestion goes into `src/Search/ReadModel/WhereSuggestionQuery.php` + `WhereSuggestion` factories; the script renders any `label`/`hint`/`value`.
- #78 adds the region chip and heading on `/locations?region=` — the resolver already sends that parameter.

## Decisions
- D1 One resolver route instead of JS URL logic; works without JS. Undo: point the form at `listing`.
- D2 Region + kind/guests → `/locations?region=` (no filtered landing pages, E6). Undo: Alternative A later.
- D3 Regions first (max 4; prefix → word prefix → trigram; hub before area), then towns, 8 in all; cantons are not suggested (S20).
- D4 The kind select uses the existing `term.kind.*` labels and sends one `kind`; the resolver writes `kind[]`.
- D5 Both routes cached like `/_search/places` (public, noindex), unlocalized under `/_search/`.
- D6 Home tiles and hub chips unchanged.
- P1 Town label `"<zip> <name>"`, hint "Ort"; regions hint "Region" or "See".
- P2 `ort` is re-checked by `byValue()`; a stale or tampered value falls back to `wo`.
- P3 The combo rule only for kind `hall`, no guests, page `<slug>/hochzeitssaal` present (only `zuerich/hochzeitssaal` is seeded).
- P4 Target rules are a pure static method, unit-tested without a database.
- Script: Enter on an open list with an active row takes the row and does not submit; the next Enter submits. Esc closes only.

## Deviations
- `FilterDataQuery::cantonsWithVenues()` and `HomeController`'s translator argument deleted (no caller left).
- `HomeHtmlBudgetTest` counts `#home-type` options (11) instead of `#home-canton`; both routes added to `PublicPagesStartNoSessionTest::INTERNAL_ROUTES`.
- `home_search` is a 302 row in `PublicCacheHeadersTest`/`SecurityHeadersTest` (html=true in the latter).
- The trigram test spells "Vierwaldstätersee" (word similarity 0.857).

## Carried forward
- Region chip and heading on `/locations?region=` — #78 (hotspot `SearchCriteria`).
- Kind landing pages for kinds that have none (`hotel`, `garden_pavilion`, `mountain_lodge`, …) — product question.
- Without JS a hand-typed "6010 Kriens" is resolved by `first()`, which may pick another town of the same postcode (e.g. Pilatus Kulm shares 6010; the order follows `PlaceLookup`) — minor, not scheduled.
- `Kategorien_hochzeitslocation.xlsx` (Q-1) is still missing; the lakes and areas are the seeded regions.

## Verification
- Gates on a4b0dc5 + docs: `make cs-fix` (no change), `make lint` green, `make test` green (PHPUnit 6747 tests, Vitest 485 incl. 13 in `home-search.test.js`), `make perf-check` OK (24); `make admin-lint` clean.
- Script size: `home-search.js` 1,656 B gzip -9; home page JS stays inside the 15 KB budget (perf-check).
- Headless Chrome (CDP) on the lane, 390 and 1440 px: "Vierwald" → Vierwaldstättersee (See) first → `/vierwaldstaettersee`; "6010" → 6010 Kriens → `/locations?place=<Kriens>`; Zürich (Region) + Hochzeitssaal → `/zuerich/hochzeitssaal`; Esc closes; no match keeps the list hidden. JS off: `Vierwald` → `/vierwaldstaettersee`, `6010` → list around Kriens, free text → `/locations?q=`. Keyboard-only: Tab order Wo? → Art → Gäste → Suche, arrows/Enter/Esc work.
- 390 px matches `docs/reference/public/Home-390.png` ("Wo?" in place of "Kanton", height 6,599 vs 6,583 px, no overflow); 1440 px: Wo? full width, Art + Gäste side by side, no overflow.
- `make lighthouse URL=/`: 100/100/100, SEO 69 because the dev stack sends `X-Robots-Tag: noindex` on every route (`/locations`, `/health` too); prod-mode SEO not re-measured. `make validate-html URL=/`: no errors.
- Pending for a human: a real phone (touch on the list, on-screen keyboard over the list).
