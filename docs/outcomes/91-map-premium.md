# #91 map-premium — outcome (2026-12-31)

## Delivered

`/in-meiner-naehe?package=premium` shows only the Premium venues, as pins on the map and in the list (R-56). Two links on the page, «Nur Premium» and «Alle Locations», change the view without JS and keep the place or the position; the current one is marked. A place search and the location button keep the view too. The home page links to it once, in the head of «Locations im Spotlight», and still loads nothing from Google Maps. Without the parameter, or with any other value, the page shows every venue, as before.

## Interfaces

- Route `nearby` (`/in-meiner-naehe`): new query parameter `package`; only the exact value `premium` has an effect. Any `package` parameter gives `noindex, follow` and the bare canonical, like `lat`, `lng` and `ort`. Cache header unchanged (`PublicCache::page()`).
- `App\Search\ReadModel\NearbyVenuesQuery::within(NearbyPoint $point, string $locale, bool $premiumOnly = false)` and `all(string $locale, bool $premiumOnly = false)`: the filter stands in the SQL, before the cap of 100 or 1500.
- `search/nearby.html.twig`: new variables `premium` (bool) and `location` (the query part both links keep). `search/_nearby_map.html.twig`: new variable `premium`.
- Translations, domain `search`: new `nearby.switch.{label,premium,all}` and `home.spotlight.map_link`. `nearby.results.heading_place`, `nearby.results.heading_position`, `nearby.map.label_all`, `nearby.map.label_near` and `nearby.empty.title` take a new argument `package` (`premium` or `all`).
- No table, migration, command, setting, CSS or JS changed.

## How to use it

- Link to the view: `path('nearby', {package: 'premium'})`, with `ort` or `lat` and `lng` before it for a place.
- A new sentence with a venue count on this page passes `package: premium ? 'premium' : 'all'`, as the headings in `templates/search/nearby.html.twig` do.
- The issue comment for GH #24 (point 4) is `docs/outcomes/comments/91-gh-24.md`.

## Decisions

- The bare page opens with all venues; Premium is a view of its own (scope Q-7). Undo: change the default in `NearbyController`.
- The home link stands in the Spotlight head, in the markup of the «Hochzeitstipps» head, so it needs no CSS. Undo: put the bare `<h2>` back in `templates/search/home.html.twig`.
- The Premium view says «Premium-Location(s)» in its headings, map label and empty state, because «Keine Location im Umkreis» would be false there.
- The empty state's button still leads to the listing with every package at 50 km: the listing has no package filter.
- The hidden `package` input stands last in both forms, so a search and the switch give the same address and share one cache entry.

## Deviations

None from the plan or the settled decisions.

## Carried forward

- Opened from the home page, the Premium view shows pins and no list until a place is given, as the page has always done. No cycle needs to pick this up.

## Verification

- `make cs-fix`, `make lint`, `make test`, `make perf-check`: all pass (8,401 PHPUnit tests, Vitest, 27 budget tests). The first `make lint` found one PHPStan type error in the new query test; it was fixed after `make test` had started, then `make lint` and that test file (8 tests) ran green again.
- Review, after the sync with `main` (#89): `make lint`, `make test` (8,447 PHPUnit tests, Vitest), `make perf-check` and `make validate-html` ran again and pass; the page, width and keyboard checks were repeated, Lighthouse was not. No findings.
- Demo data on port 8003: `?ort=8001` lists 12 venues, with `package=premium` 3. With a dummy Maps key (curl only, nothing sent to Google) the page carries 60 venues as pins, in the Premium view 10.
- Headless Chrome at 390 and 1440 px, `/in-meiner-naehe` (bare, Premium, Premium around 8001) and `/`: no sideways scroll, the switch in one row, the Spotlight head wraps on the phone.
- Keyboard: Tab reaches both links and the home link with a visible ring, Enter changes the view; a place search and the location button keep `package=premium`.
- Lighthouse (dev), performance / accessibility / best practices: Premium view 99/100/100, bare page 99/100/100, `/` 99/100/100. The first run of the Premium view gave performance 89, with a server response of 920 ms; the repeat gave 99. SEO is 69 in dev because every page there is `noindex`.
- `make validate-html` on both pages: no errors.
- Pending human verification: the real Google map with fewer pins after «Nur Premium», on the site with the Maps key after the next deploy.
