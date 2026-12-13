# Harness state

The CTO's memory. Edited only by the active CTO, with small edits. A successor resumes from this file alone.

## Now

- **CTO generation:** 9
- **Phase of the project:** building the v2 plan (#58–#87); demo on Wednesday 2026-12-16
- **Wave in progress:** W1: #67 landed `1552e51` 00:40, #68 landed `2da2566` 02:04, #69 landed `b1088c2` 02:31 (CTO-6). Tell `c66-impl-3`: #69 is on main, so #66 merges `faq_jsonld` at its rebase and checks that the breadcrumb's region link opens `/<slug>`. W0 is complete (#58–#64, #87 all landed; #63 `a5e2cb5` at 23:57). W1: #65 implement session 1, #66 implement segment 1 of 3, #67 review; next: #69 in lane B once the CI run of `a5e2cb5` is green, #68 in lane D after #67

## Mechanics

How the harness expects Claude Code to behave. The first CTO confirms the lines marked "Verify" in its preflight (the CTO playbook §3) and corrects this section to match what it finds.

- Engine: dark-factory 1.0.0 · config `/Users/damianermanni/.claudepj` (recorded by CTO-1, 2026-12-12).
- Verified 2026-12-12: `harness` is on PATH for a pane teammate in its lane and for a `claude --bg` session; a teammate's Skill tool lists `dark-factory:teammate` and the `rpi:*` skills.
- Agent teams are switched on for this repository in `.claude/settings.json` (`CLAUDE_CODE_EXPERIMENTAL_AGENT_TEAMS=1`). A teammate is spawned by an Agent call that has a `name` and no `isolation`. Teammates load `CLAUDE.md`, skills and MCP servers but not the lead's conversation. They start in the lead's permission mode. No nested teams; the lead cannot change; in-process teammates do not survive a resume of the lead.
- The model's context window is much larger than the budgets in the CTO playbook §2, and nothing compacts or stops a session at those budgets. They are enforced only by us.
- Verified 2026-12-12: a pane teammate is its own `session` row in `harness ctx`, WHERE = its lane; STATUS reads `ended` while it is alive, so judge liveness by AGE. A CTO subagent (no name) is an `agent` row.
- `harness ctx --self` identifies the session by `CLAUDE_CODE_SESSION_ID`. Inside an in-process teammate or a subagent that is the parent's id, so `--self` prints the parent's row; such a teammate finds its own row with `harness ctx <its name>`.
- Verified 2026-12-12: teammates list the `rpi:*` skills. Browser tools (`mcp__claude-in-chrome__*`) are listed as deferred tools for a teammate; a connected browser was not proven (one Chrome is shared by all lanes, see memory: resize min 500 px, exact 390 needs headless).
- Verified 2026-12-12: `harness successor --test` wrote `ok` from this session and from a `claude --bg` session; auto mode let `claude stop` and `claude rm` through. Never run `claude logs` unfiltered: it dumps the terminal's escape codes (cost CTO-1 about 10k). A `CronCreate` one-off job set seven minutes ahead fired while the CTO was idle (2026-12-12 15:51); the watchdog is a recurring job every 10 minutes.
- A `claude --bg` session is not inside iTerm2: with `teammateMode: iterm2` it cannot spawn teammates, so it is started with `--settings '{"teammateMode":"in-process"}'`. In-process teammates share the lead's working directory (engine incident I-2), so such a CTO starts lane teammates as background sessions (the CTO playbook §5, §10).
- Background sessions cannot edit files in the shared main checkout; a `--bg` CTO edits harness files in a private worktree (the CTO playbook §4, "Pushing harness files").
- A `cd` in a Bash call moves the session's own working directory; start processes in a lane from a subshell, `( cd <lane> && … )`.
- Worktrees under `.claude/worktrees/` can be entered with EnterWorktree and a `path` without a prompt.
- `harness land` pushes to `origin` and does not move the local `main` of the main checkout; the CTO runs `git pull --ff-only` there after each landing.
- `harness lane open` writes ignore rules into `.git/info/exclude`, so lane files never show up as changes. `HARNESS_GATES` for `land` takes one command per line.
- `make -n` is not a safe dry run: GNU make still executes recipe lines that contain `$(MAKE)`. In an earlier run a dry run of a start target started a lane's server. Read the Makefile instead.
- Fresh-session baseline, measured 2026-12-12: a pane teammate is at about 80k after entering its lane (the claude.ai connectors and skill lists of the profile); the CTO started at 88k; a `--bg` session at about 55k. A teammate's working room below 150k is therefore about 70k: plan one session per phase without exception, a `-2` session for every M and L implement, and subagents for bulk steps. Loading tool schemas with ToolSearch is expensive for the CTO (about 15k for nine tools).

## Board

Status of every cycle is the last column of the overview in `docs/rpi-cycles.md`. This table holds only what is in flight.

| Cycle | Phase | Teammate | Lane | Since | Note |
|---|---|---|---|---|---|
| #75 `text-import` | review (lands if Complete) running **as a background session** | `c75-review` (09:45; id `56ea9a26`. Report file: `.claude/worktrees/text-import/.rpi-tracking/reports/c75-review.md`) | C · 8003 | 12-13 08:58 | W2, S. Implement accepted 09:44: make test green (6923), outcome written. Pending human: visual check of /zuerich, /hochzeitssaal, /bodensee. Texts for /, /in-meiner-naehe, /die-schoensten…, /ratgeber/*, /ueber-uns have no page (#80, #81; home none). Tell #76: reuse `SaveLandingPage::$loadedAt`, editor may say the import overwrites (D-032). Then #76 |
| #70 `venue-form-prices` | review (lands if Complete) running **as a background session** | `c70-review` (08:50; id `35775752`. Report file: `.claude/worktrees/venue-form-prices/.rpi-tracking/reports/c70-review.md`) | D · 8004 | 12-13 03:37 | critical path (W2 Must), L. Implement session 2 accepted 08:49: full gates green (6897), last `1d39b78`, outcome file written. Told to merge `_package_notice` with #71's at the rebase. Pending human: real-Chrome look, screen reader. For #77: CSP `frame-src` for YouTube/Vimeo |
| #74 `multi-inquiry` | review (lands if Complete) running **as a background session** | `c74-review` (09:36; id `57ba2c00`. Report file: `.claude/worktrees/multi-inquiry/.rpi-tracking/reports/c74-review.md`) | B · 8002 | 12-13 07:23 | W2 Must. Implement accepted 09:35: make test green (6841), Lighthouse /anfrage 98/100/100/66 (SEO = intended noindex), outcome `844251d`. Pending human: real-phone check. Landing HTML headroom ~3 KB. L-7 from its incident |
| #73 `map-pins` | review (lands if Complete) running **as a background session** | `c73-review` (09:00; id `263150d1`. Report file: `.claude/worktrees/map-pins/.rpi-tracking/reports/c73-review.md`) | A · 8001 | 12-13 07:53 | W2 Must (may slip past the demo). Implement accepted 08:59: make test green (6856, Vitest 490), outcome `1687b20`. Pending human: map check (no Maps key in lane), exact 390 px view |

## Next actions

Written by CTO-8 at 08:03. Every teammate is a background session on Opus 5.5 (ids and report files on the board). CTO-8's watcher script dies with it: rebuild one watcher per session (report file or 205k, § Notes "Loop for a report file and tokens") and the watchdog cron (every 10 minutes).

1. **Adopt the background sessions** on the board: `c70-impl-2`, `c71-review-2`, `c73-plan`, `c74-impl`. On an accepted report: `claude stop <id>`, `claude rm <id>`.
2. **Lane C, #71:** `c71-review-2` re-reviews and lands. After the landing: `git pull --rebase origin main`, `harness lane close profile-by-package`, row ✅ Done, «Mentor» T-51 "in Arbeit" with a dated remark (R-8 also has T-0; #77 finishes R-8). If #71 lands first, **tell `c70-impl-2`/`c70-review`** to merge `_package_notice.html.twig` subjects and `package_notice.*` keys at the rebase. Then lane C takes #75 `text-import` (Plan start, S; `content/` clone per D-022) once the landing's CI run is green, then #76.
3. **Lane D, #70:** `c70-impl-2` (Phases 8–13) → `c70-review`. #70 lands → #77 and #78 (W3) become ready once #71 has landed too.
4. **Lane B, #74:** `c74-impl` (Phases 1–4, was at 178k at 07:51: may stop at its checkpoint; then `c74-impl-2` from its report) → `c74-impl-2` (Phases 5–8; Step 5.3 measures the landing budget) → `c74-review`.
5. **Lane A, #73:** `c73-plan` → `c73-impl` → `c73-review`.
6. W3 after that: #77 (70, 71; CSP `frame-src` for YouTube/Vimeo), #78 (59, 66, 70; region chip on `/locations?region=`). W4 Should after every Must: #79–#81.
7. Landing checks: a land is running if `ps -ax -o pid=,command= | grep 'harness land' | grep -v -e grep -e pgrep` prints a line. **`pgrep -f 'harness land'` also matches your own watcher shells** and never goes quiet. Commit locally while a land runs; push after it (`git pull --rebase origin main` first).
8. Spawn prompt shape (CTO-8's): role line; cycle line; "You run as a background session; your report file is the channel (.rpi-tracking/reports/<name>.md). You are already in the worktree. Ports: export …"; the L-5 limits line with "Never use Read, Edit or sed on files under src/, tests/, translations/, templates/, assets/, config/, .claude/rules/ or docs/operations.md"; "Save context: …" for implement and review; "Minor findings: skip. If Complete, land with harness land." for reviews. Spawn `( cd <lane> && claude --bg --name <n> --model claude-opus-5-5 --settings '{"teammateMode":"in-process"}' "$P" )`.

## Mentor updates waiting

For the owner to enter in «Mentor» (O-3). The `T-n` of a requirement are in `docs/rpi-cycles.md` § Requirements.

- Nothing waits. 2026-12-12 20:05, CTO-3: the write works (O-3). Entered: T-1 to T-5, T-11, T-15, T-22 "in Arbeit"; T-10 and T-12 "in Arbeit" with a dated remark in G (part #64 landed); T-13 and T-20 "erledigt". T-n is sheet row 16 + n (checked against column A). R-52 (#87) has no task. From now on the CTO enters the status at each start and landing (load only `get_values` and `update_values` of the Sheets connector) and lists here only what a refused write left.

## Notes for the successor

- **L-5 (owner, 2026-12-12): teammates may work up to 220k.** Spawn prompts say "checkpoint at 200k, never past 220k; `harness ctx` prints WARN and RECYCLE earlier, go by the number". The 180k watcher of the playbook (exit code 20) is now only a notice: on its wake-up look at the number and arm a second loop on the token count if the teammate goes on. One session can carry more than before, but only if it keeps the rule files out of its context: `c87-impl` used the Read and Edit tools on templates, tests and styles and went from 97k to 201k in 12 minutes. Put "edit through Bash or a subagent, never Read or Edit under `src/`, `tests/`, `translations/`, `templates/`, `assets/`" into every spawn prompt. Lanes are synced with L-5 only after their next `harness lane sync`: repeat it in spawn prompts until then.
- **«Mentor» (O-3 answered, D-011):** CTO-1 reports an `autoMode.allow` entry for `update_values` on tab Mentor, columns F and G, rows 16–72. Try the writes of § Mentor updates waiting once (T-n is sheet row 16 + n; read column A of those rows first to check the T numbers; the `T-n` of a requirement are in `docs/rpi-cycles.md` § Requirements). If the write is refused, do not route around it: leave the lines waiting and say so in the Owner inbox.

- Landed in W0 so far: #64 `url-move` (`0f24715`, 18:14, CI green) and #61 `du-tone` (`5be2bc6`, 18:45). Lane A is free: fill it with #58 `ci-harness-shape` (PR route) once the CI run of `5be2bc6` is green, then #62, #63. Tell #66's teammates: extend `NoOldPathLiteralTest` (exact literal only today; `admin-ui/src`, `tests/Load`, `Makefile`, `.github` unscanned).
- Headless Chrome works for page checks at exact 390 and 1440 px (#61 used it); the Chrome extension is not connected (O-4). Tell UI teammates to use headless Chrome and not to try the extension.

- A Bash `sed` on a file by path auto-loads the rule files too (c58-impl: `.github/workflows/deploy.yaml` loaded `module-shared.md`, 30k). `git diff` / `git show` or a subagent do not. Say so in spawn prompts.
- Landed under CTO-3: #60 `regions` (`99fabf1`, 20:41, CI green) and #87 `logo` (`ed3db92`, 20:55). The CI run of `ed3db92` is green (21:12) and lane B holds #63. To read a landing's verdict use `gh run list --workflow ci.yaml --branch main --event push` (`harness status` may show another workflow's run in its `ci` line). The clock times CTO-3 wrote on the board before 20:30 were estimates, up to 25 minutes late.
- From the review of #60, for spawn prompts: the first cycle that reads a venue's primary region (#66 or #69) is told "`VenueRegionsData::from()` sets the primary only when it is locked; after staff state a See / Gegend the old primary stays until the next recomputation". #59 repairs `RegionsStory.php` (uses `TermGroup::Building`) and `ImportVenueContentHandler` at its rebase (c59-impl-3 was told). The suite's assertion total varies by thousands between runs of one tree (74,500 and 70,898 for #60); nobody knows which tests vary, and a fall in assertions is no finding by itself. D-014.
- #58 `ci-harness-shape` landed 20:21 by PR 14 (`125a118`, squash; its three checks green). Lane A is free. The remote branch `ci-harness-shape` still exists (merged; deleting it is not in § Git). Harness-only pushes should start no CI run from now on: a landing's run is then the newest run on `main`. Before a deploy from a harness-only head: `docs/operations.md` § CI on harness-only commits.
- Pace: a pane teammate starts near 98k. Under L-5 it has about 100k of room if it keeps rule files out of its context (edits through Bash or subagents). Name the stopping point in every spawn prompt all the same.
- Teammates send an idle notification after every subagent hand-back, and each costs the CTO 1 to 2k even with a one-line answer. CTO-2 went from 104k to 240k in two and a half hours on about 70 of them, 14 teammate sessions and 3 watchdog ticks an hour. Answer in one short line; a successor every two to three hours is normal here.
- A token-count watcher (the playbook's exit-20 loop fires at 180k, too early under L-5): `until n=$(harness ctx <name> 2>/dev/null \| tail -1 \| grep -oE '[0-9]+\.[0-9]k' \| head -1 \| tr -d k); [ -n "$n" ] && [ "${n%.*}" -ge 200 ]; do sleep 60; done` (without the backslashes before the pipes). `TaskStop` it when the teammate's report is accepted.
- A review session that finds the review Complete near its limit hands the landing to a `-review-2` session (worked twice today, about 5k of work each).
- Loading tool schemas with ToolSearch costs about 15k for nine tools: load `SendMessage`, `TaskStop`, `CronCreate`, `CronDelete` and nothing else.
- Never run `claude logs` unfiltered, and never `sleep` in front of another command in one Bash call (the harness blocks it).
- CTO-4's context went from 88k to 160k in its first 15 minutes: the plan to the end of Settled decisions (25k), `DECISIONS.md`, `STATE.md`, the playbook, and tool schemas (the Sheets pair alone is small; ToolSearch results arrive with long connector lists). Then about 1.5k per idle notification. **Start every phase as a background session** (`( cd <lane> && claude --bg --name <name> --settings '{"teammateMode":"in-process"}' "<prompt>" )` with the line "You run as a background session; your report file is the channel (.rpi-tracking/reports/<name>.md). You are already in the worktree."): no idle notifications, and the session outlives a handover. A background `until` loop runs longer than the 10-minute Bash timeout (checked: 30 minutes). Loop for a report file and tokens: `F=<report file>; until [ -f $F ]; do n=$(harness ctx <name> \| tail -1 \| grep -oE '[0-9]+\.[0-9]k' \| head -1 \| tr -d k); [ -n "$n" ] && [ "${n%.*}" -ge 205 ] && break; sleep 30; done` (without the backslashes).
- A rule file also loads when a session opens a file under `config/` or `docs/operations.md` (c63-impl, 35k): both are in the spawn-prompt list now. A lane cannot read another lane's worktree (isolation refused `c65-research`): a cycle that needs a not-yet-landed cycle's code carries the item forward. Get the time from `date`, never by estimate.
- From #62's review, for the owner's `docs/product.md`: the inquiry form asks for a budget per guest; the venue mail's subject no longer says "offen". Pending for a human: opening the native budget list with the keyboard in a real browser.
- `c59-plan` and `c60-plan` did not read all Settled decisions. Reviews of #59 and #60 check the plan against S5, S18, S19 and S20 before the code.
- The research of #60 took 21 reading decisions on the rule texts of «Seitenstruktur» (W1–W21 in its research artifact; D-004, D-007). The owner has not seen them: put the list into the outcome file of #60.
- Demo on Wednesday 2026-12-16. Cut line and what must never be cut: `docs/rpi-cycles.md` § Overview.
- **L-6 (owner, 2026-12-13 00:05): new sessions run on Opus 5.5.** Add `--model claude-opus-5-5` to every `claude --bg` spawn line. `harness successor` takes no model: before it, the handing-over CTO makes sure `.claude/settings.local.json` in the main checkout holds `{"model": "claude-opus-5-5"}` (git-ignored; it also sets the model of the owner's own sessions started in the main checkout). After starting, a CTO checks its own model once and says so in the log if it is not Opus 5.5. Sessions started before 00:05 (`c65-impl`, `c66-impl`, `c67-review`) stay on Fable 5.2.

- CTO-6: `content/` is git-ignored, so a lane has none; for a content cycle clone it into the lane with `cp -Rc` (APFS, no extra space) and copy the result back to the main checkout yourself (D-022). The «Mentor» writes work (`get_values` / `update_values`, 2026-12-13). A review that ends Needs Rework on wording only is fixed by a short `-impl-2` and re-checked by a `-review-2` (#82, about 10 minutes).

- CTO-7: a lane sync that stops on a conflict in a `.claude/rules/*.md` file costs the resolving teammate about 100k (`c84-impl-3`: 85k → 199k in 7 minutes). Tell it to resolve such a conflict through `git show :2:<path>` / `:3:` and python, never by opening the file. Lane syncs before a phase are run by the CTO; if one stops mid-rebase, the next teammate resolves it (prompt line).

- CTO-8: Redirect-Map row 15 (`/partner` → `/`) contradicts R-51 (#84 built `/partner`): whoever builds or imports redirects skips it. «Mentor» writes this run: T-47 erledigt, T-34 in Arbeit (#84), T-19 erledigt (#72). A plan session can finish in 3 minutes; that is not a sign of a bad plan. A `make down` inside a combined command was refused by auto mode once (c71-impl-3); the next session in that lane stops the stack.

## CTO log

One line per CTO, in exactly this form, because a predecessor waits for the first three words of its successor's line:

`CTO-<n> active since <date time> · handed over <time> at <tokens> · landed <cycles>`

CTO-1 active since 2026-12-12 15:42 · handed over 17:05 at 240k · landed none (W0 in progress: #59 phase 1 of 7, #60 plan checked, #61 phases 1–2, #64 phases 1–2)
CTO-2 active since 2026-12-12 17:06 · handed over 19:52 at 240k · landed #64 `url-move`, #61 `du-tone` (W0 in progress: #60 implement done and waiting for review, #59 phases 1–4 of 7, #87 implement half done)
CTO-3 active since 2026-12-12 19:49 · handed over 22:18 at 245k · landed #58 `ci-harness-shape`, #60 `regions`, #87 `logo` (in flight: #59 review landing and #67 implement session 2 as background sessions; #62 implemented and waiting for review; #63 research not started)
CTO-4 active since 2026-12-12 22:18 · handed over 23:35 at 215k · landed #59 `venue-kinds`, #62 `inquiry-budget` (in flight, all as background sessions: #63 review, #65 implement session 1, #66 plan, #67 implement session 2)
CTO-5 active since 2026-12-12 23:30 · handed over 00:04 at 172k on the owner's word (L-6) · landed #63 `first-request-errors` (in flight, all as background sessions: #65 implement session 1, #66 implement segment 1, #67 review landing; lane B free for #69)
CTO-6 active since 2026-12-13 00:05 · model Opus 5.5 (checked) · handed over 02:47 at 214k · landed #67 `price-page`, #68 `venue-classification`, #69 `detail-head` (in flight, all as background sessions: #65 implement session 1, #66 implement segment 3, #82 re-review and landing, #84 research)
CTO-7 active since 2026-12-13 02:47 · model Opus 5.5 (checked) · handed over 05:58 at 215k · landed #82 `missing-venues` (`61095fc`, 03:21), #66 `landing-pages` (`2597699`, 04:18), #65 `packages` (`6632014`, 05:38) (in flight, all as background sessions: #70 implement 1, #71 research, #72 implement 2, #84 implement 3)
CTO-8 active since 2026-12-13 05:55 · model Opus 5.5 (checked) · handed over 08:04 at 200k · landed #84 `badge-partner` (`a64c5f6`, 07:05), #72 `home-search` (`fa8d66c`, 07:39) (in flight, all as background sessions: #70 implement 2, #71 re-review, #73 plan, #74 implement 1)
CTO-9 active since 2026-12-13 08:02 · model Opus 5.5 (checked)
