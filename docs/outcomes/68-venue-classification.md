# #68 venue-classification — outcome (2026-12-13)

## Delivered

A repeatable console import of «Location-Zuordnung» (Mentor T-6, R-37): `app:venues:import-classification <file.csv> [--dry-run]` sets Haupt-Art, weitere Arten, Lage and Stil of every venue from columns E–H, matched by slug (B, current or history) or new URL (O), through `ChangeVenueTerms`. It reports every unmatched row, every unknown value and the venues without a town, and a second run changes nothing. The "Am See" part of T-2 (R-2): a venue in a region with `is_lake`, by rule or stated, gets `setting.lake` on every region assignment, later venues included. The owner's runbook is `docs/operations.md` §Venue classification (#68). Data only: no page, route, migration, table, package or translation key.

## Interfaces

- Console: `app:venues:import-classification <file> [--dry-run]` (`Venues\Console\ImportClassificationCommand`). Line 1: `[Dry run: ]Rows: N. Changed: N, unchanged: N, unmatched: N, invalid: N, conflict: N, duplicate: N, refused: N.[ Ignored after row R: N.]`, then the non-empty lists (`Unmatched`, `Invalid, not applied`, `Conflict …`, `Duplicate …`, `Refused`, `No town (canton and town: app:venues:report-place-gaps)`, `Am See without a lake region`). Exit 0; exit 1 only for an unreadable file or a missing header column.
- `app:venues:recompute-regions`: its line ends `, lake added: N.`; one `PurgeListingsCache` after a real run with `lakeAdded > 0`.
- Venues: `ClassificationSheet` (`read()`, `rows()`, `blankLine()`, `ignoredAfterBlank()`, header constants), `ValueObject\ClassificationRow`, `ReadModel\VenueClassificationQuery::forNumber()` → `VenueClassificationState`, `VenueTermSet::ensure()` / `has()`, `VenueRegionChange::$lakeAdded`, `RecomputeRegionsResult::$lakeAdded`, `RegionCandidate::$isLake`.
- Geo: `RegionMatch::$isLake` (trailing, default false; #66 and #69 compile unchanged).
- Fixture `tests/Fixtures/Venues/location-zuordnung.csv`; tests `ClassificationSheetTest`, `ImportClassificationCommandTest`, `LakeSettingTest`.

## How to use it

- Production: the owner follows the runbook (dry run, read the lists, real run, dry run again says `Changed: 0`).
- Locally: `make sf c="app:venues:import-classification docs/harness/workbook/Location-Zuordnung.csv --dry-run"`; on demo data every real row is unmatched (demo slugs are fictional).
- A new label in the sheet: add it to the const map in `src/Venues/ClassificationSheet.php` and to the data provider of `ClassificationSheetTest`.
- Another system term on region assignment: call `VenueTermSet::ensure()` from `VenueRegionSet`, as `applyLakeRule()` does.

## Decisions

- D1 Lake is add-only (no source flag; staff's `lake` for a lake that is no region is real data). Undo: a `venue_terms.source` column and removal on recompute.
- D2 The rule lives in `VenueRegionSet::recompute()` and `change()`, before `write()`'s early return; not in `ChangeVenueTermsHandler`. Undo: delete the `applyLakeRule()` call.
- D3 An added lake purges: the regions card closes with a listings purge, the recompute command dispatches one `PurgeListingsCache`. Undo: drop both.
- D4 Columns by header name; the data ends at the first all-empty row, the rest is counted. Undo: column indexes in `ClassificationSheet`.
- D5 Match B (current or history slug), else O's `/location/<slug>`; conflict and duplicate skipped; no normalisation. Undo: add a normalisation step.
- D6 Labels by const map, trimmed, case-insensitive; a row with any problem is not applied at all. Undo: apply the valid parts.
- D7 E+F replace Haupt-Art and the whole `kind` group; non-empty G / H replace `setting` / `style` (`lake` kept in a lake region); the rest passes through. Undo: merge instead of replace in the command.
- D8 No-op rows are not dispatched (no audit, stamp or purge); a real change stamps `cms_edited_at`, so the folder import leaves the venue alone. Undo: drop the equality check.
- D9 Venues without a town are listed, no place data changes. D10 "Am See" in G is imported; an info list names those in no lake region. Undo: delete the lists.
- D11 Demo proof by an integration test (stated `bodensee`) and `festsaal-sonnenberg` by rule; no story change. Undo: a stated lake in a story.
- D12 Refusals are listed as "refused", the run goes on, exit 0. Undo: rethrow.
- Implement: the dry run of the lake rule is a flag (`has()` instead of `ensure()`), because `doctrine_transaction` flushes after every dispatch. Undo: none needed; a handler-level clear would not work.
- Implement: `ensure()` / `has()` also see `VenueTerm`s scheduled for insert, so a group replaced in the same unit of work is not doubled. Undo: read stored rows only.
- Implement: one `PurgeListingsCache` per recompute, not per venue, because every purge clears the whole store (#19). Undo: per-venue `PurgeVenueCache` once a precise purger exists.
- Implement: the BOM is skipped on the stream (a quoted first header kept its quotes otherwise); labels fold whitespace runs (NBSP, line breaks); O also takes an absolute URL and a trailing `/`. Undo: the stricter reading in `ClassificationSheet`.
- Implement: `$main` carries the setting only, as the CMS card; the no-op check compares the main setting when G is set, so a reordered G moves the main. Undo: compare code sets only.
- Implement: an invalid row claims no venue for the duplicate check; the D9/D10 lists cover every matched valid row. `changedFields` use the CMS card's names. Undo: one line each in the command.

## Deviations

- Extra API beyond the plan: `VenueTermSet::has()`, `ClassificationSheet::blankLine()`, `ClassificationRow::hasProblems()`, public header constants.
- The fixture has 6 data rows, so its summary row reads `Total,6`; conflict and duplicate are proven with a temp CSV, not the fixture.
- `RecomputeRegionsCommandTest` pinned the old full line and `VenueRegionSetTest`'s card save now expects one listings purge (its venue lies in `vierwaldstaettersee`): both updated.
- `VenueClassificationQuery` references `ChangeVenueTermsHandler::GROUPS` (ReadModel → CommandHandler, allowed by phpat) as the one source of the 8 groups.
- Runbook: the recompute step is a dry run that must print `lake added: 0`, with a real run only above 0, because the deploy has already run it.

## Carried forward

- A CMS untick of "Am See" on a venue in a lake region comes back at its next region assignment (D1). A source flag on `venue_terms` fixes it: #76 or a later cycle.
- The production run is the owner's, by the runbook. Pending for the owner.
- `setting.forest` ("Im Wald") is never set by the sheet: it has no such value.
- `GooglePlaceReport` has the same BOM gap with a quoted first header; harmless there today (its `number` column is never quoted). Not scheduled.
- `bin/deploy` runs `app:venues:recompute-regions` on every deploy, so the first deploy after #68 lands adds `setting.lake` to every venue in a lake region and purges the listings once.

- Minor review findings, not scheduled: runbook step 7 says the `lake` count "is not smaller" and then names the case that lowers it; the runbook has no read-only pre-deploy count of the venues the deploy's recompute will give "Am See".

## Verification

- `make cs-fix` (0 files), `make lint` exit 0, `make test` exit 0 (PHPUnit OK, 6376 tests; Vitest 35 files passed), `make perf-check` OK (23 tests).
- New tests: `LakeSettingTest` (8), `ImportClassificationCommandTest` (6), `ClassificationSheetTest` (50 incl. data sets); adjusted `VenueTermSetTest`, `RecomputeRegionsCommandTest`, `VenueRegionSetTest`, `RegionMatcherTest`.
- Seed proof (lane D, :8004): `make db-fresh && make seed`; `app:venues:recompute-regions --dry-run` → `Venues: 61. Changed: 0, unchanged: 61, without a region: 14, lake added: 0.`; `festsaal-sonnenberg` has `setting.lake`; `app:venues:import-classification docs/harness/workbook/Location-Zuordnung.csv --dry-run` → exit 0, `Rows: 249 … unmatched: 249 … Ignored after row 251: 19.` (demo slugs are fictional); `/health` ok.
- No page changes, so no S11 UI checks (data only). Pending for the owner: the production run by the runbook in `docs/operations.md` § Venue classification (#68).
