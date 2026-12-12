# #64 url-move — outcome (2026-12-12)

## Delivered

The venue pages and the near-me page moved to shorter paths: `/location/{slug}` (page, `.md`, `/telefon`, `/anfrage`) and `/in-meiner-naehe`. Route names, requirements, methods and templates are unchanged, so every generated link, the sitemap, JSON-LD, canonical links, `llms.txt` and mails follow by themselves. The old paths answer one permanent redirect from three small legacy controllers, slug history included. A unit test refuses an old path literal anywhere outside those controllers. R-22 (no `www`, no `http`) is proven by new `.htaccess` cases, a canonical-host test and a check on the production env template. Covers T-10 partly, T-12 partly, T-13. No migration, no schema change, no new package.

## Interfaces

- Routes (names unchanged): `venue_show` `/location/{slug}`, `venue_markdown` `/location/{slug}.md`, `venue_phone` `/location/{slug}/telefon`, `inquiry_submit` POST `/location/{slug}/anfrage`, `nearby` `/in-meiner-naehe`.
- Legacy routes: `legacy_venue_show`, `legacy_venue_markdown`, `legacy_venue_phone` (`src/Venues/Controller/LegacyVenuePathController.php`), `legacy_inquiry_submit` (`src/Inquiries/Controller/LegacyInquiryPathController.php`, POST only), `legacy_nearby` (`src/Search/Controller/LegacyNearbyPathController.php`).
- `robots.txt` disallows `/location/*/telefon` and `/location/*/anfrage` (`src/Seo/Controller/RobotsController.php`).
- `translations/cms+intl-icu.de.yaml`: `slug_prefix` is `hochzeitslocation.ch/location/`.
- Tests: `tests/Unit/Shared/NoOldPathLiteralTest.php`, `tests/Application/Seo/CanonicalHostTest.php`, `tests/Application/{Venues,Inquiries,Search}/Legacy*PathTest.php`; `tests/Deploy/htaccess-check.sh` (14 new cases, 1 renamed), `tests/Deploy/run.sh` `env_template()` (1 new case).
- No table, column, index, Twig component, console command, config file or env variable was added.

## How to use it

- **#66 extends `NoOldPathLiteralTest`** (`tests/Unit/Shared/NoOldPathLiteralTest.php`): add its old paths (`/hochzeitslocations…`) to the literal constant and its own legacy controllers to the allow-list constant. The test scans `src/`, `templates/`, `translations/`, `assets/`, `config/`, `public/`, `bin/`, `deploy/`.
- A new legacy path: copy the controller of the owning module. Venue GETs resolve the slug and redirect by route name; add the route to `PublicCacheHeadersTest` and `PublicPagesStartNoSessionTest`.
- Link to a venue or the near-me page by route name only (`venue_show`, `nearby`); never write the path.

## Decisions

- D1 Three legacy controllers, one per owning module; no new module, no phpat change. Undo: delete the three files and their tests.
- D2 Legacy venue GETs resolve the slug themselves: one 301 to the current slug, unknown 404, unpublished 410. The legacy telefon path does this without the phone rate limiter and is publicly cacheable (`s-maxage=86400`; 404/410 one hour), because it reveals only the current slug. `venue_phone`'s own history-slug 301 stays `private, no-store`. Undo: copy `venue_phone`'s headers into `legacy_venue_phone`.
- D3 The old inquiry POST answers 308 (keeps method and body), `no-store`, no lookup. Undo: change the status constant.
- D4 Venue legacy redirects drop the query; the near-me redirect keeps it.
- D5 "One 301" is measured from the canonical origin. `www` or `http` plus an old path takes two hops; `public/.htaccess` is unchanged (confirmed by the CTO).
- D6 `robots.txt` names only the new paths.
- D7 Docs corrected where the move made them false; `docs/product.md` not edited.
- `NoOldPathLiteralTest` has a constant `FILESYSTEM_PATHS` with one prefix, the directory `/home/djweddin/deploy/hochzeitslocation/` (`bin/deploy-gate`, `deploy/authorized_keys.example`): a server directory, not a URL. The prefix is stripped before the search, so a real old URL in those files still fails. Undo: remove the constant and rename the directory.
- `tests/Deploy/run.sh` requires exactly `DEFAULT_URI=https://hochzeitslocation.ch` in `deploy/env.local.example` (Step 4.3: the value is templated in the repository). The host's own `.env.local` is checked by the runbook line in `docs/operations.md` § URL move (#64).
- `docs/reference/admin/LocationEdit.dc.html:107` (design board) shows the new slug prefix, because the board mirrors the live label. Undo: revert that line.

## Deviations

