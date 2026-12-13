# #85 geo-auto — outcome (2026-12-13)

## Delivered
Saving an address on /admin or /konto now asks swisstopo's SearchServer for the coordinates (street, typed ZIP, town); a miss falls back to the town centre with the existing hint, and a moved pin always wins. Both editors show a library-free swisstopo pin map (`pin-map` island) that writes lat/lng; managers get lat/lng as hidden fields and no canton (it follows the town). A new `transport_points` table (1,714 BAV train stops, 450 ASTRA motorway exits, 3 airports) is filled by a console import from a committed CSV, and the nearest station, motorway exit and airport (straight-line km, 0.1) are computed on every pin move and by a console run in `bin/deploy`. A pair typed by hand is flagged manual, marked «von Hand» and survives later saves; emptying it returns to «automatisch». `amenity.public_transport` is gone («ÖV-Anbindung» is the station distance, filter `access=station`); `FormAreas::PENDING` is empty; the Impressum credits the data sources.

## Interfaces
- Routes: no new route. Class-level `_csp` default `pinmap` (`ContentSecurityPolicy::PIN_MAP`, tile host `PIN_MAP_TILE_HOST` = `https://wmts.geo.admin.ch`) on every route of `Cms\Controller\VenueEditController` (`admin_locations_edit`, `admin_locations_*`) and `Portal\Controller\LocationEditController` (`portal_location`, `portal_location_*`). Policy = site policy + tile host in `img-src`, nonce kept (`SecurityHeadersListener::policy(bool $pinMap)`).
- Console: `app:geo:import-transport-points [file=data/geo/transport_points.csv] [--dry-run]` (one counts line per kind; exit 1 on an unreadable file or a wrong header); `app:venues:compute-distances [--dry-run]` (one result line: venues, changed, unchanged, without coordinates, pair set by hand).
- Geo: `TransportKind` (`station|motorway_exit|airport`, `radiusKm()` 150/150/400); `ImportTransportPoints` + handler (DBAL upsert per kind, deletes refs missing from the file, a kind absent or all-invalid is left alone) → `ImportTransportPointsResult`/`TransportPointCounts`; `ReadModel\TransportPointLocator::hasKind()`, `::nearest(kind, lat, lng): ?TransportPointMatch`; `SwisstopoGeocoder::locate(street, zip, townName): ?GeocodedPoint` (scoped client `swisstopo.client`, timeout 3); mapping-only entity `Geo\Entity\TransportPoint`; `InvalidTransportPointsFile`.
- Venues: `VenueDistances::recompute(Venue, bool $dryRun = false): bool` (never flushes); `RecomputeVenueDistances` + handler (batches of 100, one listings purge when something changed) → `RecomputeDistancesResult`; `Venue::changeDistanceFlags()`, `isDistance{Station,Highway,Airport}Manual()`; `RelocateVenueHandler` geocodes, sets flags, recomputes.
- Schema: `Version20261213213514` (`transport_points`: kind/ref/name/lat/lng, `uk_transport_points_kind_ref`, `chk_transport_points_kind`, lat 45.0–48.5 / lng 5.0–11.0, GiST `idx_transport_points_earth`); `Version20261213215533` (`venues.distance_{station,highway,airport}_manual` BOOL default false; deletes the `amenity.public_transport` term and its ticks, `down()` restores the term only).
- Data: `data/geo/transport_points.csv` (`kind,ref,name,lat,lng`), `data/geo/transport/SOURCE.md` (URLs, licences, filters, counts, SHA-256, rebuild), `data/geo/transport/scripts/{stations,exits,airports,build}.py` (stdlib). `bin/build-release` and `release-check.sh` require the CSV.
- Forms: `VenueAddressType` option `staff` (default true); `staff: false` → no `canton`, `HiddenType` lat/lng, town `NotBlank` (`cms.venue.town.required`); `buildView()` sets `staff`, `coordinates_from_town`, `distance_manual`; `finishView()` sets `pin`. `Portal\Form\LocationForms` passes `staff: false`. `VenueAddressData::LAT_MIN/LAT_MAX/LNG_MIN/LNG_MAX`, `DECIMAL` public.
- Island: `{{ admin_island('pin-map', form.vars.pin|merge({labels})) }}` in `_card_address.html.twig`; props `latInputId`, `lngInputId`, `lat`, `lng`, `fromTown`, `labels{map,pin,zoomIn,zoomOut,attribution}`. Files `admin-ui/src/islands/PinMapIsland.vue`, `admin-ui/src/lib/webMercator.js`, `assets/styles/cms/_pin-map.scss`.
- Translations: cms `address.hint.town_centre` (reworded), `address.pin.{map,pin,zoom_in,zoom_out,attribution}`, `address.distances_reset`, `address.distance_source.{auto,manual}`; validators `cms.venue.town.required`; shared `legal.imprint.data_sources`; venues label of `public_transport` removed.
- Deploy: `bin/deploy` runs import-towns → `app:geo:import-transport-points` → `app:venues:compute-distances` → recompute-regions; `tests/Deploy/run.sh` covers both and their failure messages. Runbook `docs/operations.md` § Geo automation (#85).
- Demo: `src/Story/TransportPointsStory.php`, loaded last in `AppStory`.

## How to use it
- #86 (manager form layout): keep the address card built by `VenueAddressType` with `staff: false` (`src/Portal/Form/LocationForms.php`); the pin map needs the lat/lng inputs in the DOM before it mounts, and any new route that renders `_card_address` needs the `pinmap` CSP default.
- Any code that changes a venue's coordinates calls `Venues\VenueDistances::recompute()` (`src/Venues/VenueDistances.php`); it respects the manual flags and an empty kind.
- Tests that need points use the trait `tests/Integration/Venues/UsesTransportPoints.php`; swisstopo answers come from `tests/Support/Http/SwisstopoSearchResponses::answer()` (reset it in setUp/tearDown; unregistered text = miss).

## Decisions
- P-1 `fuzzy`, no result, outside the Swiss box, non-200, timeout → miss (null); the save never fails on the geocoder (D-R1). Undo: none needed.
- P-2 Miss → town centre with the existing hint, no new message channel. Undo: a flash in `VenueCardSaver`.
- P-3 `amenity.public_transport` removed; «ÖV-Anbindung» = `access=station`; stations are rail stops only (D-R6). Undo: migration `down()` + mapper line.
- P-4 A kind with no rows leaves the pair alone; nothing within the radius → null pair.
- P-5 Manual flag from `changedFields`; both fields empty → automatic again (D-R8). No new `RelocateVenue` field.
- P-6 Recompute only when lat/lng changed or a pair was emptied; never a manual pair.
- P-7 Writer `VenueDistances` beside `VenueRegionSet`. P-8 Demo points through a story, Makefile untouched.
- P-9 Exit `ref` = ASTRA label, `name` without the number; station `ref` = BAV number; airports LSZH, LSGG, LFSB with fixed names (D-R5).
- P-10 Station filter as planned; 1,714 rows (three end dates lie in 2027/2029, `stations.py --as-of`).
- P-11 Attribution: Impressum line + «© swisstopo» in the map; ASTRA credited though its licence is unclassified (D-R11).
- P-12 CSP through a `_csp` route default (see Deviations for the route set). P-13 no «Luftlinie» wording (Carried forward).
- Implement calls: mapping-only `TransportPoint` entity (`SchemaInSyncTest`), reads/writes stay DBAL; `nearest()` also filters `earth_distance <= radius`; geocoder gets the typed ZIP, not `town->zip` («8005 Zürich»); no `when@test` client, static test double instead; `docs/content-format.{md,schema.json}` lose `public_transport`; D-R10 no bulk geocoding, D-R12 site User-Agent.

## Deviations
- CSP `pinmap` is on every route of both editor controllers (31 route names in source; the phase log counts 32 from `debug:router`), not the planned four: every card POST's 422/409 re-renders the address card. Test `test_only_the_near_me_route_opts_into_another_policy` renamed `…_and_the_venue_editors_opt_into_another_policy`.
- The mount uses `admin_island()` (project convention; throws while the Vite manifest lacks the island, so `make admin-build` must run).
- Flags for the template come from `VenueAddressType::buildView()`, not `VenueAddressData::from()`: public data-class properties would enter the `ChangedFields` diff.
- The town-centre hint covers both causes (geocoder miss and the button), since one flag drives it.
- Sass partial in `assets/styles/cms/_pin-map.scss` beside the other CMS island partials, not `assets/styles/admin/`.
- Manager tests in a new `tests/Application/Portal/LocationAddressCardTest.php`, not in `LocationCardsTest`.
- Manual flags cannot be set before the first computation (migration and compute run in one deploy), so the runbook prints a saved `UPDATE … _manual = TRUE` file before the deploy and replays it after.
- `report-place-gaps` does not list town-centre venues (plan's Out of Scope was wrong); the runbook gives a read-only SQL list.
- Impressum line sits in a `div.legal__section`, not a `section` (no heading-less section for the validator).

## Carried forward
- P-13 «Luftlinie» note on the detail page: `templates/venues/detail/*` is the owner's/#61 area → CTO.
- The content import writes a folder's distances as non-manual; the next `compute-distances` replaces them (import is not #85's hotspot) → CTO, with the import's next cycle.
- Airports limited to the three national ones (D-R5) → owner, if regional airports matter.
- Straight-line km may widen «ÖV-Anbindung» (`access=station`, ≤ 1 km) → owner/CTO.
- Owner: run the runbook's read-only counts and the Neon branch before deploying; every typed distance is overwritten unless replayed as manual.
- Keyboard users cannot place a first pin when a venue has no coordinates (only move one) → not scheduled.
- No wheel or double-click zoom in the pin map (+/− only) → not scheduled.
- Demo venue 61 sits on the Kriens town centre, so its station is Luzern Allmend/Messe 1.6 km → not scheduled.
- Pressing on the pin itself and dragging shows no live pin movement; the pin jumps to the release point (`PinMapIsland.vue` `onPointerDown`/`onClick`). Minor, not scheduled (#86 may pick it up with the manager form).
- Review minors, not scheduled: the changes log summary was never finished (Phases 4–7 live in the subagent files); `RelocateVenueHandler::asksGeocoder()` checks a `zip` changed field that never occurs (the ZIP is part of `town`); three test files still name `public_transport` (step 2.6's grep); a manager's «coordinates required» message names Breite/Länge, which a manager cannot see (it bubbles to the card's top and offers «Ortsmitte übernehmen»); no back-off/stop on a swisstopo 403 and no log of geocoder failures; managers see no canton rather than a read-only one; the Impressum credits have no dataset links.

## Verification
- Gates at 8597137 (c85-impl-2): `make cs-fix` (0 files), `make lint` exit 0, full `make test` green (PHPUnit OK 7953 tests / 102542 assertions; Vitest 38 files / 510 tests), `make perf-check` exit 0, `make deploy-test` exit 0, ShellCheck `--shell=sh -x` and `dash -n` on the ops-lint list clean. A first `make test` was killed (137) when the php container restarted during the UI run; the rerun alone was green.
- UI (headless Chromium via puppeteer-core, staff and manager, 390 and 1440 px, after `make db-fresh && make seed` and a hand-made `portal_venue_access` row for venue 61): tiles load under the `pinmap` CSP with no violation; zoom, map drag (pans), click (places pin, fills lat/lng), Tab to the pin and arrow/Shift+arrow, save → distances "automatisch"; staff "Städtle 1, 9490 Vaduz" via real swisstopo → pin 47.141186/9.521305, canton Liechtenstein; manager station correction "von Hand" kept after a street change (Done-when 3). `make validate-html` 0 errors on `/admin/locations/61` and `/konto/locations/61`; Lighthouse perf/a11y/bp/seo admin 99/100/100/58, portal 100/100/100/58 (SEO 58 = noindex, as on other back-office pages). Notes: `.rpi-tracking/changes/2026-12-13/subagent-ui-checks.md`.
- Pending human: real touch input and a real phone; screen-reader announcements.
- Phase 1 (48935fd): migrate up/prev/up, `doctrine:schema:validate`, `make lint`, `make test-short` (7907), `make deploy-test` (263 ok), shellcheck + `dash -n`; CSV 1,714/450/3, unique (kind, ref).
- Phase 2 (314dc50): full `make test` green (PHPUnit 7923, Vitest 36 files), `make deploy-test` (266 ok); seed: venue 61 → station 1.6 km Luzern Allmend/Messe, exit 1.2 km Luzern-Kriens, airport 51.5 km Flughafen Zürich; 60/64 seeded venues with three pairs.
- Phase 3 (131cbac): full `make test` green (PHPUnit 7939 / 103430 assertions, Vitest 36 files); no request to swisstopo or any external host from tests.
- Phase 4 + island (8c13575): `make lint` pass, `make test-short` (7948); `make admin-test` 510 passed, `make admin-lint` clean, `PinMapIsland` chunk 5.19 kB (2.41 kB gzip).
- Phase 5.3 + 6.1 (8597137): `make lint` exit 0, `make test-short` (7953 tests, 102545 assertions).
- Runbook SQL (steps 1, 2, 4) not run against any database.
