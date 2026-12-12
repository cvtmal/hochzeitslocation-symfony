# Harness state

The CTO's memory. Edited only by the active CTO, with small edits. A successor resumes from this file alone.

## Now

- **CTO generation:** 2
- **Phase of the project:** building the v2 plan (#58–#87); demo on Wednesday 2026-12-16
- **Wave in progress:** W0 (nothing landed; four lanes hold work in progress)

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
| #59 `venue-kinds` | implement, session 2 (Phase 3; Phase 2 done, wip `ea87e69`) | `c59-impl-2` | C · 8003 | 12-12 17:12 | critical path. Phase 1 of 7 done and green (wip `61e06da`: `VenueKind`, migration M1, labels, `forest` icon; cs-fix, lint, test all 0). Resume at Phase 2 step 2.1 from the handoff in `.rpi-tracking/changes/2026-12-12/venue-kinds-changes.md`; handoffs after Phase 2 and Phase 4. Step 4.3 dropped (D-008): old slugs answer 404, also in step 7.2. The plan's author did not read all Settled decisions: the review checks the plan against S5, S18, S19. Stack is down (`make up`, ports 8003 / 5435 / 8028) |
| #60 `regions` | implement, session 3 (segment 3, Phases 8–10; will stop after Phase 9, then `c60-impl-4` does Phase 10 and the outcome file) | `c60-impl-3` | D · 8004 | 12-12 18:33 | critical path. Segment 2 (Phases 5–7) done and green (full `make test` 0: 6079 PHPUnit); lane synced onto #64 at 18:32. Ruling: the `use` line in `ImportVenueContentHandler` stays. For the review: 46 tests more but 344 assertions fewer than segment 1's gate, unexplained; `--fill`'s failure exit has no test. Segment 1 (Phases 1–4) done and green (wip up to `cc436b1`, migration `Version20261212171808`, full `make test` 0: 6033 PHPUnit); handoff note with the D-009 rulings at the top of `.rpi-tracking/changes/2026-12-12/regions-changes.md`; segment 3 (Phases 8–10, outcome file) is `c60-impl-3`. For the review: `SOURCE.md` wording against sweep § P5 was read by nobody, licences of BFS and OSM data not researched; single-file test results are subagent reports. Plan checked by c60-plan-2: FACTS met after corrections (10 phases, 61 steps, one segment per session: Phases 1–4, 5–7, 8–10). CTO rulings for the spawn prompt of every #60 implement session (D-009): `VenueCard.php` gets a case, three match arms and imports; `bin/deploy` gets the recompute call (ShellCheck, `make deploy-test`); add one `must` line for the new deploy command to `tests/Deploy/release-check.sh` and run `make release-check` in step 10.2 (not in the plan yet); lines 195 and 231 of `docs/operations.md` may be corrected to name the new command. Step 6.3 adds one line to `ImportVenueContentHandler` (#59's hotspot): the later lander rebases. The outcome file lists W1–W21 and says that `CreateVenueHandler` dispatches `AssignVenueRegions` without a test |
| #87 `logo` | implement, waiting for session 2 | — (next: `c87-impl-2`) | B · 8002 | 12-12 19:12 | `c87-impl` stopped at 207k after Step 4.1 (wip `d0d9ba1` before the sync; 47 tests of 4 classes green; rule files auto-loaded on its edits). Resume at Step 4.2 (`.claude/rules/module-shared.md` lines 73 and 92, "Built in #87"), then Phase 5 in full: cs-fix, lint, full test, perf-check, `RELEASE_REF=WORKTREE make release-check`, ShellCheck, page check in headless Chrome (header at 390 / 1440 px, the 48 px `/konto` logo), Mailpit, Lighthouse, outcome file. Handoff: `.rpi-tracking/changes/2026-12-12/logo-changes.md`. D-012 as corrected: logo on the `/konto` auth pages only (class `auth__logo`), back-office login and sidebars keep the text wordmark. Stack is down, init is done (`make up`, ports 8002 / 5434 / 8027). Edits through Bash or a subagent only (L-5) |

## Next actions

CTO-2 started the four sessions of step 1 at 17:12 (all lanes synced at the CTO-2 commit, watchers and a 20-minute watchdog armed). Nothing has landed yet. Every lane has work-in-progress commits on its own branch and a handoff note; the board above says where each resumes.

1. Start the four next sessions, one per lane, from the board: `c59-impl-2` (Phase 2), `c60-impl` (segment 1, after reading the row's note on the plan check), `c61-impl-3` (Step 3.1 second half), `c64-impl-2` (Phase 3). Arm a 180k watcher for each and a watchdog cron (every 10 or 20 minutes; each tick costs the CTO about 2.5k).
2. Spawn prompt lines that every teammate gets until the owner has trimmed the profile (O-1): the session starts near 100k; local rules L-3 and L-4 (`docs/harness/INCIDENTS.md`); "Save context: send command output to a file and read only the exit code and the failing lines"; delegate every step to a subagent. Lanes `du-tone`, `url-move`, `venue-kinds` and `regions` were last synced at `54b4586`, before L-4 existed: sync each between two phases.
3. Each lane's stack is down: the teammate runs `make up` with the lane's ports. One full `make test` takes about 15 minutes.
4. Reviews: one fresh session per cycle; with 50k of working room a review needs subagents per plan phase and probably a `-review-2` session for the landing (the CTO playbook §5). Commit and push harness files before a review lands (`land` exits 8 on a dirty main checkout).
5. W0 order for freed lanes: #87 `logo`, #58 `ci-harness-shape` (PR route, it changes the CI workflow), #62 `inquiry-budget`, #63 `first-request-errors`.
6. «Mentor»: writing was refused by auto mode (O-3). Do not write to the workbook; add a line under § Mentor updates waiting when a cycle starts and when it lands. T-n is sheet row 16 + n, column F Status, G Bemerkung.
7. At the end of W0: `chore(harness): state after W0`, push, then W1 (#65, #66 first). #68's teammates are told that #59's command is `ChangeVenueTerms`; #66's that it writes every redirect of old landing URLs (D-008) and extends `NoOldPathLiteralTest`.

## Mentor updates waiting

For the owner to enter in «Mentor» (O-3). The `T-n` of a requirement are in `docs/rpi-cycles.md` § Requirements.

- 2026-12-12 "in Arbeit": the tasks of R-1 to R-6, R-20, R-26 (#59, #60), R-32 (#61), R-19, R-21, R-22 (#64).
- 2026-12-12 #64 `url-move` landed (`0f24715`): the tasks of R-22 "erledigt"; R-19 and R-21 stay "in Arbeit" (#66, #80, #81 also cover them).
- 2026-12-12 #61 `du-tone` landed (`5be2bc6`): the tasks of R-32 "erledigt". #87 `logo` started: the tasks of R-52 "in Arbeit".

## Notes for the successor

- **L-5 (owner, 2026-12-12): teammates may work up to 220k.** Spawn prompts say "checkpoint at 200k, never past 220k; `harness ctx` prints WARN and RECYCLE earlier, go by the number". The 180k watcher of the playbook (exit code 20) is now only a notice: on its wake-up look at the number and arm a second loop on the token count if the teammate goes on. One session can carry more than before, but only if it keeps the rule files out of its context: `c87-impl` used the Read and Edit tools on templates, tests and styles and went from 97k to 201k in 12 minutes. Put "edit through Bash or a subagent, never Read or Edit under `src/`, `tests/`, `translations/`, `templates/`, `assets/`" into every spawn prompt. Lanes are synced with L-5 only after their next `harness lane sync`: repeat it in spawn prompts until then.
- **«Mentor» (O-3 answered, D-011):** CTO-1 reports an `autoMode.allow` entry for `update_values` on tab Mentor, columns F and G, rows 16–72. Try the writes of § Mentor updates waiting once (T-n is sheet row 16 + n; read column A of those rows first to check the T numbers; the `T-n` of a requirement are in `docs/rpi-cycles.md` § Requirements). If the write is refused, do not route around it: leave the lines waiting and say so in the Owner inbox.

- Landed in W0 so far: #64 `url-move` (`0f24715`, 18:14, CI green) and #61 `du-tone` (`5be2bc6`, 18:45). Lane A is free: fill it with #58 `ci-harness-shape` (PR route) once the CI run of `5be2bc6` is green, then #62, #63. Tell #66's teammates: extend `NoOldPathLiteralTest` (exact literal only today; `admin-ui/src`, `tests/Load`, `Makefile`, `.github` unscanned).
- Headless Chrome works for page checks at exact 390 and 1440 px (#61 used it); the Chrome extension is not connected (O-4). Tell UI teammates to use headless Chrome and not to try the extension.

- The pace problem is the baseline, not the cycles: a pane teammate starts near 98k, so it has about 50k before 150k. Sessions lasted 5 to 20 minutes each. Split every phase into small sessions on purpose and name the stopping point in the spawn prompt. The owner got one push notification about O-1; if the profile is trimmed, measure the baseline again and relax L-4.
- Teammates send an idle notification after every subagent hand-back. Answer them with one line or not at all; they cost the CTO about 1k each. CTO-1 went from 88k to 235k in 75 minutes, about a third of it on these and on watchdog ticks.
- Loading tool schemas with ToolSearch costs about 15k for nine tools: load `SendMessage`, `TaskStop`, `CronCreate`, `CronDelete` and nothing else.
- Never run `claude logs` unfiltered, and never `sleep` in front of another command in one Bash call (the harness blocks it).
- `c59-plan` and `c60-plan` did not read all Settled decisions. Reviews of #59 and #60 check the plan against S5, S18, S19 and S20 before the code.
- The research of #60 took 21 reading decisions on the rule texts of «Seitenstruktur» (W1–W21 in its research artifact; D-004, D-007). The owner has not seen them: put the list into the outcome file of #60.
- Demo on Wednesday 2026-12-16. Cut line and what must never be cut: `docs/rpi-cycles.md` § Overview.

## CTO log

One line per CTO, in exactly this form, because a predecessor waits for the first three words of its successor's line:

`CTO-<n> active since <date time> · handed over <time> at <tokens> · landed <cycles>`

CTO-1 active since 2026-12-12 15:42 · handed over 17:05 at 240k · landed none (W0 in progress: #59 phase 1 of 7, #60 plan checked, #61 phases 1–2, #64 phases 1–2)
CTO-2 active since 2026-12-12 17:06
