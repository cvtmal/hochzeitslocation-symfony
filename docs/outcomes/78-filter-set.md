# #78 filter-set — outcome (2026-12-13)

## Delivered
The listing's filters are now exactly the "ja" fields of column E «Suchfilter» in the workbook «Ausstattung» that exist in the model (R-16), with column E's labels. Four filters are new: `dining[]` (vegan/halal/kosher), `party=1`, `kids=1` and `menu` (most a venue's cheapest menu may cost per guest). Filters the sheet does not ask for are gone: `infra[] furniture[] tech[] rooms area height`, plus single codes from the remaining groups. An old URL with a removed parameter still answers 200. The parameter is dropped without a chip and is never carried on. `region` and `capacity_min`, which until now filtered without a control, get a chip each. A fixture copy of column E and a test hold the filter list to the sheet. No migration, no index, no JS byte.

## Interfaces
- Routes: none added or changed. `/locations` accepts the new set; `toQuery()` order is `canton, place, radius, guests, region, capacity_min, q, setting, access, kind, style, surroundings, ceremony, amenity, usage, dining, price, curfew, party, kids, menu, page`.
- `Search\ValueObject\FilterSet` (new, constants only): `FIELDS` (column-B field → filter keys `param` or `param=code`), `MISSING`, `NON_FIELD` (`q`, `page`).
- `Search\ReadModel\SearchCriteria`: `PARAMS` gained `dining`; `FILTER_CODES` reduced; `ACCESS` = station; `PRICES` = moderate; `MENU_STEPS` = 80/100/120/150/200; codec accepts `party`, `kids`, `menu` (1–1000).
- `ListingSql`: `PARTY` (`yes` or `limited`, NULL never), `KIDS` (`amenity.kids_room` OR `surroundings.playground`), `SHOWS_PRICES` (`v.package <> 'free'`); rooms/area/height conditions removed. `FilterDataQuery::has()` keys: `place`, `town`, `curfew`, `party`, `kids`, `menu`, `access.station`, `price.moderate`.
- `Search\ReadModel\RegionNameQuery::name(string $slug): ?string` (new, memoized per slug, `ResetInterface`); Twig `region_name(slug)` on `ListingExtension` (fifth constructor argument).
- Templates: `_more_terms.html.twig` takes optional `labels` (code → string) and `title`; `_more_form`, `_more_wedding`, `_more`, `_region`, `_guests` reworked.
- Translations (`search`): added `filter.label.{free_ceremony,open_end,exclusive,external_caterers,moderate,overnight,kids,station,party}`, `filter.more_dining`, `filter.more_menu`, `filter.more_menu_option`, `chip.capacity_min`; removed `filter.more_rooms*`, `more_area*`, `more_height*` (10 keys).
- Tests added: `tests/Unit/Search/FilterSetTest.php`, `tests/Integration/Search/{FilterSetDemoTest,RegionNameQueryTest}.php`, `tests/Application/Search/RemovedFilterParamsTest.php`, fixture `tests/Fixtures/Search/ausstattung-suchfilter.csv`. Reworked: `SearchCriteriaTest`, `ListingQueryTest`, `FilterDataQueryTest`, `ListingQueryPerformanceTest`, `MoreFilterTest`, `WeddingFilterTest`, `ListingControllerTest`, `GuestsFilterTest`, `ListingHtmlBudgetTest`.

## How to use it
- To add a filter for a #79 field: model it, add its keys to `FilterSet::FIELDS` (`src/Search/ValueObject/FilterSet.php`) and remove it from `MISSING`, extend the codec and `ListingSql`. `FilterSetTest` and `FilterSetDemoTest` then require a matching codec parameter and a demo probe that narrows the list.
- Column-E wording for a term code: add `filter.label.<code>` to `translations/search+intl-icu.de.yaml` and pass it in the `labels` map of `_more_terms.html.twig`. The `venues` term label stays on the detail page.
- Showing a region's name anywhere in Search: `region_name(slug)` or `RegionNameQuery::name()` (+1 query per distinct slug and request).

## Decisions
- D-035 (CTO decision) applies to **price and to menu**. The CTO named only the price level. The implementer extended it to `menu` for consistency, because a Gratis venue hides its prices, its menu price included. Both match, and count as filter data, only with `ListingSql::SHOWS_PRICES`. Undo: drop `AND SHOWS_PRICES` from the menu condition and from the `menu` key in `FilterDataQuery`.
- `capacity_min` sits in `FIELDS` on «Gäste Bankett max.» beside `guests`, not in `NON_FIELD` (P1 allowed either). `region` maps to both «Adresse» and «See / Gegend». Undo: move the keys.
- `RegionNameQuery` is in `Search\ReadModel`, not Geo: Search already reads `regions` in `ListingSql`, so a Geo class would add nothing. Undo: move it to Geo (Search may depend on Geo).
- `_more_terms` takes an optional `title` as well as the optional `labels`, so the dining legend reads «Ernährung» while the venues catalogue's «Essen» stays. Amenity codes without a column-E label keep their term label.
- The menu select sits inside the «Feier und Ausstattung» fieldset after the chips, so the section has one legend. One SCSS rule spaces it.
- The region query pin (7 queries) is in `MoreFilterTest::test_a_region_filter_runs_seven_queries`, because only that class resets the content-block pool around each test. The unfiltered page keeps 6.
- `FilterSetDemoTest` derives one probe per `FilterSet::FIELDS` key from DemoStory, each asserting `0 < count < 60`. It also probes `place`, `radius`, `capacity_min` and all three dining codes. Every probe narrows on DemoStory alone, so no `FilterDemoStory` and no `AppStory` line were needed.
- `menu` off the steps (P3): any value from 1 to 1000 filters. The select then shows no option selected.

## Deviations
- `menu` follows D-035 (see Decisions). The plan's `menu` condition was `menu_from_rappen <= N` only.
- `ListingQueryPerformanceTest::matchingHeaviestQuery()` does not set party/kids/menu/dining, because DemoStory need not carry them. The literal heaviest query covers their SQL cost.
- `ListingHtmlBudgetTest` venue 1 is Premium with menu CHF 90, party yes and station 0.5 km, with no room facts. It asserts 48 checkboxes and `count(MENU_STEPS) + 1` options.
- The 390 px check used CDP device emulation in headless Chrome, not the iframe page of Step 7.2.

## Carried forward
- To #79, the MISSING "ja" fields: Freie Trauung draussen (row 26), Hund erlaubt (35), Angebot Nebensaison/Freitag (53, a page, not a list filter).
- Also for #79, fields that are only partly modelled: Kirche vor Ort (27, `chapel` only); Zimmer vor Ort as a number (54, checkbox `overnight` today); Catering as a 4-value select (39, term `external_caterers` today; `venues.own_catering` has no filter); Freie Trauung drinnen/draussen are not split (25).
- Not this cycle: the Nu Html Checker warns about `aria-hidden` next to `hidden` at `templates/search/filter/_region_form.html.twig:69`. The warning is on `main` too.
- Unchanged from before: at 390 px the filter bar scrolls sideways and «Region» is cut off at the edge. `docs/reference/public/More*` still says "Sie"; the build says "du" (R-32).

- Review minors, not scheduled: with JS, the Region and Anzahl-Gäste «Filter löschen» keep `region` / `capacity_min` (JS clears only visible controls; the chip × drops them); `SearchCriteria.php:29` comment still says region/capacity_min have no chip; `/guenstig` lists only paid moderate venues under D-035 (1 of 60 on the demo data, below `landing.min_venues`, so noindex and out of the sitemap); a stored landing page whose criteria use a removed code now lists every venue (check `landing_pages.criteria` on prod).

## Verification
- `make cs-fix` 0, `make lint` 0.
- `make test` exit 0 — PHPUnit OK (7231 tests, 77266 assertions), Vitest 490 passed (35 files)

- `make perf-check` 0 (24 tests). `ListingHtmlBudgetTest` gzip, three runs: 52,074 / 51,746 / 52,109 B. The worst, 52,109 B, is below the earlier 52,883 B and within the 60 KB budget. `git diff main --stat -- assets/js` is empty.
- Lighthouse (mobile, dev stack, after `make seed`): `/locations` 100/100/100/69 (LCP 1.5 s, CLS 0, TBT 60 ms); `/locations?region=zuerich&capacity_min=80` 100/100/100/66 (LCP 1.4 s, CLS 0, TBT 0 ms). SEO fails only `is-crawlable`, because the dev stack sends `X-Robots-Tag: noindex`.
- `make validate-html` on both URLs: 0 errors, 1 warning (the `_region_form` warning above, which predates this cycle).
- Browser (headless Chrome, 1440 and 390 px): the More overlay matches the reference with fewer sections, and the chips («Zürich ×», «ab 80 Gästen ×») show at both widths. Each × drops the right parameter. Without JS the Region and Anzahl-Gäste resets drop `region` / `capacity_min` too; with JS they do not (review F-m1). Screenshots are in `.rpi-tracking/tmp/ui/`.
- Keyboard walk (75 Tab presses): the order follows the visual order and focus stays in the open overlay. Escape closes it. Every control has a label.
- Pending for a human: a real phone (touch, the iOS Safari select picker for «Menü ab pro Gast»), a VoiceOver pass, and the prod-mode Lighthouse SEO figure (`make perf-lighthouse`).
