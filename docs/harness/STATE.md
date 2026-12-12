# Harness state

The CTO's memory. Edited only by the active CTO, with small edits. A successor resumes from this file alone.

## Now

- **CTO generation:** 5
- **Phase of the project:** building the v2 plan (#58–#87); demo on Wednesday 2026-12-16
- **Wave in progress:** W0 is complete (#58–#64, #87 all landed; #63 `a5e2cb5` at 23:57). W1: #65 implement session 1, #66 implement segment 1 of 3, #67 review; next: #69 in lane B once the CI run of `a5e2cb5` is green, #68 in lane D after #67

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
| #65 `packages` | implement, session 1 of 2 running **as a background session** | `c65-impl` (23:12; `claude --bg`, id `3e69caa9`; it may outlive the CTO. Report file: `.claude/worktrees/packages/.rpi-tracking/reports/c65-impl.md`) | C · 8003 | 12-12 22:38 | critical path, size L. Research and plan accepted (D-016; plan: 11 phases, 59 steps, `.rpi-tracking/plans/2026-12-12/packages-plan.md`; the legacy tier fields stay mapped without behaviour until the one dropping migration at the end, because `SchemaInSyncTest` compares the whole mapping). Session 1 = Phases 1–6, handoff after Step 6.3; every phase end is a valid stop, so a third session may be needed. Lane synced to `7584620` (has #62). `RequestedPackage` of #67 goes under "Carried forward" unless #67 lands first. T-0 is "in Arbeit". Next: `c65-impl-2` (Phases 7–11, or from where the report says), then `c65-review` |
| #67 `price-page` | review running **as a background session** | `c67-review` (23:49; `claude --bg`, id `2ecf5b87`; it lands with `harness land` if Complete. Report file: `.claude/worktrees/price-page/.rpi-tracking/reports/c67-review.md`) | D · 8004 | 12-12 20:58 | implement done 23:47 by `c67-impl-2` (lane tip `e852bc1`, 6208 tests, all gates green, outcome `docs/outcomes/67-price-page.md`). Accepted beyond the plan: location capped at 150 and phone at 40 (`crm_companies`); the page sends `s-maxage=86400` like the legal pages (the review checks that a text-block save purges it). Carried: with no active staff user a request sends the mail but writes no CRM entry; the buttons do not preselect the package; Lighthouse only on the dev stack (95 / 100 / 100, SEO 69 from the dev noindex); `/fuer-locations` is not in the sitemap or `llms.txt` (segment 3 of #66); `docs/product.md` needs the page (owner). After the landing: «Mentor» T-0, lane D gets #68 `venue-classification` (starts at Plan); tell #65 that `RequestedPackage` folds into `Package` |
| #66 `landing-pages` | implement, segment 1 of 3 running **as a background session** | `c66-impl` (23:38; `claude --bg`, id `5a8b90a8`; it may outlive the CTO. Report file: `.claude/worktrees/landing-pages/.rpi-tracking/reports/c66-impl.md`) | A · 8001 | 12-12 22:59 | critical path, size L, never cut. Research (D-017) and plan accepted (D-018; `c66-plan` 23:35, 195k; plan `.rpi-tracking/plans/2026-12-12/landing-pages-plan.md`, 48 steps in 15 phases). Segments: 1 = Phases 1–4 (data and query, HANDOFF 1) · 2 = Phases 5–10 (pages and removal, about 60 test files by sed, the heavy one, HANDOFF 2) · 3 = Phases 11–15 (old URLs and proof). Risk R1: 250 of today's cards will most likely miss 60 KB; the expected path is a lean card partial of this cycle, which repeats the badge call that #65 changes in `_card` (tell `c65-impl-2` / `c65-review`). `c66-impl` runs `make init` in the lane (8001 / 5433 / 8026). Segment 3 is told: extend `NoOldPathLiteralTest`, and `/fuer-locations` into the sitemap and `llms.txt` if #67 has landed. Next: `c66-impl-2` (from Phase 5), `c66-impl-3` (from Phase 11), `c66-review` |

## Next actions

**First:** `c63-review` may be landing #63 when you start. Write your line in the CTO log and commit it at once (a dirty main checkout makes `land` exit 8); push with `git pull --rebase` first if `origin/main` moved.

CTO-4 handed over at 23:35 with all four lanes busy and **every teammate a background session** (none is a team member; none can message you; each writes its report to the file on its board row). Landed under CTO-4: #59 `venue-kinds` (`077d395`) and #62 `inquiry-budget` (`89bdfe1`), both CI green, lanes closed, «Mentor» up to date.

1. Adopt the four background sessions: `harness ctx` shows them (`c63-review` `d48d7aa2`, `c65-impl` `3e69caa9`, `c66-plan` `bcc4bc21`, `c67-impl-2` `6eb79ac6`). Arm one background loop per session that ends when its report file exists or its tokens pass 205k (pattern in § Notes). When a report is accepted: `claude stop <id>`, `claude rm <id>`.
2. Lane B, #63: `c63-review` lands with `harness land` if Complete (it retries five times on exit 8). After the landing: `git pull --ff-only`, `harness lane close first-request-errors`, row ✅, «Mentor» T-50 "erledigt" (sheet row 66), wait for the CI push run, `chore(harness): state after W0`, then open #69 `detail-head` in lane B (`harness lane open detail-head --no-install`; its section holds the lines from #59 and #60; set its «Mentor» task of R-29 to "in Arbeit").
3. Lane D, #67: after `c67-impl-2`'s report (Phases 4–8, outcome file), `c67-review`. After its landing: #68 `venue-classification` in lane D (starts at Plan); tell `c65-impl-2` or `c65-review` that #67 has landed (`RequestedPackage` → `Package`) and `c66-impl-3` that `/fuer-locations` goes into the sitemap and `llms.txt`.
4. Lane C, #65: after `c65-impl`'s report, `c65-impl-2` from where the report says (plan: Phases 7–11), then `c65-review`.
5. Lane A, #66: after `c66-plan`'s report, `c66-impl` (segment 1), then `-2`, `-3`, `c66-review`.
6. Every spawn prompt carries: L-5 (checkpoint at 200k, never past 220k, go by the number); L-3; "never open files under `src/`, `tests/`, `translations/`, `templates/`, `assets/`, `admin-ui/`, `.claude/rules/`, `.github/`, `config/` or `docs/operations.md` by path, neither with Read / Edit nor with `sed` or `cat`: `git diff` / `git show` or a subagent"; "Save context: send command output to a file and read only the exit code and the failing lines"; headless Chrome for page checks (O-4); the lane's three port exports. **After every spawn check that `harness ctx <name>` has a row.**
7. Landing: commit and push the harness files before a review lands and do not edit tracked files in the main checkout while `land` runs (`pgrep -f 'harness land'`). After it: `git pull --ff-only`, `harness lane close <slug>`, row ✅ Done, «Mentor» status, and refill the lane once the CI push run of the landed commit is green (`gh run list --workflow ci.yaml --branch main --event push --limit 3`; about 17 minutes). A harness-only push starts no CI run.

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

## CTO log

One line per CTO, in exactly this form, because a predecessor waits for the first three words of its successor's line:

`CTO-<n> active since <date time> · handed over <time> at <tokens> · landed <cycles>`

CTO-1 active since 2026-12-12 15:42 · handed over 17:05 at 240k · landed none (W0 in progress: #59 phase 1 of 7, #60 plan checked, #61 phases 1–2, #64 phases 1–2)
CTO-2 active since 2026-12-12 17:06 · handed over 19:52 at 240k · landed #64 `url-move`, #61 `du-tone` (W0 in progress: #60 implement done and waiting for review, #59 phases 1–4 of 7, #87 implement half done)
CTO-3 active since 2026-12-12 19:49 · handed over 22:18 at 245k · landed #58 `ci-harness-shape`, #60 `regions`, #87 `logo` (in flight: #59 review landing and #67 implement session 2 as background sessions; #62 implemented and waiting for review; #63 research not started)
CTO-4 active since 2026-12-12 22:18 · handed over 23:35 at 215k · landed #59 `venue-kinds`, #62 `inquiry-budget` (in flight, all as background sessions: #63 review, #65 implement session 1, #66 plan, #67 implement session 2)
CTO-5 active since 2026-12-12 23:30
