# Harness state

The CTO's memory. Edited only by the active CTO, with small edits. A successor resumes from this file alone.

## Now

- **CTO generation:** 20
- **Phase of the project:** third plan (#88–#109, R-53 to R-108, scope `docs/scope.md` of 2026-12-31) in progress since 2026-12-31 13:03. Before it: v2 plan (#58–#87) finished 2026-12-14 02:55, archived as `docs/rpi-cycles-v2.md`, release report `docs/harness/RELEASE.md`.
- **Wave in progress:** W0 of the third plan, since 2026-12-31 13:03, and the first cycle of W1. Landed: #93 (`b128e66`), #90 (`00390b62`), #89 (`a5cca990`), #95 (`93c96f03`), #94 (`c02ec0a0`), #91 (`d3e6bd8b`, pull request #59). #88 (`ea7f441b`, pull request #68; GH-20 and GH-22 closed). Of W1: #97 (`5219cf7f`, pull request #60), #98 (`a04873e3`, pull request #61). Fix lane landed: `fix-parallel-tests` (`1c27b856`). Of W2: #100 (`3a42e7ae`, pull request #64), #101 (`3855d950`, pull request #66), #102 (`4662913a`, pull request #67). Of W1: #96 (`c99d37f7`, pull request #63; its red `main` run repaired by `fix-venue-edit-args`, `414e72b3`, pull request #65, green; GH-43 closed), #99 (`8f328a5a`, pull request #69). Of W3: #104 (`0cf900d3`, pull request #70; GH-49 closed), #106 (`306d4332`, pull request #71). #105 (`9e46fc31`, pull request #73). Of W2: #103 (`9ac0b47c`, pull request #72). Of W4: #107 (`dfc8db4b`, pull request #75; GH-38 closed), #108 (`0ccfd64e`, pull request #76; GH-45 closed). Of W5: #109 (`b3fbcad7`, pull request #77), and the fix lane `fix-guide-topics` (`261a8623`, pull request #78; GH-45 closed). All 22 cycles landed; nothing in flight. Of W0: #92 (`212915e8`, pull request #74; GH-24 closed). `fix-backup-restore` cancelled by the owner (D-049); the backup system was removed by #56 (`032c9561`).

## Mechanics

How the harness expects Claude Code to behave. The first CTO confirms the lines marked "Verify" in its preflight (the CTO playbook §3) and corrects this section to match what it finds.

- Engine: dark-factory 1.1.0 · config `/Users/damianermanni/.claudepj`. Preflight repeated by CTO-13 on 2026-12-31, all passed: a `--bg` session in a lane has `harness` on PATH, both skills, Opus 5.6, its own row in `harness ctx` (55k at start), `harness successor --test` works from the CTO and from a `--bg` session, `claude stop` and `claude rm` go through. Browser tools are listed as deferred; a connection was not tested.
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
| #110 `bexio-invoicing` | plan (research done 01:39: port `Billing\Port\BillingSystem` with 8 methods, 3 exceptions, 7 account ids as env) | `c110-plan` (background session) | A | 2027-01-01 01:41 | owner's request of 2027-01-01 (S32, G22, D-070); reference copy of `bexio-cli` in the lane under `.rpi-tracking/bexio-cli/` |
| #111 `mitarbeiter-role` | research | `c111-research` (background session) | B | 2027-01-01 01:50 | owner's second request of the night (S33, D-072); runs beside #110; the CTO adds both cycles to `docs/release-report.md` after they landed |

## Next actions

**Current, 2027-01-01 01:40, CTO-20 (above everything below):** the owner asked for the Bexio port overnight and went to sleep. One cycle, #110 `bexio-invoicing` (S32 of the plan), research → plan → implement (two segments, the plan marks the handoff) → review, each phase by `spawn.sh 110 bexio-invoicing <phase> <name>` and `watch.sh`, then `review.sh` and `landafter.sh`. CTO-20 edits harness files in the main checkout (it is an interactive session there) and pushes with `git push origin HEAD:main`. After the landing: overview row to `✅ Done`, `harness lane close`, no deploy needed for the owner (nothing visible changes; deploying is allowed by L-13, and the release has no migration). In the morning the owner gets a plain report: what was built, the list of env variables, what he does with the token (G22, O-19).

**Current, 2027-01-01 00:35 (the numbered list below is the finished third plan):** the small lanes of this night are all closed (below); nothing is in flight. Arm `watch.sh <slug> <name> 195` for each and a watchdog. `review.sh` names its session `c<nn>-review`, so for a fix lane do its steps by hand: sync, push the branch, `gh pr create --draft`, `spawn.sh fix <slug> review fix-…-review "…"`, `watch.sh`; then `landafter.sh`. Report to the owner in plain words what each lane found or built; for `tile-pictures` the question is "new requirement, change request, or already done?". Deploy after the landing without asking (L-13). The iTerm2 route of the Agent tool failed on 2027-01-01 (the pane opened, the start command never ran): start teammates with `spawn.sh`.

Written by CTO-17 at its handover, 2026-12-31 22:27. Every phase runs as a background session, so all of them outlive the CTO; adopt them from the board. Helpers in the main checkout under `.rpi-tracking/cto/` (git-ignored; each explains itself in its first lines): `spawn.sh`, `watch.sh`, `hard.sh`, `stop.sh`, `initlane.sh`, `ci.sh`, `prland.sh`, `fails.sh`, `review.sh` (sync, draft pull request, review session and its watcher in one), `landafter.sh` (merges `main` into a reviewed lane, optionally after another pull request, then lands it and waits for the `main` run).

`fix-video-cleanup` landed 2027-01-01 00:50 (`026d8e2d`, pull request #79, `main` green), lane closed; live since 01:00 (deploy run 53058280150), comment posted on GH-38.

`region-tiles` landed 2027-01-01 01:00 (`f284e226`, pull request #80, `main` green), lane closed; live since 01:09 (deploy run 53059234039): 38 tiles, all 37 pictures, looked at on the live page; comment posted on GH-24. Open human check: a real phone. Waiting for Junus on GH-24: photos or illustrations on the kind tiles, a picture for «Besonderes». A headless screenshot of the whole live home page at once gets some pictures refused by the hosting: repeat it with the same profile before calling a picture broken.

`tile-pictures` is closed (2027-01-01 00:38): all 58 pictures are already on the site (#52 to #55), nothing changed, nothing landed. The findings and a proposed comment for GH-24 (`tile-pictures-gh-24.md`: photos or illustrations on the kind tiles, a picture for «Besonderes») are in the archived tracking files of the main checkout; posted on GH-24 at 00:45 on the owner's word, with a missing comment on GH-36.

1. Work on harness files in `.claude/worktrees/cto-harness` (detached at `origin/main`): commit there, `git fetch`, `git rebase origin/main`, `git push origin HEAD:main`. Run `cd` into that worktree once at the start and into no other.
2. Create the watchdog (`CronCreate`, every 10 minutes) and arm `watch.sh <slug> <name> 195` in the background for each session on the board. If its report file already exists, it is printed at once. After "OVER LIMIT" run `hard.sh <slug> <name>`.
3. #105: done 2026-12-31 22:33 (`main` green, GH-38 commented, lane closed).
4. #108: done 2026-12-31 22:56 (`main` green, GH-45 closed, lane closed).
5. #107: done 2026-12-31 22:50 (`main` green, GH-38 closed, lane closed).
6. #109: done 2026-12-31 23:57 (`main` green, comments posted, lane closed; screenshots in the main checkout's `.rpi-tracking/screens/`).
6a. Done: `deploy.yaml` run 53053342821 put `261a8623` live on 2027-01-01 at 00:15, all smoke tests green, live pages checked. Later deploys: L-13.
7. After a review's Complete: `stop.sh`, then `landafter.sh <slug> <pr> "<slug>: <subject>"` in the background, one landing after the other. A review that finds one trivial fault: a short `-impl-<n>` for that finding, then land (D-062).
8. A failed "Dependabot Updates" in the `ci` line of `harness status` is not the CI. Lanes C and, after step 3, A are free and stay empty: nothing else is ready. Sessions, branches and pull requests the board does not list (#57 for example) belong to the owner or a contributor: leave them alone. Harness sessions may deploy (L-13). The backup system is gone (D-049): no reminder.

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
- **L-6 (owner, changed 2026-12-31): harness sessions run on Opus 5.6.** Add `--model claude-opus-5-6` to every `claude --bg` spawn line and to `harness successor`; `.claude/settings.local.json` in the main checkout holds `"model": "claude-opus-5-6"`. After starting, a CTO checks its own model once and says so in the log if it is not Opus 5.6. The run of 2026-12-13/14 was on Opus 5.5.

- CTO-6: `content/` is git-ignored, so a lane has none; for a content cycle clone it into the lane with `cp -Rc` (APFS, no extra space) and copy the result back to the main checkout yourself (D-022). The «Mentor» writes work (`get_values` / `update_values`, 2026-12-13). A review that ends Needs Rework on wording only is fixed by a short `-impl-2` and re-checked by a `-review-2` (#82, about 10 minutes).

- CTO-7: a lane sync that stops on a conflict in a `.claude/rules/*.md` file costs the resolving teammate about 100k (`c84-impl-3`: 85k → 199k in 7 minutes). Tell it to resolve such a conflict through `git show :2:<path>` / `:3:` and python, never by opening the file. Lane syncs before a phase are run by the CTO; if one stops mid-rebase, the next teammate resolves it (prompt line).

- CTO-8: Redirect-Map row 15 (`/partner` → `/`) contradicts R-51 (#84 built `/partner`): whoever builds or imports redirects skips it. «Mentor» writes this run: T-47 erledigt, T-34 in Arbeit (#84), T-19 erledigt (#72). A plan session can finish in 3 minutes; that is not a sign of a bad plan. A `make down` inside a combined command was refused by auto mode once (c71-impl-3); the next session in that lane stops the stack.

- CTO-9: three lands today failed their first run only because the lane's containers were down (`land` does not start them): tell every review session "run `make up` with the lane ports before `harness land`". «Mentor» writes this run: T-51 in Arbeit (#70, #71), T-52, T-53 (#73), T-49 (#74), T-23 (#75) erledigt. Open human checks from W2: map with a real Maps key (#73), real phone for /anfrage (#74), real Chrome + screen reader for the venue editor (#70), visual check of /zuerich, /hochzeitssaal, /bodensee (#75). `InquiryRepository::findLatestIdByFingerprint` orders by createdAt without a tie-breaker (pre-#74, harmless, note only).

- CTO-10: for #79's spawn prompt, from #78's research: «Ausstattung» "ja" fields with no code yet: Freie Trauung draussen, Hund erlaubt, Angebot Nebensaison (a page); partly: Kirche vor Ort, Zimmer als Zahl, Catering select.

- CTO-10: implement sessions can climb 100–150k in minutes (c78-impl 103k → 254k in 6 minutes, c77-impl 80k → 206k in 3) without a checkpoint or plan ticks. Spawn prompts for implement now say: after every step commit WIP and run `harness ctx <name>`; at 190k write the checkpoint report and stop. Watch implement sessions with the w.sh limit at 200.

- CTO-10: follow-up candidate (not scheduled): teach `app:cms:import-page-texts` (#75) the `die_schoensten.*` content blocks of #81; Toni's rows for that URL are still "Review".

- CTO-11: open human checks from W4: real phone for /ratgeber, /ueber-uns, /die-schoensten-hochzeitslocations, /agb (headless 390 px cuts the right edge on every page), Rich Results test after deploy (#80), S11 keyboard pass over the #79 editor area index and chip groups. #79 minor not scheduled: the ceremony FAQ ignores free_ceremony_outdoor. «Mentor» writes this run: T-10, T-16, T-17, T-21, T-22, T-45 erledigt; T-51 remark (in Arbeit until #83).

- CTO-12: auto mode refused `c83-impl-3`'s WIP commit (57 paths) in lane A; nobody retried it. `harness land` commits the tree itself (step c), so the review read the changes through `git diff HEAD -- <path>` and landed them. «Mentor» writes this run: T-51, T-40 erledigt. #83 deploy needs the owner's runbook counts and a Neon branch `pre-83-<date>` (M1 not additive); the next real content import undoes M1's carried values for non-cms_edited folders (runbook names the owner's choice).
- CTO-12: follow-up candidate (not scheduled): a "Luftlinie" note beside the distances on the detail page (`templates/venues/detail/*`); #85 computes straight-line km (c85-plan).
- CTO-12: «Mentor» writes this run also T-37, T-38, T-39 (#85), T-34, T-35, T-36, T-41, T-42 (#86) erledigt.
- CTO-12: #85 minors not scheduled: pin drag has no live movement; no keyboard way to place a first pin; no wheel zoom. Content import still writes distances as non-manual.

- CTO-13: Docker's address pools are full: a new lane's `make init` fails at network create. `.rpi-tracking/cto/initlane.sh <slug>` (main checkout, git-ignored) pins `10.247.201-204.0/24` per lane and runs `make init`; run it once after every `harness lane open`.
- CTO-13: never use a plain `cd` into a worktree in a Bash call: it moves the CTO's session there. Harness files are now edited in the private worktree `.claude/worktrees/cto-harness` (detached at `origin/main`, not a lane), pushed with `git push origin HEAD:main`, then the main checkout is pulled.
- CTO-13: zsh passes the playbook's `${CLAUDE_EFFORT:+--effort "$CLAUDE_EFFORT"}` as one word and `claude --bg` then dies before it starts; `spawn.sh` runs in bash. Upstream candidate.
- CTO-13: helpers in the main checkout (git-ignored): `.rpi-tracking/cto/spawn.sh <nn> <slug> <phase> <name> ["extra lines"]` starts a phase as a background session with the right ports, limits and model; `.rpi-tracking/cto/watch.sh <slug> <name> [limit]`, run in the background, ends with the report or at the limit.
- CTO-13, G18: the main checkout's database holds 64 venues (demo data), not the real ones. #94 lands without configured photos and the choice goes to the Owner inbox.

- CTO-14: the seed gives the dev manager no location, so every `/konto` cycle must add access rows by SQL in its lane's database for page checks (c89-review did and removed them). Tell #97, #100, #101 and #104. From #89, for the product owner's `docs/product.md`: `/konto` has no meta description field any more.

- CTO-14: the `ci` line of `harness status` may show "Dependabot Updates" as failed (2026-12-31: `glob` in `admin-ui`, patched in 15.0.14, held at 14.0.9 by other packages). That is not CI; read the verdict with `gh run list --workflow ci.yaml --branch main --event push`. Follow-up candidate, not scheduled: raise the packages that hold `glob` back.

- CTO-14, from #95: no real invitation is sent before #98 is live (the page ends with «Der Fragebogen folgt hier in Kürze.»). Tell #98: a request below a valid link that matches no route (`/einladung/<token>/schritt/1`, or a POST) makes the framework log the address with the token. Open human check after a deploy: paste a link into WhatsApp on a real phone without opening it; the state must stay «offen».
- CTO-14, from #91: open human check after a deploy: the real Google map with «Nur Premium» (no Maps key in a lane).

- CTO-14: on 2026-12-31 around 18:24 Sickyjackson's pull requests #55 (landing pages: illustration beside the head, chips) and #58 (header search without the guest count, now under «Erweiterte Filter») were merged, and somebody outside the harness started a deploy of `41edc676` at 18:28. Such merges do not take the landing turn: a running `harness land` then rebases and repeats its gates. Sessions on the search header, the landing pages or the home page read those templates as they are on main now (#92 above all).

- CTO-14: open human checks after a deploy, from #98: the location suggestions (datalist) on a real iPhone and Android phone; from #97: a real phone and a screen reader through chapter 1. #97: `make db-fresh` restarts the lane's php container and kills a test run there.

- CTO-15: more helpers in `.rpi-tracking/cto/`: `hard.sh <slug> <name>` waits for the checkpoint after `watch.sh` hit its limit, and `fails.sh <log>` prints only the PHPUnit failures of a saved `gh run view <id> --log-failed`; a run's log is available only when the whole run has ended. Never `cd` into a lane, not even once.

- CTO-15, for #103's spawn prompt (from #98): the confirmation mail `submission.mail.confirmation.*` says «Empfehlung», the Hochzeitstipp needs its own text. A path is never read with `getPathInfo()` (guard test), use a `PathRequestMatcher`.

- CTO-15: a draft pull request opened when the review starts runs the full suite meanwhile (a red one costs a round after the review otherwise). From then on the branch is on `origin`: bring `main` in with `git merge origin/main`, never with `harness lane sync`, because a rebased branch would need a force push. `prland.sh` reuses the pull request; `gh pr ready <n>` first.

- CTO-15, for spawn prompts, from #102's research: #103 step 3 needs a `photos` field in its definition, because `_uploads.html.twig` reads it. #106: the author form allows 5 MB and 20 MP, the questionnaire 10 MB and 40 MP for the author photo, #106 must handle that. #108: article images are limited to 20 MP, questionnaire photos are not.

- CTO-15: `make test-parallel` works in a lane (45 s for 1372 tests). Auto mode refused its copy step to one session and let it through for another: spawn prompts say "if it is refused, plain phpunit with the touched files, nothing else".

- CTO-15, open human checks after a deploy: #96 a real phone and a real photo in the round crop; #100 a real phone and a screen reader through chapter 2; #102 whether an iPhone sends JPEG or HEIC (both accepted). A review session on a large cycle needs "keep your context small, subagents for bulk reading" in its prompt: `c96-review` reached 188k in three minutes.

- CTO-16, for #103's spawn prompt (from #102): its uploads step needs a `photos` field and the texts `questionnaire.guide.start.upload.*`; #105 to #107 have notes under "Carried forward" in `docs/outcomes/102-questionnaire-photos.md`. Open human checks after a deploy: several photos at once from a real iPhone and a real Android phone (#102); dragging photos by touch and a screen reader (#101).

- CTO-16: spawn prompts say "small pieces through git show, never several large files in parallel": `c104-research` went from 0 to 203k in four minutes that way, its artifact was complete all the same. `spawn.sh` now tells every session to run independent checks side by side and larger test groups through `make test-parallel`. `watch.sh` prints the report when it ends; read it with `sed -n '/REPORT/,$p'`.
- CTO-16, open human checks after a deploy: #99 a real phone; #104 a real phone through chapter 3; #105 iPhone and Android uploads, HEVC playback, a second choice of the same video. No guide invitation is sent before #103 is live.

- CTO-17, from #103's research: the guide's step 3 uses `_uploads.html.twig`. If #105 makes that template read a new form field, whichever of #103 and #105 lands second adds the field to the guide's step (tell `c105-impl-2`). #108: `SaveGuide` takes shorter titles (120) and FAQ answers (5,000) than the questionnaire stores (200 and 10,000).

- CTO-17, for #107's spawn prompt (from #105's review): `RemoveFile` refuses once the questionnaire is sent and `RemoveStoredFiles` deletes only the bytes, so unfinished videos of sent questionnaires need a command of their own. Deploy #102 and #105 together (between migration and code switch the old code cannot store a photo). Known minors of #105, not scheduled: a video name with `\` or `/` gives staff a 500 on playback; an MP4 with the brand MSNV is refused.
- CTO-17: #108's research may start before #106 lands: a lane reads another branch with `git show expert-draft:<path>`. Preview merge conflicts with `git merge-tree --write-tree --name-only <a> <b>`.

- CTO-17, from #92, for Junus: with the two fields the card on the venue page is about 177 px taller, so at 1440 x 900 «Verfügbarkeit prüfen» is below the fold on load; the heart in the card's «Merken» button is pink on pink from 1024 px (older than #92). The venue page has 22 bytes of its JS budget left.

- CTO-17, for #109's spawn prompt: videos on step 3 of the guide questionnaire (GUIDE_TOKEN) were never opened in a browser after #103 and #105 were merged together: look at it there.

- CTO-18, open human check after a deploy, from #108: the take-over copies ten photos per click; if that is too slow at Hostpoint, lower `TakeOverPhotosHandler::BATCH`.

- CTO-18: a CI run that crosses midnight in Zurich can turn `SitemapTest::test_published_guides_…` red (it dates a guide «tomorrow» from the real clock); seen on pull request #78 at 2027-01-01 00:00, not a fault of the branch: `gh run rerun <id> --failed`. A test with a frozen clock would end it; not scheduled.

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
CTO-9 active since 2026-12-13 08:02 · model Opus 5.5 (checked) · handed over 11:48 at 210k · landed #71 `profile-by-package` (`af1af8f`), #73 `map-pins` (`bbdbe77`), #74 `multi-inquiry` (`b7e4eb5`), #75 `text-import` (`459531b`), fix `fix-batch-order` (`d0c373f`), #70 `venue-form-prices` (`02761b9`) (in flight as a background session: #76 implement segment 1)
CTO-10 active since 2026-12-13 11:46 · model Opus 5.5 (checked) · handed over 14:2x at 210k · landed #76 `landing-admin` (`f985df9`), #78 `filter-set` (`da13f24`), #77 `profile-prices-content` (`a18f033`) (in flight, all as background sessions: #80 review, #81 implement 1)
CTO-11 active since 2026-12-13 14:35 · model Opus 5.5 (checked) · handed over 20:0x at 195k · landed #80 `guides` (`8952620`), #81 `curated-list` (`8e2c999`), #79 `form-ausstattung` (`b29da46`) (in flight as a background session: #83 implement segment 3)
CTO-12 active since 2026-12-13 20:14 · model Opus 5.5 (checked) · finished the plan 2026-12-14 02:55 at 207k · landed #83 `form-cleanup` (`5689f65`), #85 `geo-auto` (`3e774ca`), #86 `konto-form` (`a7912e2`); all CI green
CTO-13 active since 2026-12-31 13:03 · model Opus 5.6 (checked) · handed over 16:25 at 232k · landed #93 `zentralschweiz` (`b128e66`), #90 `venue-capacity-food` (`00390b62`) (in flight, all as background sessions: the review and landing of #89, #95 and `fix-backup-restore`)
CTO-14 active since 2026-12-31 16:16 · model Opus 5.6 (checked) · handed over 19:11 at 246k · landed #89 `meta-description` (`a5cca990`), #95 `invitations` (`93c96f03`), #94 `home-tile-photos` (`c02ec0a0`) (in flight: #91 as pull request #59; as background sessions #97 review, #98 implement 3, #96 implement 2)
CTO-15 active since 2026-12-31 19:11 · model Opus 5.6 (checked) · handed over 20:23 at 259k · landed #91 `map-premium` (`d3e6bd8b`), #97 `entry-flow-base` (`5219cf7f`), #98 `questionnaire-expert` (`a04873e3`), `fix-parallel-tests` (`1c27b856`), #100 `entry-content` (`3a42e7ae`), #96 `venue-contact-extras` (`c99d37f7`, `main` run pending) (in flight, all as background sessions: #101 implement, #102 implement 1, #99 research)
CTO-16 active since 2026-12-31 20:23 · model Opus 5.6 (checked) · handed over 21:27 at 219.1k · landed #101 `entry-photos` (`3855d950`), #102 `questionnaire-photos` (`4662913a`), #88 `badge-labels` (`ea7f441b`), #99 `guide-topics` (`8f328a5a`), fix `fix-venue-edit-args` (`414e72b3`), #96 closed after it; `main` green (in flight, all as background sessions: #103 research, #104 implement 3 with O-18 open, #105 implement 1, #106 implement 1)
CTO-17 active since 2026-12-31 21:28 · model Opus 5.6 (checked) · handed over 22:27 at 220k · landed #104 `entry-finish` (`0cf900d3`), #103 `questionnaire-guide` (`9ac0b47c`), #106 `expert-draft` (`306d4332`), #92 `inquiry-prefill` (`212915e8`), #105 `video-upload` (`9e46fc31`, `main` run pending) (in flight, as background sessions: #107 implement, #108 implement 1)
CTO-18 active since 2026-12-31 22:28 · model Opus 5.6 (checked) · finished the third plan 2027-01-01 00:17 · landed #107 `contribution-retention` (`dfc8db4b`), #108 `guide-draft` (`0ccfd64e`), #109 `acceptance` (`b3fbcad7`), fix `fix-guide-topics` (`261a8623`), closed #105; deployed `261a8623` on the owner's word · handed over 2027-01-01 00:36 at about 290k (in flight, as background sessions: `fix-video-cleanup-impl`, `fix-tile-pictures-impl`)
CTO-19 active since 2027-01-01 00:33 · model Opus 5.6 (checked) · adopted `fix-video-cleanup-impl` and `fix-tile-pictures-impl` (background sessions) · landed `fix-video-cleanup` (`026d8e2d`) and `region-tiles` (`f284e226`), closed `tile-pictures` without a change; both deployed; nothing in flight at 2027-01-01 01:12
CTO-20 active since 2027-01-01 01:28 · model Fable 5.2 (set by the owner with /model in this session, after a /clear of CTO-19's session, whose row name `CTO-19` it keeps; teammates stay on Opus 5.6 by L-6) · added #110 `bexio-invoicing` on the owner's word
