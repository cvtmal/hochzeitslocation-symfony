# Harness state

The CTO's memory. Edited only by the active CTO, with small edits. A successor resumes from this file alone.

## Now

- **CTO generation:** 0 (not started)
- **Phase of the project:** set up, nothing built
- **Wave in progress:** —

## Mechanics

How the harness expects Claude Code to behave. The first CTO confirms the lines marked "Verify" in its preflight (the CTO playbook §3) and corrects this section to match what it finds.

- Engine: not recorded yet. The first CTO writes `harness version` and the config directory here; a successor compares.
- Verify: `harness` is on PATH for a pane teammate in its lane and for a `claude --bg` session, and the Skill tool of a teammate lists `dark-factory:teammate` (preflight steps 2 and 6).
- Agent teams are switched on for this repository in `.claude/settings.json` (`CLAUDE_CODE_EXPERIMENTAL_AGENT_TEAMS=1`). A teammate is spawned by an Agent call that has a `name` and no `isolation`. Teammates load `CLAUDE.md`, skills and MCP servers but not the lead's conversation. They start in the lead's permission mode. No nested teams; the lead cannot change; in-process teammates do not survive a resume of the lead.
- The model's context window is much larger than the budgets in the CTO playbook §2, and nothing compacts or stops a session at those budgets. They are enforced only by us.
- Verify: how a teammate appears in `harness ctx` (its own session row in split-pane mode, an agent row in in-process mode). In an earlier run, `ctx` STATUS showed live split-pane teammates as `ended`; judge liveness by AGE.
- `harness ctx --self` identifies the session by `CLAUDE_CODE_SESSION_ID`. Inside an in-process teammate or a subagent that is the parent's id, so `--self` prints the parent's row; such a teammate finds its own row with `harness ctx <its name>`.
- Verify: teammates can run the `rpi:*` skills through the Skill tool, and whether they have the browser tools.
- Verify: `harness successor --test` opens a window from this session and from a `claude --bg` session (preflight step 6), and `CronCreate` one-off jobs fire while the CTO is idle (step 7).
- A `claude --bg` session is not inside iTerm2: with `teammateMode: iterm2` it cannot spawn teammates, so it is started with `--settings '{"teammateMode":"in-process"}'`. In-process teammates share the lead's working directory (engine incident I-2), so such a CTO starts lane teammates as background sessions (the CTO playbook §5, §10).
- Background sessions cannot edit files in the shared main checkout; a `--bg` CTO edits harness files in a private worktree (the CTO playbook §4, "Pushing harness files").
- A `cd` in a Bash call moves the session's own working directory; start processes in a lane from a subshell, `( cd <lane> && … )`.
- Worktrees under `.claude/worktrees/` can be entered with EnterWorktree and a `path` without a prompt.
- `harness land` pushes to `origin` and does not move the local `main` of the main checkout; the CTO runs `git pull --ff-only` there after each landing.
- `harness lane open` writes ignore rules into `.git/info/exclude`, so lane files never show up as changes. `HARNESS_GATES` for `land` takes one command per line.
- `make -n` is not a safe dry run: GNU make still executes recipe lines that contain `$(MAKE)`. In an earlier run a dry run of a start target started a lane's server. Read the Makefile instead.
- Fresh-session baseline: not measured yet (about 50k in an earlier run, with skills and MCP servers loaded). Measure it: run `harness ctx --self` at the very start of a fresh session and write the number here. A teammate's working room is 150k minus that.

## Board

Status of every cycle is the last column of the overview in `docs/rpi-cycles.md`. This table holds only what is in flight.

| Cycle | Phase | Teammate | Lane | Since | Note |
|---|---|---|---|---|---|
| — | — | — | — | — | — |

## Next actions

Bootstrap, in order (generation 0 → 1):

0. Set **CTO generation** under § Now to 1 and add your line to § CTO log, before anything else.
1. `git status`: commit everything present on `main` (`chore: project plan and agent harness`), on top of the repository's existing commits if it has any. With "Commit and push" set to `ask first` in `CLAUDE.md`, ask before this commit (the CTO playbook §4, "Ask-first mode").
2. If `origin` exists, push with `git push origin HEAD:main` (create no repository, add no remote). If no `origin` exists, resolve the repository gate in `docs/rpi-cycles.md` § Owner gates. If creating the remote is refused or fails, create a local bare repository beside the project, add it as `origin`, push, and put the gate in the Owner inbox. If that is refused as well, do not try a third form: put the gate in the Owner inbox, send one push notification saying that the owner has to create `origin`, and stop. Nothing runs without `origin`: lanes branch from `origin/main` and `land` pushes to it.
3. Preflight as in the CTO playbook §3. Record the results under § Mechanics.
4. Check whatever the owner gates need from outside the repository (logins, accounts, access). For each one that is missing, add an Owner inbox row, send one push notification if the owner has to act, and continue on the gate's default.
5. Open the lanes for the cycles of wave 0 and start their first phases.
6. From here on: the loop in the CTO playbook §4.

## Notes for the successor

—

## CTO log

One line per CTO, in exactly this form, because a predecessor waits for the first three words of its successor's line:

`CTO-<n> active since <date time> · handed over <time> at <tokens> · landed <cycles>`

(no entries yet)
