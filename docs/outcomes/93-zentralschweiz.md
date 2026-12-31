# #93 zentralschweiz — outcome (2026-12-31)

## Delivered

`/zentralschweiz` exists: a hub region with the cantons LU, UR, SZ, OW, NW and ZG, and its landing page, indexable from 3 venues. The home search suggests it for "Zentralschweiz" and "Innerschweiz". `/zentralschweiz` and `/vierwaldstaettersee` link to each other under "Verwandte Seiten". No venue's primary region moves through the new region. Serves R-58 (GH-24, point 7).

## Interfaces

- Migration `Version20261231132102`: column `regions.aliases` (JSONB, default `[]`, `chk_regions_aliases`: an array), one row in `regions`, one in `landing_pages`. Now 38 regions (11 hubs) and 53 pages.
- `Geo\Entity\Region::aliases(): list<string>`; the constructor and `revise()` are unchanged, so a CMS save keeps the aliases.
- `Search\ReadModel\WhereSuggestionQuery`: matches the name and the aliases, shows the name.
- `Search\ReadModel\LandingPageQuery::related()`: `siblings` of a hub region's page also hold the hubs whose rule shares a canton with it. Still one statement.
- Seeds: `data/geo/regions/seed.json` (every entry has `aliases`), `data/landing/seed.json`.
- No new route, template, translation, asset, command or setting.

## How to use it

- Another alias: a migration that sets `regions.aliases`, and the same value in `data/geo/regions/seed.json` (`RegionSeedTest` compares them).
- Before and after the deploy: `docs/operations.md` § Region Zentralschweiz (#93), two read-only counts.

## Decisions

- The two pages are linked by their shared canton, not by `parent_id`: a parent would have changed the breadcrumbs, the hub lists and the children of the lake page. Undo: remove the second `sibling` branch in `related()`.
- `RegionCandidate` (the choice of the primary region) is unchanged. An area beats a hub; in UR, OW and NW both hubs match by canton alone, and the lake wins because its name sorts first. `VenueRegionSetTest` pins that.
- Aliases are JSONB and not editable in the CMS: no requirement asks for a field.
- `stated` is false: the cantons decide, nobody has to put a venue in by hand.
- The migration has no guard on the number of rows, because staff can add regions in the CMS.

## Deviations

- None from the settled decisions. From the plan: the page checks in a browser were done in the review, not in the implementation (see Verification).

## Carried forward

- For the owner: texts may link the word "Zentralschweiz" to `/vierwaldstaettersee`, because the new page did not exist when they were written. The snapshot `docs/harness/workbook/Toni Texte.csv:169` (Luzern) does; production was not checked. Such links should go to `/zentralschweiz`; staff edit them under `/admin/landingpages`.
- For the owner: `/zentralschweiz` has no text of its own yet and shows the automatic introduction.
- Renaming "Vierwaldstättersee" or "Zentralschweiz" can move the primary region of venues in UR, OW and NW. Not scheduled.
- Known effects of an 11th hub: one more entry in the home page's region chips, in the footer and in the region choice of the partner form; the FAQ "Wo liegt …?" of a venue in the six cantons also names Zentralschweiz.
- Minor review finding, not scheduled: at 1440 px the 11 region chips of the home page need a second row, with "Zürich" alone in it.

## Verification

- `make cs-fix`, `make lint` (exit 0); `make test`: 8338 PHPUnit tests and 39 Vitest files green; `make perf-check`: 27 tests green.
- Migration up, down and up again on the lane's database: 38 regions and 53 pages, 37 and 52 after `down()`.
- Demo data (64 venues): the runbook's count before the migration gives 0 and 0; after it and the recomputation 16 venues have the region, 0 as primary. The primary region of all 50 venues that have one is the same with and without the new region.
- By `curl` on port 8001: `/zentralschweiz` answers 200 with 16 Locations; both pages hold the link to the other; the sitemap holds the page; `/_search/suche?wo=Innerschweiz` and `wo=Zentralschweiz` redirect to it; the home page's chips and the footer show it.
- `make validate-html URL=/zentralschweiz`: no errors. Lighthouse (dev): performance 97, accessibility 100, best practices 100, SEO 66. `/vierwaldstaettersee` has 99, 100, 100, 66 in the same lane; the only failed SEO audit on both is `is-crawlable`, the `noindex` of the dev environment.
- Review, with headless Chrome at 390 and 1440 px: `/zentralschweiz` has the layout of `/vierwaldstaettersee`, each links to the other, no horizontal scrolling and no console error on either page or on the home page. "Innerschweiz" typed in "Wo" shows "Zentralschweiz"; arrow and Enter take it, the next Enter opens the page (1440 px). A phone has no "Wo" field on the home page: its search button opens the filters of `/locations`, whose place field uses the same suggestions; "Innerschweiz" there gives the region and 16 Locations (390 px).
- Pending for a human: nothing.
