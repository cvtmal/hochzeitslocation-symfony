# #75 text-import — outcome (2026-12-13)

## Delivered
A console import `app:cms:import-page-texts <file.csv> [--dry-run]` reads a CSV export of the «Toni Texte» sheet and writes every row with status "fertig" into the landing page whose slug equals the row's URL (column E): K title, M meta description, O H1, P intro, Q/R · S/T · U/V the three sections, W the FAQ. It goes through `SaveLandingPage` on `command.bus`, so each write has an audit row (actor `console`), a listings-cache purge and the new stale check (`loadedAt`). A row whose texts already equal the page is "unchanged" and not dispatched, so a second run changes nothing. Unknown URLs, duplicates, refusals, an unsplittable FAQ and half sections are listed. The runbook for the owner's production run is `docs/operations.md` § "Page texts (#75)".

## Interfaces
- Console: `src/Cms/Console/ImportPageTextsCommand.php` (`app:cms:import-page-texts`, argument `file`, option `--dry-run`; exit FAILURE only for a missing/unreadable file or a header that is not the sheet). Output: `[Dry run: ]Rows: n. Changed: n, unchanged: n, not fertig: n, unknown URL: n, duplicate: n, refused: n.[ Ignored after row r: n.]` then the lists `Unknown URL`, `Duplicate, not applied`, `Refused`, `FAQ not split, FAQ left as it was`, `Incomplete section, skipped`.
- `SaveLandingPage` gained the last constructor argument `?string $loadedAt = null` (`landing_pages.updated_at` in Unix seconds when the texts were read; null = no check). Handler throws `App\Cms\Exception\LandingPageStale::forSlug()` when an existing page's `updatedAt()->format('U')` differs. A new page ignores it.
- `src/Cms/PageTextSheet.php`: `read(path)`, `rows(): list<PageTextRow>`, `blankLine()`, `ignoredAfterBlank()`, `static faq(cell): ?list<{question, answer}>`, column constants, `FAQ_NOT_SPLIT`.
- `src/Cms/ValueObject/PageTextRow.php`: line, status, url, title/meta/h1/intro (trimmed, '' → null), sections, faq (null = not split), problems; `isFertig()`, `slug()` (null for `/`).
- Read model `src/Cms/ReadModel/LandingPageTextsQuery::all(): array<slug, LandingPageTexts>` — every field `SaveLandingPage` needs plus `loadedAt` (epoch seconds of `updated_at`).
- No schema change, no route, no template change.

## How to use it
- #76's editor: pass `loadedAt` (read it with `EXTRACT(EPOCH FROM updated_at)::bigint`, as `LandingPageTextsQuery` does) and show `LandingPageStale` as the stale message.
- `LandingPageTextsQuery` gives the full current state of every landing page for any full-replace `SaveLandingPage` caller.

## Decisions
- D1 stale token = `updated_at` in Unix seconds (same granularity as Venues' `RowTokens`). Undo: drop the argument.
- D2 a "fertig" row is the page's whole text set: an empty cell clears its field, an empty section pair drops the section, an empty W clears the FAQ; only an unsplittable W leaves the FAQ as it was. Undo: treat empty cells as "leave alone" in the command.
- D3 **the sheet wins over the back office**: with no schema change the import cannot tell a re-run from a new delivery, so a staff edit made after an import is overwritten by the next run of its "fertig" row (runbook says so).
- D4 status `fertig` case-insensitive and trimmed; URL → slug by dropping one leading and one trailing `/`, exact match; second row for a slug = duplicate.
- D5 columns by position, guarded by the header.
- D6 FAQ: blocks split on blank lines; a block whose first line ends with `?` starts an entry; a following block without `?` continues the answer. A question block followed by a block without `?` takes that block as its answer (more lenient than the plan's wording); unsplittable = text before the first question, or an answer still empty at the end.
- D8 unchanged detection compares the row's normalised values with the read model; no dispatch, no audit row, no purge when equal.

## Deviations
- Extra tests beyond the plan: `test_a_new_page_ignores_the_token`, `test_an_empty_cell_clears_its_field`.
- Tests that save the same page twice in one process call `$em->clear()` first: `updated_at` is `TIMESTAMP(0)` and Postgres rounds, so the in-memory entity's seconds can differ from the stored ones and the second save would be refused as stale. Production runs and #76's requests are separate processes, so this is test-only. Recorded in `.claude/rules/module-cms.md`.
- `.claude/rules/module-cms.md`: #66's line "No caller in the app yet" now names this import as caller.

## Carried forward
- Column X "Interne Links" and columns D, F–J, L, N, Y–AB are not imported (not in R-36's mapping).
- Rows for `/`, `/in-meiner-naehe`, `/die-schoensten-hochzeitslocations`, `/ratgeber/*`, `/ueber-uns` have no landing page and are reported as unknown URL: Ratgeber → #80, curated list → #81, home/start page texts → no cycle yet (CTO).
- D3 for #76: the editor may want a note that Toni's sheet overwrites edits of imported pages.
- The snapshot of 2026-12-13 has no "fertig" row (63 offen, 23 Review), so a production run today changes nothing.
- Review minors, not scheduled: FAQ entries without a blank line between them merge silently; `holds()` depends on the read model's key order.

## Verification
- `make cs-fix`, `make lint` (PHPStan: no errors), `make test` (PHPUnit OK 6923 tests / 73523 assertions; Vitest 35 files passed), `make perf-check` (OK 24 tests): all exit 0 at `41aed97` + docs.
- Snapshot dry run: `Dry run: Rows: 86. Changed: 0, unchanged: 0, not fertig: 86, unknown URL: 0, duplicate: 0, refused: 0. Ignored after row 88: 2.`
- Dev run with the 23 Review rows set to fertig (`var/toni-fertig.csv`): dry run and real run `Changed: 18, not fertig: 63, unknown URL: 5` (`/`, `/in-meiner-naehe`, `/die-schoensten-hochzeitslocations`, `/ratgeber/hochzeit-kosten`, `/ratgeber/freie-trauung`); a third run `Changed: 0, unchanged: 18`.
- `curl` on localhost:8003: `/zuerich`, `/hochzeitssaal`, `/bodensee` answer 200 with the imported title, meta, H1 and section headings; Markdown renders as `<a href>` (no raw `](/` left); `/zuerich` and `/hochzeitssaal` carry `FAQPage` JSON-LD, `/bodensee` (no FAQ) none.
- Review (2026-12-13): all rows forced to fertig, dry run: unchanged 52, unknown URL 34 (only `/`, `/in-meiner-naehe`, `/die-schoensten-hochzeitslocations`, `/ratgeber/*`, `/ueber-uns`); `make validate-html URL=/zuerich` no errors. Mentor task: T-23 (R-36), fully.
- **Pending human verification:** the visual check of those three pages at 390 px and 1440 px (the Chrome extension was not connected in this session).