- `SecurityHeadersTest` and `PublicRoutesAreLocalizedTest` were not edited (Step 2.5): both walk the router and pass unchanged.
- `Makefile` and `.github/workflows/*` held no old path; neither was touched.
- `CLAUDE.md` and `docs/content-format.md` held no old path; neither was touched.
- The `www` + `/location/…` case in `htaccess-check.sh` is checked with and without the TLS header (the plan asked for one case).
- `CanonicalHostTest` also checks `image:loc` entries and the near-me page's sitemap entry.
- `docs/performance-baseline.md`: the two rows under "History: #19" now name `/location/zunftsaal-erlenhof`; a sentence says which path was measured. Figures untouched.

## Carried forward

- **#66:** moves `/hochzeitslocations…`, landing and canton URLs and the Redirect-Map rows; extends `NoOldPathLiteralTest`; owns the landing slug `hochzeitslocation` in `translations/search+intl-icu.de.yaml`.
- **#60:** `ReservedPaths` must reserve `location` and `in-meiner-naehe`. It reads the router, so it should; confirm with a test.
- **Product owner, `docs/product.md:25`:** the near-me page is at `/in-meiner-naehe` (was `/hochzeitslocation-in-meiner-naehe`); the old path answers one 301 since #64. Header line 3 ("through #53") is also the owner's.
- **Not scheduled:** closing D5's two-hop case needs conditional host+path rules in `public/.htaccess`; they could not follow the slug history.
- **Not scheduled:** `module-venues.md:36` says `s-maxage=600` for `venue_show`; older than #64, not checked.
- **Review, confirmed:** the reading of "cached as the existing slug 301" for `legacy_venue_phone` (D2) holds; every purge clears the whole store, so no cached legacy 301 outlives a rename.
- **Minor review findings, not scheduled:** `/hochzeitslocation-in-meiner-naehe?_locale=…` answers 500 (`LegacyNearbyPathController.php:27` passes the query as route parameters); an old path with a trailing slash takes two 301s; `NoOldPathLiteralTest` matches only the exact literal with a leading slash and does not scan `admin-ui/src`, `tests/Load`, `Makefile`, `.github` (#66 extends it); `tests/Deploy/run.sh:662,690-691` stub sitemap keeps old paths; `expect_not_front_controller` in `htaccess-check.sh` cannot fail where it is used; `docs/operations.md:902` says canonical hosts come from `DEFAULT_URI` (in a request it is the request host).
- **Not verified:** a real browser re-posting the body after the 308 (D3); the tests assert only the 308 and its `Location`.
- Old `stats_events.path` values stay as recorded; nothing matches on them.

## Verification

- Phases 1–2: `make test` `OK (5989 tests, 68707 assertions)`, Vitest 35 files / 478 tests; `make phpstan` no errors.
- Phase 3: `NoOldPathLiteralTest` green; it failed with `templates/search/home.html.twig:132` when the literal was added, green after the revert.
- Phase 4: `CanonicalHostTest` 3 tests, 55 assertions; it failed when the expected host was `www.`. `make deploy-test` 255 `ok`, no `not ok`. ShellCheck (host 0.11.0, CI's call) and `dash -n`: no finding.
- Phase 6 gates: `make cs-fix` 0 files changed; `make lint` exit 0 (PHPStan no errors); `make test` `OK (5994 tests, 68567 assertions)`, Vitest 35 files / 478 tests; `make perf-check` `OK (23 tests, 291 assertions)`; `make deploy-test` both scripts "all cases passed".
- Manual on `localhost:8002` (seeded, slug `alpstube-buchenrain`), by curl: old show, `.md`, `/telefon` and near-me each answer one 301 (`public, s-maxage=86400`), two responses to a 200; near-me keeps the query, venue paths drop it; old POST 308 `no-store`; unknown slug 404. `robots.txt`, sitemap, `llms.txt`, canonical, `og:url`, JSON-LD carry `/location/`, no old path. One inquiry by curl: 303 to the signed `/location/…` URL, the guest mail links to `/location/…`. `make validate-html` on both pages: 0 errors.
- Lighthouse (dev mode, under test load): venue page 97 / 100 / 100 / SEO 69, near-me 99 / 100 / 100 / SEO 69. SEO fails only `is-crawlable`: the dev environment sends `X-Robots-Tag: noindex`. A prod-mode score needs `make perf-lighthouse`; not run.
- The old POST with an unknown slug answers 308, then `inquiry_submit` answers the 404 (D3: no lookup).
- Review (2026-12-12): 0 critical, 0 major, 5 minor; the code was checked per plan phase, the gates were re-run by `harness land`.
- Pending for a human: no browser. Implement's Chrome could not open `localhost:8002` (error page twice); the review tried once and the extension was not connected. So the browser checks are open: venue page and `/in-meiner-naehe` at 390 and 1440 px, phone reveal, keyboard walkthrough, one inquiry through the form; and a real phone (S11). The only template change in this cycle is a Twig comment in `templates/search/nearby.html.twig`.
