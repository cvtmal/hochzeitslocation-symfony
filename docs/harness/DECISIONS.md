# Decisions and owner inbox

Edited only by the CTO. The owner reads this file to check in: every row in the log is a call that was made without asking and can be reversed.

## Owner inbox

Things only the owner can do or approve. The project keeps moving on the default meanwhile.

| # | What is needed | Why | Default we run on | Status |
|---|---|---|---|---|
| O-1 | Trim the `~/.claudepj` profile for harness runs: disconnect the claude.ai connectors and plugins a build does not need (Adobe, Ahrefs, Semrush, Zapier, Bilano, Calendar, Drive, marketing, cyon, cx-*). | A fresh teammate starts at about 80k tokens instead of about 50k, which leaves 70k of working room below the 150k limit. Files under `~/.claude*` are the owner's. | Sessions run as they are; every M and L phase is split over more sessions and bulk work goes to subagents. | open |
| O-2 | Local rules L-1 (lanes open with `--no-install`) and L-3 (subagent findings go to a file) are upstream candidates for the plugin. | Only the owner writes to the dark-factory repository. | The rule stays local. | open |
| O-3 | Allow the CTO session to write columns F and G of «Mentor» (rows 16–72), or enter the statuses by hand. | Auto mode refused the write to the Google workbook on 2026-12-12 (a subagent with the Sheets connector); a refused action is not done another way. | G2's default: the «Mentor» updates wait. `docs/harness/STATE.md` § Mentor updates waiting lists what to enter; each outcome file names its `T-n`. | open |

## Log

Newest last. "Undo" says what it would take to reverse the call.

| ID | Date | By | Decision | Why | Undo |
|---|---|---|---|---|---|
| D-001 | 2026-12-12 | CTO-1 | The bootstrap commit `af18785` took everything in the main checkout, including the uncommitted `compose.yaml` change (tmpfs for `var/lock`). | The bootstrap list says to commit what is present, and lanes need the lock fix for `RateLimiterLockTest`. | Revert that hunk of `compose.yaml`. |
| D-002 | 2026-12-12 | CTO-1 | The workbook snapshot (S23) was written by a subagent of the CTO session through saved connector results and a script, and checked column by column against a second read. | Reading eight tabs in the CTO's own context would have cost about half its budget. | Re-export a tab with File → Download → CSV into `docs/harness/workbook/`. |
| D-003 | 2026-12-12 | CTO-1 | Teammate limits stay at 150k/180k although the baseline is 80k; spawn prompts tell teammates to delegate bulk reading and to keep output in files. | The limits are the playbook's and `harness ctx` judges by them. | Owner trims the profile (O-1). |
| D-004 | 2026-12-12 | CTO-1 (#60 research) | A region's rule is one JSONB column with canton codes, municipality BFS numbers and circles with literal centre coordinates, not town ids; the seed migration does no town lookup, and "fails loudly" is an integration test on the real towns dataset. | `towns` is empty when migrations run (fresh database, `app_test`, first deploy) and its ids differ per environment. Departs from the wording of S20; #76 and #85 build on this shape. | Add a `town_id` rule part in a later migration. |
| D-005 | 2026-12-12 | CTO-1 (#59 research) | #59 does not rename the `landing.building.*` rows of `content_blocks`; they stay until #66 deletes the old landing machinery, and kind pages show the fallback text meanwhile. | `content_blocks` is #66's table and nothing is deployed between the two cycles. | Let #66 carry the texts over instead of deleting them. |
| D-006 | 2026-12-12 | #59 research | `style[]` is an OR filter like Lage and kind; `down()` of the building → kind migration restores terms through an inverse map and is lossy (exact terms from the Neon restore); no CHECK "published ⇒ main_kind", the handler and the import enforce it. | Research decisions D5, D10, D11 of `venue-kinds`. | Change the filter mode in `SearchCriteria`; add a backup table to the migration. |
| D-007 | 2026-12-12 | CTO-1 (#60 research) | `am-rhein` holds every municipality whose boundary touches the Rhine by the swisstopo geometry: the research's list of 49 (Riehen in; Eschenz and Basadingen-Schlattingen out). Interlaken keeps its 20 km circle although Thun lies inside it; among regions matched by a circle the nearest centre wins the primary proposal. The research's W1–W19 (how each rule text of «Seitenstruktur» is read) are accepted as written in the research artifact. | The sheet's rule texts leave these open, and a third research session would have cost an hour. | Staff change a region's rule in the back office (#76), or a migration re-seeds it. |
| D-008 | 2026-12-12 | CTO-1 (#59 plan) | #59 uses two migrations (additive first, guarded re-keying and removal of `building` last); the handler refuses a published venue without a Haupt-Art; old building slugs answer 404 in #59 and get no redirect there, #66 writes every redirect of old landing URLs from «Redirect-Map». | A redirect in #59 would become a chain once #66 moves the pages (S5), and nothing is deployed between the two. | Add the map to #59's landing controller. |
| D-009 | 2026-12-12 | CTO-1 (#60 plan check) | For #60 the hotspot rule "append one line" is read as: `VenueCard.php` gets a case, three match arms and imports; `bin/deploy` gets the region recompute call after the towns import; `tests/Deploy/release-check.sh` gets one line for it; two existing lines of `docs/operations.md` may be corrected to name the new command. | A card needs all of these to exist, and a runbook line the cycle made false is corrected by that cycle. | Move the recompute into a migration-time step or a manual runbook step. |
