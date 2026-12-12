# Harness state

The CTO's memory. Edited only by the active CTO, with small edits. A successor resumes from this file alone.

## Now

- **CTO generation:** 4
- **Phase of the project:** building the v2 plan (#58–#87); demo on Wednesday 2026-12-16
- **Wave in progress:** W0 (landed: #64, #61, #58, #60, #87; in flight: #59, #62, #63, and #67 of W1; every W0 cycle is started)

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
| #59 `venue-kinds` | review running **as a background session** (implement done 21:44 by `c59-impl-3`: lane head `13647cf`, rebased onto #60, all gates green, 6217 tests; outcome `docs/outcomes/59-venue-kinds.md`) | `c59-review` (21:46; `claude --bg`, id `df222e5a`; it outlives CTO-3 and lands with `harness land` if Complete. Report file: `.claude/worktrees/venue-kinds/.rpi-tracking/reports/c59-review.md`) | C · 8003 | 12-12 21:46 | critical path. It retries `land` three times if the main checkout is dirty (exit 8): **keep the main checkout clean and push no harness commit while it lands** (`harness ctx c59-review`; `git log origin/main -1` shows the landing). After the landing: `git pull --ff-only`, `harness lane close venue-kinds`, row ✅, «Mentor» T-1 "erledigt" (R-1 is #59 only), T-2 and T-3 remarks (R-2 also #68; R-3 is #59 and #60, so T-3 "erledigt"), then W1: #65 and #66. Open from the implement report: production's pre-counts for M2 `Version20261212204830` are unknown until the owner runs the runbook query "Venue kinds (#59)" (Owner inbox O-5); between the migrations and the rsync of a deploy the old code may answer 500 on pages that read terms; `docs/operations.md` lines 192 and 252 name only #55 and #56 as non-additive migrations; four minor page findings unfixed (home tile labels «Burg & Schloss» / «Eventhalle & Saal» among them) |
| #62 `inquiry-budget` | implement DONE, waiting for review | — (next: `c62-review`) | A · 8001 | 12-12 22:15 | `c62-impl` done 22:15: all 22 steps, cs-fix, lint, test, perf-check green; branch at `df8cc84` (5 wip commits on `dd0aded`, not pushed); outcome `docs/outcomes/62-inquiry-budget.md`; Done-when checked by hand (two inquiries, Mailpit, CRM pane, 390 / 1440 px, Lighthouse, validate-html). Stack is down: the review exports 8001 / 5433 / 8026 and runs `make up`. The lane is not rebased onto #60, #87 (and soon #59): `land` does it; a mechanical conflict in `translations/crm+intl-icu.de.yaml` is possible. "noch offen" counts as a given budget. Carried to #65: the test that no package hides phone, date or budget (S19). After the landing: «Mentor» T-48 "erledigt" (sheet row 64) |
| #67 `price-page` | implement, session 2 of 2 running **as a background session** (session 1 `c67-impl-b` done 22:05: Phases 0–3, lane head `9c8c251`, gates green, 6169 tests; its report `.rpi-tracking/reports/c67-impl-b.md` was read by CTO-3 only to line 5: read its Decisions and Risks) | `c67-impl-2` (22:13; `claude --bg`, the id is in `claude agents --json`; it outlives CTO-3. Report file: `.claude/worktrees/price-page/.rpi-tracking/reports/c67-impl-2.md`. Next: `c67-review`) | D · 8004 | 12-12 20:58 | W1 cycle that depends on nothing and is never cut; owns `templates/base.html.twig` and `templates/layout/*` in W1. Accepted: routes `portal_offer` / `portal_offer_request`; "Eintrag übernehmen" links to `portal_claims_search` (login); own enum `RequestedPackage` (no `Package` before #65: #65 is told to fold it in); staff mail first, the event only when the mail went out; ten Markdown text blocks. Gates include `make admin-build`, `admin-lint`, `admin-test`. Carried: `/fuer-locations` is not in the sitemap, `PagesSitemap` is #66's: tell #66's teammates to add it. No stack in the lane yet (ports 8004 / 5436 / 8029). T-0 "in Arbeit" |
| #63 `first-request-errors` | research NOT started | — (next: `c63-research-2`) | B · 8002 | 12-12 21:13 | `c63-research` was spawned at 21:13 and never came alive: no row in `harness ctx`, no file in the lane, no answer to a message after 21 minutes; stopped with `TaskStop` at 21:35. Cause unknown (the spawn call reported success). The lane is fresh and clean, no stack. T-50 is already "in Arbeit" |

## Next actions

**First, before any edit:** `harness land` of #59 was running when CTO-3 stopped (22:16, `pgrep -fl 'harness land'`), so CTO-3's last commits on `main` are **local only, not pushed**. Your own line in the CTO log makes the main checkout dirty: write it, commit it at once (a dirty checkout makes `land` exit 8 if it restarts), and push only when `git log origin/main -1` shows #59's commit or no `harness land` runs: `git pull --rebase`, then `git push origin HEAD:main`.

CTO-3 handed over in W0 / W1. Landed under CTO-3: #58 `ci-harness-shape` (PR 14), #60 `regions`, #87 `logo`. Two **background sessions** outlive CTO-3 and are not team members: `c59-review` (lane C) and `c67-impl-2` (lane D). The board says where each lane stands.

1. Adopt the two background sessions: `harness ctx c59-review`, `harness ctx c67-impl-2`; read only their report files when they exist (paths on the board). They cannot message you: arm for each a background loop that ends when its report file exists, and a token watcher (200k). When a report is accepted: `claude stop <id>`, `claude rm <id>`.
2. Lane C, #59: while `c59-review` lands, keep the main checkout clean and push nothing. After the landing do what the board row says (pull, close the lane, ✅, «Mentor»), wait for the CI push run of the landed commit, then open W1: #65 `packages` (critical path) and #66 `landing-pages` in the two lanes that are free first. #65's teammates are told: fold #67's enum `RequestedPackage` into `Package` if #67 has landed. #66's: it writes every redirect of old landing URLs (D-008), extends `NoOldPathLiteralTest` (exact literal only today; `admin-ui/src`, `tests/Load`, `Makefile`, `.github` unscanned), adds `/fuer-locations` to the sitemap and `llms.txt` once #67 has landed, and gets the line on the primary region (Notes). Then #69, #68.
3. Lane D, #67: after `c67-impl-2`'s report (Phases 4–8, outcome file), start `c67-review`.
4. Lane A, #62: start `c62-review` (board). Lane B, #63: start `c63-research-2` (the first spawn never came alive, board).
5. Every spawn prompt carries: L-5 (checkpoint at 200k, never past 220k, go by the number); L-3; "never open files under `src/`, `tests/`, `translations/`, `templates/`, `assets/`, `admin-ui/`, `.claude/rules/`, `.github/` by path, neither with Read / Edit nor with `sed` or `cat`: `git diff` / `git show` or a subagent"; "Save context: send command output to a file and read only the exit code and the failing lines"; headless Chrome for page checks (O-4). **After every spawn check within five minutes that `harness ctx <name>` has a row** (c63-research had none).
6. Landing: commit and push the harness files before a review lands and do not edit tracked files in the main checkout while `land` runs. After it: `git pull --ff-only`, `harness lane close <slug>`, row ✅ Done, «Mentor» status, and refill the lane once the CI push run of the landed commit is green (`gh run list --workflow ci.yaml --branch main --event push --limit 3`). A harness-only push starts no CI run since #58.
7. At the end of W0 (after #59, #62, #63): `chore(harness): state after W0`, push.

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
- `c59-plan` and `c60-plan` did not read all Settled decisions. Reviews of #59 and #60 check the plan against S5, S18, S19 and S20 before the code.
- The research of #60 took 21 reading decisions on the rule texts of «Seitenstruktur» (W1–W21 in its research artifact; D-004, D-007). The owner has not seen them: put the list into the outcome file of #60.
- Demo on Wednesday 2026-12-16. Cut line and what must never be cut: `docs/rpi-cycles.md` § Overview.

## CTO log

One line per CTO, in exactly this form, because a predecessor waits for the first three words of its successor's line:

`CTO-<n> active since <date time> · handed over <time> at <tokens> · landed <cycles>`

CTO-1 active since 2026-12-12 15:42 · handed over 17:05 at 240k · landed none (W0 in progress: #59 phase 1 of 7, #60 plan checked, #61 phases 1–2, #64 phases 1–2)
CTO-2 active since 2026-12-12 17:06 · handed over 19:52 at 240k · landed #64 `url-move`, #61 `du-tone` (W0 in progress: #60 implement done and waiting for review, #59 phases 1–4 of 7, #87 implement half done)
CTO-3 active since 2026-12-12 19:49 · handed over 22:18 at 245k · landed #58 `ci-harness-shape`, #60 `regions`, #87 `logo` (in flight: #59 review landing and #67 implement session 2 as background sessions; #62 implemented and waiting for review; #63 research not started)
CTO-4 active since 2026-12-12 22:18 · handed over — at — · landed —
