# #73 map-pins — outcome (2026-12-13)

## Delivered

The near-me map (`/in-meiner-naehe`) now draws one pin style per package (G7 default): Gratis grey (`--c-ink-muted`), Standard as before (`--c-accent-strong`), Premium in the brand pink (`--c-accent`) at 1.25× and on top (`zIndex` 3 > 2 > 1). Pins group by place **and** package, so a Premium and a Standard venue at one place are two pins, the Premium one above. Each popup entry is one link to the venue holding the cover photo (smallest variant, 360 px, WebP when stored, else JPEG), the name and "Ort · N km". The pin JSON carries the package and the photo URL, and a photo only when the package shows photos (`Package::photoLimit()`, S19). No schema, route, token or translation change.

## Interfaces

- `App\Search\ReadModel\NearbyVenue`: new `Package $package`, `?Picture $photo` (null: no gallery photo, not processed, or the package shows none).
- `App\Search\ReadModel\NearbyVenuesQuery::within()` / `all()`: still one SQL statement each; cover joined through the private lateral `COVER` (lowest `position`, `room_id IS NULL`).
- `App\Search\NearbyPins::json()`: shape `[{a,o,t,v:[{n,u,p,k?,f?}]}]`; `t` = `free|standard|premium`, always present; `f` only with a photo.
- `assets/js/near-me.js`: `styles` map per `t` (unknown/missing → standard); popup `ul.nearby-map__info > li > a.nearby-map__venue > img? + span.nearby-map__name + span.nearby-map__facts?`.
- `assets/styles/search/_nearby.scss`: `.nearby-map__venue`, `__name`, `__facts`, 3:2 photo box.

## How to use it

- Another map that shows venue pins reuses `NearbyPins::json()` and the `list()`/`styles` code of `assets/js/near-me.js`; the JSON shape is in the class docblock.
- A new package value needs one line in the JS `styles` map; until then it draws as Standard.
- Module notes: `.claude/rules/module-search.md`, "Built in #73".

## Decisions

- D1 Gratis = `--c-ink-muted` (no new token). D2 Premium = `--c-accent`, scale 1.25, Standard unchanged. Undo: one line each in `near-me.js`.
- D3 group by point and package (`NearbyPins` key). D4 photo = smallest width, WebP else JPEG, `alt=""` (the name follows in the same link), no placeholder when absent.
- D5 "Premium over Standard at one place" is proven by `NearbyPinsTest` (one point, two packages → two pins) and Vitest (`zIndex` 3/2/1); no demo venue moved (`DemoStory` is #70's hotspot).
- D6 list order stays by distance. P1 `Picture` in the read model, URL built in `NearbyPins`. P3 verified: `AdvancedMarkerElementOptions.zIndex` and `PinElementOptions.scale` exist in Google's reference (only `glyph` is deprecated, unused), no fallback.
- P6 no cache change: a package or photo change already dispatches `PurgeVenueCache`, which clears the whole store.
- Cover lateral kept once as `private const COVER`, shared by `within()` and `all()`.

## Deviations

- `img` `loading` and `decoding` are set with `setAttribute`, not as properties (plan P5): jsdom does not reflect `HTMLImageElement.loading`, so the property could not be tested. Constant values; `src` and `href` stay properties.

## Carried forward

- Map check with a real key (three pin kinds, Premium on top at zoom 7, photo loads, link opens, keyboard Tab → Enter → link): pending human, the lane has no `GOOGLE_MAPS_JS_KEY` (owner, on production or a keyed dev).
- Pin contrast against Google's map tiles is not a tested rule; Standard (#d1007a) and Premium (#ff0096) pinks are close, set apart by size and stacking (owner's eye on the keyed map decides; a new colour would be a later cycle).
- `photo` is null in practice only for a venue without a processed gallery photo (every package shows ≥ 1).

## Verification

- `make cs-fix` (no change), `make lint` exit 0, `make test` exit 0: PHPUnit OK (6,856 tests, 72,108 assertions), Vitest 35 files / 490 tests; `make perf-check` OK (24 tests, 621 assertions).
- Budgets: `NearbyHtmlBudgetTest` case B (400 venues with photo URLs) 24,181 B gzip of 61,440; case A 31,468 B; `near-me.js` 2,701 B gzip of 4,096.
- `make lighthouse URL=/in-meiner-naehe`: Performance 96, Accessibility 100, Best Practices 100, SEO 69 (dev `noindex`). `make validate-html URL=/in-meiner-naehe`: no errors.
- Pages: `/in-meiner-naehe` and `?ort=8712` after `make db-fresh && make seed`, headless Chrome at 1440 px (screenshot `.rpi-tracking/impl/ui/nearby-1440.png`) and 390 px. Headless Chrome lays the page out wider than 390 px and the site refuses framing, so the exact-390 view was not seen; Lighthouse's mobile run covers the narrow layout. The page outside the map is unchanged by this cycle.
- **Pending human:** the lane has no `GOOGLE_MAPS_JS_KEY`, so no map renders. On a keyed environment: three pin kinds on `/in-meiner-naehe` (zoom 7); Premium larger and on top where pins overlap; a Premium popup shows photo, name, town and the link opens the venue; Tab to a marker, Enter opens the popup, Tab reaches the link; Standard vs Premium pinks read as different. The JS for all of this is covered by Vitest (`near-me map pins and popup (#73)`).
