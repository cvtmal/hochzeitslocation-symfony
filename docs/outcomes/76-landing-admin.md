# #76 landing-admin — outcome (2026-12-13)

## Delivered
The back office can now list and edit the 52 landing pages and the 37 regions. The landing editor covers slug, name, main keyword, indexable, title, meta description, H1, intro, up to 3 sections and the FAQ. It shows a search-result preview that updates while you type. An import edit made between loading and saving is refused as stale (409). A slug change keeps the old address as a 301 through `landing_page_slug_history`. The region editor covers name, slug, type, parent, main keyword, `is_lake`, `stated` and the rule: canton chips, municipality chips plus 3 town rows, and the stored circles plus 2 new circle rows. Saving dispatches `SaveRegion`, which is now auditable, and then `RecomputeVenueRegions`, and the flash reports the counts. A region without a page links to "Landingpage anlegen". Reserved and taken slugs are refused in the form and the handler. `ReservedPaths` now also refuses `media`, `assets` and `admin-build`. An `a/b` slug must end in `/hochzeitssaal`.

## Interfaces
- Routes (ROLE_EDITOR, unlocalized): `admin_landing_pages` `GET /admin/landingpages`; `admin_landing_pages_new` `GET|POST /admin/landingpages/neu?region=<slug>`; `admin_landing_pages_edit` `GET|POST /admin/landingpages/{id}`; `admin_regions` `GET /admin/regionen`; `admin_regions_new` `GET|POST /admin/regionen/neu`; `admin_regions_edit` `GET|POST /admin/regionen/{id}`; `admin_api_cms_region_towns` `GET /admin/api/cms/regionen/orte?q=` (JSON `{"options":[{value,label,detail}]}`).
- Table `landing_page_slug_history` (migration `Version20261213110957`), entity `Cms\Entity\LandingPageSlugHistory` and repository; `SaveLandingPageHandler` writes it in the same transaction.
- `Search\ReadModel\LandingPageQuery::currentSlugFor(string): ?string`, used by `LandingPageController` for the 301.
- Shared contract `Shared\Extension\LandingPagePreview` (`venueCounts()`, `facts(...)` → `Shared\ValueObject\LandingPageFacts`), implemented by `Seo\Extension\LandingPagePreviewProvider`.
- Read models: `Cms\ReadModel\LandingPageEditQuery` (`list`, `byId`, `newRegionPage`), `RegionAdminQuery` (`list` in tree order with `depth`, `byId`, `venues`, `parentChoices`), `RegionTownQuery` (`search`, `byIds`, `municipalityLabels`).
- Forms `Cms\Form\LandingPageEditorType`/`LandingPageData`, `RegionEditorType`/`RegionData`; nav items `LandingPagesNavigationItem` (200, `file-text`), `RegionsNavigationItem` (150, `search`).
- `Geo\Command\SaveRegion` implements `AuditableCommand` (subject `region`/slug); handler slug max 64 (column stays 80); `InvalidRegion::problem()` and `InvalidLandingPage::slugProblem()` say which field an error belongs to.
- `ReservedPaths::PUBLIC_DIRECTORIES`. Templates `templates/admin/cms/landing/*`, `templates/admin/cms/region/*`; styles `assets/styles/cms/_landing.scss`; script `assets/js/admin/serp-preview.js`.

## How to use it
- New code that needs a page's public facts (count, default title/description/H1) calls `LandingPagePreview` (`src/Shared/Extension/LandingPagePreview.php`).
- A region write goes through `SaveRegion` followed by `RecomputeVenueRegions` (pattern in `src/Cms/Controller/RegionEditController.php`).
- Renaming a page needs no other step: `LandingPageQuery::currentSlugFor` sends the old URL to the new one with a 301.

## Decisions
- The stale token comes from #75, which had landed, so the fallback (plan 0.3) was skipped.
- List counts use `ListingQuery::count` once per page (52 queries on the list) rather than a copy of the sitemap SQL, so the counts always match the public page.
- The editor has its own read model and does not share #75's `LandingPageTextsQuery`.
- Town search folds names with `geo_fold_de`/`geo_search_key`, as `PlaceLookup` does, not with `unaccent`.
- Circle rows are nested collections (`circleRows[N]`, `newCircleRows[N]`), as in the landing editor.
- `RegionData::rule()` takes the resolved towns, so an unknown town id is reported on its own row (422).
- The region nav icon is `search`, because the sprite has no map icon.
- `parentChoices` leaves out the region's own descendants, so a loop cannot be picked.
- The region editor has no stale-edit check (research D7): at most two staff users and no import writes regions. Undo: add a loaded-at token to `SaveRegion` as `SaveLandingPage` has.

## Deviations
- The existing `bern/admin` test case moved to `bern/hochzeitssaal`, because the combo rule now refuses `bern/admin`.
- `RegionEditorTest` builds its Kriens venue with `VenueFactory` instead of `RegionsStory`, so it needs no demo media.
- There is no `docs/operations.md` section: the migration only creates an empty table (plan 8.2).

## Carried forward
- Deleting regions or landing pages (no command; the FKs are RESTRICT): later CMS cycle.
- Changing a region from area to hub while it has children is not checked by the handler or the DB: later CMS cycle.
- Hard-coded slugs (`HomeController::CATEGORY_PAGES`, `LegacyLandingTargets`, `HomeSearchTarget`) are not updated after a rename. They still work through the 301.
- The stale token has whole seconds, so two saves in the same second are not detected (known weakness; the test bumps `updated_at` by 5 s).
- "Landingpages" (200) ties with Portal's "Partner" item; "Regionen" (150) sorts after "Partner".
- Lighthouse SEO 54 on `/admin/regionen` comes from the back office's noindex, as on other admin pages.

- Minor review findings, not scheduled: a region save that changes only name/slug/`is_lake` clears no public cache unless venues move; the flash does not name venues dropped out of a locked primary region; a region slug change breaks old `?region=` links.

## Verification
- `make cs-fix` 0, `make lint` 0, `make test` 0: PHPUnit OK with 7069 tests and 75223 assertions, Vitest 494/494 (`serp-preview.test.js` included). `make perf-check` 0.
- Step 7.6 recompute timing on the seeded lane (64 venues, dev env, test suite running alongside): a changed region save took 628 ms against 202 ms for an unchanged one (no recompute), so about 0.4 s of the request is the recompute. `app:venues:recompute-regions` takes 0.45–0.67 s including console boot.
- Headless Chrome (CDP) at 1440 and 390 px: `/admin/landingpages`, `/admin/landingpages/<zuerich>` (typing a title updates the preview), `/admin/regionen`, `/admin/regionen/<luzern>`. All returned 200 with no JS errors and no horizontal scroll.
- Done-when flow in the browser: created `testkriens` (area under Luzern, circle Kriens 5 km) → 303, its edit page listed venues 61 and 3 → "Landingpage anlegen" → saved → `GET /testkriens` 200 with 2 cards. Slug `admin` → 422 with the reserved message. A circle change flashed "… 2 Locations neu zugeordnet, 14 ohne Region."
- `make validate-html … ADMIN=1` reported no errors on all four pages. `make lighthouse URL=/admin/regionen ADMIN=1`: performance 95, accessibility 100, best practices 100, SEO 54.
- Still needs a person: a check on a real phone.
