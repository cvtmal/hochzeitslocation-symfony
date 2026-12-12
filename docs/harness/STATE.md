# Harness state

The CTO's memory. Edited only by the active CTO, with small edits. A successor resumes from this file alone.

## Now

- **CTO generation:** 3
- **Phase of the project:** building the v2 plan (#58–#87); demo on Wednesday 2026-12-16
- **Wave in progress:** W0 (landed: #64, #61; in flight: #59, #60, #87, #58; not started: #62, #63)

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
| #59 `venue-kinds` | implement, session 3 running | `c59-impl-3` (19:56; first finishes the lane sync, stopped on a conflict in `translations/cms+intl-icu.de.yaml`) | C · 8003 | 12-12 19:56 | critical path. Phases 1–4 of 7 done and green on the lane's tree (wip `ea87e69`, `f7d0327`, `94331ce`; full `make test` 0: 6010 PHPUnit, 478 Vitest). Resume at Phase 5 step 5.1 from the last section of `.rpi-tracking/changes/2026-12-12/venue-kinds-changes.md`, then Phases 6 and 7 (page checks in headless Chrome, perf-check, validate-html, outcome file; step 6.5 corrects `.claude/rules/module-{search,venues,seo}.md`). **First: the lane is still at `07b4798`, before #64 and #61.** Run `harness lane sync venue-kinds` before the spawn; if it stops on a conflict (`translations/*` is likely), the session resolves it first: keep #59's lines and apply "du" to them (hotspot table). After the sync #61's guard tests demand "du": the two new landing intros of #59 are in "Sie" and must be reworded, and 11 of the 13 kind pages still carry the old code's heading (`/hochzeitssaal` is headed «Hochzeit in der Eventhalle», `/weingut` «Hochzeit in Brauerei oder Weingut»): give each kind a heading from its S18 label, in "du" where it addresses the reader. Venue links are `/location/{slug}` now (#64). D-008: step 4.3 dropped, old slugs answer 404 (tested). A venue without a Haupt-Art cannot save the card "Merkmale" (422) until migration M2 (step 6.1) fills `main_kind`. For the review: check the plan against S5, S18, S19 first; assertions fell from 72,644 to 67,211 with more tests (landing tests loop over 13 kinds instead of 39 codes): look at `LandingTitleTest` and `LandingCatalogueTest`. Stack is down (`make up`, ports 8003 / 5435 / 8028) |
| #60 `regions` | review running | `c60-review` (19:56) | D · 8004 | 12-12 19:56 | critical path. All 10 phases done by `c60-impl`, `-2`, `-3`; every gate green in the lane (cs-fix, lint, test 6135 PHPUnit / 478 Vitest, perf-check, ShellCheck, `dash -n`, deploy-test, release-check); outcome file `docs/outcomes/60-regions.md` (73 lines, lists W1–W21). Lane synced onto #64 at 18:32, not onto #61: `land` rebases. Stack down (`make up`, ports 8004 / 5436 / 8029; the lane database is seeded). **For the review:** check the plan against S5, S18, S19, S20 first (the plan's author did not read all Settled decisions; D-004 departs from S20's wording on purpose); a regions card save purges the venue page against the plan's "no purge" (rule files and outcome say what the code does: decide whether S10 wants it, it probably does); 46 tests more but 344 assertions fewer between the gates of segments 1 and 2, unexplained; `SOURCE.md` wording and the runbook section `### Regions (#60)` were read by nobody; `CreateVenueHandler`'s dispatch and `--fill`'s failure exit have no test; `ImportVenueContentHandler` got two lines (dispatch and `use`, accepted). Page check in headless Chrome only (O-4). Finding D1 (after a 422 the editor shows the page top, at 390 px the message is far below; shared by all editor cards) is minor and carried forward, no fix lane (CTO-2). #59 touches `ImportVenueContentHandler` too: the later lander rebases |
| #87 `logo` | implement, session 2 running | `c87-impl-2` (19:56) | B · 8002 | 12-12 19:56 | `c87-impl` stopped at 207k after Step 4.1 (wip `d0d9ba1` before the sync; 47 tests of 4 classes green; rule files auto-loaded on its edits). Resume at Step 4.2 (`.claude/rules/module-shared.md` lines 73 and 92, "Built in #87"), then Phase 5 in full: cs-fix, lint, full test, perf-check, `RELEASE_REF=WORKTREE make release-check`, ShellCheck, page check in headless Chrome (header at 390 / 1440 px, the 48 px `/konto` logo), Mailpit, Lighthouse, outcome file. Handoff: `.rpi-tracking/changes/2026-12-12/logo-changes.md`. D-012 as corrected: logo on the `/konto` auth pages only (class `auth__logo`), back-office login and sidebars keep the text wordmark. Stack is down, init is done (`make up`, ports 8002 / 5434 / 8027). Edits through Bash or a subagent only (L-5) |
| #58 `ci-harness-shape` | review Complete 20:27 (0 critical, 0 major, 1 minor); **PR #14 open**, lane synced and pushed as branch `ci-harness-shape`, a background `gh pr checks 14 --watch` runs. Next, CTO: when green `gh pr merge 14 --squash --subject "ci-harness-shape: …"`, `git pull --ff-only`, `harness lane close ci-harness-shape --force`, row ✅, then `gh workflow run ci.yaml --ref main` and check that a harness-only push starts no run | — | A · 8001 | 12-12 19:58 | starts at Plan; PR route (the CTO playbook §6): review prompt gets "PR route: do not run land". No `make init` done in the lane; the cycle needs only `make workflow-lint` |

## Next actions

**CTO-3, 19:58:** items 1 and 2 are done: four teammates run (board), token watchers armed, watchdog cron at :07, :27, :47. Continue from item 3.

CTO-2 handed over in W0 with no teammate running. Landed: #64 `url-move`, #61 `du-tone`. Lanes: A free, B `logo` (#87), C `venue-kinds` (#59), D `regions` (#60). The board above says where each resumes.

1. Start three sessions from the board: `c60-review` (lane D; critical path, give it the row's "For the review" list), `c59-impl-3` (lane C, from the row), `c87-impl-2` (lane B, Step 4.2 then Phase 5). Arm a watcher on the token count for each (200k, see L-5 and the Notes) and a watchdog cron every 20 minutes.
2. Lane A: the CI run of `5be2bc6` is green, so open it for #58 `ci-harness-shape` (`harness lane open ci-harness-shape --no-install`; starts at Plan; PR route, because it changes the CI workflow: the CTO playbook §6, spawn-prompt line "PR route: do not run land"). Then #62 `inquiry-budget`, #63 `first-request-errors` in freed lanes.
3. Every spawn prompt carries: L-5 (checkpoint at 200k, never past 220k, go by the number); L-3; "never use Read or Edit under `src/`, `tests/`, `translations/`, `templates/`, `assets/`: edit through Bash or a subagent"; "Save context: send command output to a file and read only the exit code and the failing lines"; headless Chrome for page checks, not the extension (O-4). Lanes C and D do not have L-5 in their `INCIDENTS.md` until their next sync; lane B has it.
4. Before a review lands: commit and push the harness files (`land` exits 8 on a dirty main checkout) and do not edit tracked files in the main checkout while `land` runs. After a landing: `git pull --ff-only`, `harness lane close <slug>`, overview row ✅ Done, a line under § Mentor updates waiting, and refill the lane once the CI run that contains the landed commit is green (`gh run list --branch main --limit 6`; runs are not cancelled by later pushes).
5. #59 and #60 both touch `ImportVenueContentHandler`: the later lander rebases and keeps both changes. After both have landed W1 can start: #65 `packages` and #66 `landing-pages` first, then #69, #67, #68. #68's teammates are told that #59's command is `ChangeVenueTerms`; #66's that it writes every redirect of old landing URLs (D-008) and extends `NoOldPathLiteralTest` (exact literal only today; `admin-ui/src`, `tests/Load`, `Makefile`, `.github` unscanned).
6. «Mentor»: done by CTO-3 at 20:05; at each landing enter the status (§ Mentor updates waiting says how).
7. At the end of W0: `chore(harness): state after W0`, push.

## Mentor updates waiting

For the owner to enter in «Mentor» (O-3). The `T-n` of a requirement are in `docs/rpi-cycles.md` § Requirements.

- Nothing waits. 2026-12-12 20:05, CTO-3: the write works (O-3). Entered: T-1 to T-5, T-11, T-15, T-22 "in Arbeit"; T-10 and T-12 "in Arbeit" with a dated remark in G (part #64 landed); T-13 and T-20 "erledigt". T-n is sheet row 16 + n (checked against column A). R-52 (#87) has no task. From now on the CTO enters the status at each start and landing (load only `get_values` and `update_values` of the Sheets connector) and lists here only what a refused write left.

## Notes for the successor

- **L-5 (owner, 2026-12-12): teammates may work up to 220k.** Spawn prompts say "checkpoint at 200k, never past 220k; `harness ctx` prints WARN and RECYCLE earlier, go by the number". The 180k watcher of the playbook (exit code 20) is now only a notice: on its wake-up look at the number and arm a second loop on the token count if the teammate goes on. One session can carry more than before, but only if it keeps the rule files out of its context: `c87-impl` used the Read and Edit tools on templates, tests and styles and went from 97k to 201k in 12 minutes. Put "edit through Bash or a subagent, never Read or Edit under `src/`, `tests/`, `translations/`, `templates/`, `assets/`" into every spawn prompt. Lanes are synced with L-5 only after their next `harness lane sync`: repeat it in spawn prompts until then.
- **«Mentor» (O-3 answered, D-011):** CTO-1 reports an `autoMode.allow` entry for `update_values` on tab Mentor, columns F and G, rows 16–72. Try the writes of § Mentor updates waiting once (T-n is sheet row 16 + n; read column A of those rows first to check the T numbers; the `T-n` of a requirement are in `docs/rpi-cycles.md` § Requirements). If the write is refused, do not route around it: leave the lines waiting and say so in the Owner inbox.

- Landed in W0 so far: #64 `url-move` (`0f24715`, 18:14, CI green) and #61 `du-tone` (`5be2bc6`, 18:45). Lane A is free: fill it with #58 `ci-harness-shape` (PR route) once the CI run of `5be2bc6` is green, then #62, #63. Tell #66's teammates: extend `NoOldPathLiteralTest` (exact literal only today; `admin-ui/src`, `tests/Load`, `Makefile`, `.github` unscanned).
- Headless Chrome works for page checks at exact 390 and 1440 px (#61 used it); the Chrome extension is not connected (O-4). Tell UI teammates to use headless Chrome and not to try the extension.

- A Bash `sed` on a file by path auto-loads the rule files too (c58-impl: `.github/workflows/deploy.yaml` loaded `module-shared.md`, 30k). `git diff` / `git show` or a subagent do not. Say so in spawn prompts.
- Pace: a pane teammate starts near 98k. Under L-5 it has about 100k of room if it keeps rule files out of its context (edits through Bash or subagents). Name the stopping point in every spawn prompt all the same.
- Teammates send an idle notification after every subagent hand-back, and each costs the CTO 1 to 2k even with a one-line answer. CTO-2 went from 104k to 240k in two and a half hours on about 70 of them, 14 teammate sessions and 3 watchdog ticks an hour. Answer in one short line; a successor every two to three hours is normal here.
- A token-count watcher (the playbook's exit-20 loop fires at 180k, too early under L-5): `until n=$(harness ctx <name> 2>/dev/null \| tail -1 \| grep -oE '[0-9]+\.[0-9]k' \| head -1 \| tr -d k); [ -n "$n" ] && [ "${n%.*}" -ge 200 ]; do sleep 60; done` (without the backslashes before the pipes). `TaskStop` it when the teammate's report is accepted.
- A review session that finds the review Complete near its limit hands the landing to a `-review-2` session (worked twice today, about 5k of work each).
- Loading tool schemas with ToolSearch costs about 15k for nine tools: load `SendMessage`, `TaskStop`, `CronCreate`, `CronDelete` and nothing else.
- Never run `claude logs` unfiltered, and never `sleep` in front of another command in one Bash call (the harness blocks it).
- `c59-plan` and `c60-plan` did not read all Settled decisions. Reviews of #59 and #60 check the plan against S5, S18, S19 and S20 before the code.
- The research of #60 took 21 reading decisions on the rule texts of «Seitenstruktur» (W1–W21 in its research artifact; D-004, D-007). The owner has not seen them: put the list into the outcome file of #60.
- Demo on Wednesday 2026-12-16. Cut line and what must never be cut: `docs/rpi-cycles.md` § Overview.

## CTO log

One line per CTO, in exactly this form, because a predecessor waits for the first three words of its successor's line:

`CTO-<n> active since <date time> · handed over <time> at <tokens> · landed <cycles>`

CTO-1 active since 2026-12-12 15:42 · handed over 17:05 at 240k · landed none (W0 in progress: #59 phase 1 of 7, #60 plan checked, #61 phases 1–2, #64 phases 1–2)
CTO-2 active since 2026-12-12 17:06 · handed over 19:52 at 240k · landed #64 `url-move`, #61 `du-tone` (W0 in progress: #60 implement done and waiting for review, #59 phases 1–4 of 7, #87 implement half done)
CTO-3 active since 2026-12-12 19:49 ·
