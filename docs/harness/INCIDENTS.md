# Incidents and local rules

This project's own harness rules and harness failures. The incidents of the engine (I-1 to I-4, the reasons for some rules of the playbooks) ship with the dark-factory plugin: `harness doc incidents` prints the path of that file. Only the CTO edits this file.

## Local rules

A local rule is a rule for harness sessions that the playbooks do not have. The playbooks belong to the plugin and are not edited in a project, so a rule made during a run is written here. Every CTO and every teammate reads this section when it starts. Newest last, in this form:

```
### L-<n> · <title>
Date: <date>
From: <id of the incident or decision it comes from>
Binds: <CTO | teammates | both>
Rule: <the rule, in one or two sentences>
Upstream: <candidate | project only | ported in v<version>>
```

`candidate` means the rule would hold in any project; the owner ports it into the plugin between runs (`/dark-factory:harvest`). `project only` stays here. A rule marked `ported in v<version>` is deleted by the next CTO that runs on that version or a later one.

### L-1 · Lanes open without host Composer
Date: 2026-12-12
From: init (owner's rule in CLAUDE.md § Commands: never run `composer` or `bin/console` on the host)
Binds: both
Rule: Open every lane with `harness lane open <slug> --no-install`, export the lane's ports from CLAUDE.md § Local ports and parallel lanes, then run `make init` inside the lane; never let the harness run the host's `composer install`.
Upstream: candidate

### L-2 · Only the claudepj profile
Date: 2026-12-12
From: owner, until the owner says otherwise
Binds: both
Rule: Every harness session runs with `CLAUDE_CONFIG_DIR=~/.claudepj`: the CTO is started that way, and every teammate, background session and successor inherits it; never start one under `~/.claude` or `~/.claudep`. The hook `.claude/hooks/require-claudepj.sh` refuses `/dark-factory:*`, `harness …` and dark-factory skills in any other profile.
Upstream: project only

### L-3 · Subagent findings go to a file
Date: 2026-12-12
From: P-1
Binds: teammates
Rule: A teammate that starts subagents tells each one to write its findings to a file under `.rpi-tracking/` in the lane and to return at most 15 lines; it starts at most two at a time and never takes a full subagent report into its own context.
Upstream: candidate

### L-4 · Reading diet while sessions start near 100k
Date: 2026-12-12
From: P-1, O-1 (reports of c59-plan, c60-plan, c61-impl)
Binds: teammates
Rule: Until the owner has trimmed the profile (O-1), a teammate reads from `docs/rpi-cycles.md` only § Important, the hotspot table, the settled decisions its cycle section names and its own cycle section, with `sed` line ranges; an implement session reads only the plan's "Read this first" block and its own segment. It never uses the Read tool on files under `src/`, `tests/`, `translations/` or `templates/` (rule files auto-load, about 35k): `sed`/`grep` through Bash for a few lines, a subagent for everything else. The CTO's spawn prompt may name a shorter list.
Upstream: project only

### L-5 · Teammates may work up to 220k
Date: 2026-12-12
From: owner's answer to O-1, typed in CTO-1's session at about 17:10 and relayed by CTO-1 to CTO-2 at 18:50 ("note that teammates may go up to 220k tokens in this project, I allow that")
Binds: both
Rule: In this project a teammate checkpoints at 200k and never works past 220k; this replaces the 150k / 180k / 200k of the playbooks for teammates only (the CTO's limits stay). `harness ctx` still prints WARN at 150k and RECYCLE at 180k: go by the number. L-4 stays in force and is extended: a teammate uses neither the Read nor the Edit tool on files under `src/`, `tests/`, `translations/`, `templates/` or `assets/` (each first touch auto-loads rule files; `c87-impl` went from 97k to 201k in 12 minutes that way); it edits through Bash (`sed`, `python`) or gives the step to a subagent (L-3).
Upstream: project only

### L-6 · New sessions run on Opus 5.6
Date: 2026-12-31 (first version 2026-12-13, Opus 5.5)
From: owner, answering the planning session on 2026-12-31 ("opus 5.6"); before that, typed in CTO-5's session on 2026-12-13 ("lets switch to opus 5.5 for the upcoming cto and teammates")
Binds: CTO
Rule: Every harness session of this project runs on `claude-opus-5-6`: the CTO is started on it, every `claude --bg` line and every `harness successor` call carries `--model claude-opus-5-6`, and the main checkout holds `.claude/settings.local.json` with `"model": "claude-opus-5-6"` (git-ignored; it also sets the model of the owner's own sessions started there). After starting, a CTO checks its own model once and says so in the log if it is another one.
Upstream: project only

### L-7 · Lane ports in every compose call
Date: 2026-12-13
From: c74-impl-3 (#74): `docker compose --profile tools run` (vnu) without the lane's port variables recreated the lane's database on 5432 and dropped it mid-test
Binds: teammates
Rule: In a lane, every Bash call that runs `make` or `docker compose` exports the lane's `NGINX_HOST_PORT`, `DB_HOST_PORT` and `MAILPIT_HOST_PORT` in that same call (shell state does not persist between calls). `make validate-html` cannot check a signed URL (it appends `_profile=0`).
Upstream: project only

### L-8 · Run land detached from the tool timeout
Date: 2026-12-13
From: c73-review (#73): `make test` inside `harness land` was killed by the 10-minute Bash timeout; its phpunit kept running in the lane container and broke the next run with deadlocks; land needed four runs
Binds: teammates
Rule: Run `harness land` (and any full `make test`) as a background Bash command (`run_in_background`) or under `nohup … > file`, never in a foreground call with the 10-minute timeout. After a killed run, stop any phpunit left in the lane's php container before the next one.
Upstream: candidate

### L-9 · Read code by git show, never by path
Date: 2026-12-13
From: c77-impl and c78-impl (#77, #78): `sed`/`cat` on files under `src/` loaded two rule files (+95k) within minutes; c78-impl reached 254k in 6 minutes with no checkpoint
Binds: teammates
Rule: A teammate reads a file under `src/`, `tests/`, `translations/`, `templates/`, `assets/`, `config/` or `docs/operations.md` only with `git show HEAD:<path>` or through a subagent, never with Read, `cat`, `sed`, `grep` or `head` by path; it edits such files through a subagent or a python script that prints nothing. After every plan step it commits WIP and runs `harness ctx <name>`; at 200k (L-5) it writes its checkpoint report and stops.
Upstream: project only

### L-10 · One landing at a time, and no harness push meanwhile
Date: 2026-12-31
From: #89: its push was rejected because `main` had moved, so all gates (35 minutes with four busy lanes) ran again; `harness land` gives up after three tries
Binds: both
Rule: A review session takes its turn with `.rpi-tracking/cto/landturn.sh take <name>` (main checkout, in the background) before `harness land` and gives it back with `done <name>`; the CTO pushes harness files only when `landturn.sh show` prints `free`, and otherwise keeps the commit local in its worktree.
Upstream: candidate

### L-11 · Tests run in parallel, and the CI of a pull request is the gate
Date: 2026-12-31
From: owner, typed in CTO-14's session ("run tests in parallel mode always. last run took 29mins thats not acceptable"; "dont just run tests, just commit + push and see if PR CI turns green, thats faster")
Binds: both
Rule: Nobody runs the full suite locally, neither `make test` nor `make perf-check`, and nobody runs `harness land`: a teammate runs `make lint`, commits, and reports. The CTO syncs the lane and runs `.rpi-tracking/cto/prland.sh <slug> "<subject>"` in the background: it pushes the branch, opens the pull request, waits for its 11 checks (the suite in 8 parallel shards) and squash-merges when all are green. A red check goes back to a teammate with the names of the failed tests. Sharpened by the owner on 2026-12-31 at 21:48, in CTO-17's session ("remember not to run test if you can rely on later tests in PR CI run and if you really have to run tests run them in parallel mode"): a test that the pull request's CI will run anyway is not run locally; one that a session cannot go on without (just written, or being fixed) runs through `make test-parallel ARGS=…`, never serially. The report names the tests that were not run. This replaces the playbook's `harness land`, the gates of S25 that say `make test`, and L-10's landing turn; L-8 applies to nothing any more.
Upstream: candidate

### L-12 · One validate-html at a time
Date: 2026-12-31
From: c109-impl (#109)
Binds: teammates
Rule: Run `make validate-html` for one page after the other, never in parallel: every run writes to the same file, so parallel runs check the wrong page.
Upstream: project only

### L-13 · Every session may commit, merge and deploy
Date: 2027-01-01
From: owner, typed in CTO-19's session (D-068)
Binds: both
Rule: Commit, merge and deploy without asking. A deploy is `gh workflow run deploy.yaml --ref main` once the CI of the head of `main` is green; first read the new migrations and their runbook sections in `docs/operations.md`, afterwards check the smoke tests and the live pages. The CTO deploys after a landing, so that two deploys never run at once. Tests: L-11.
Upstream: project only

## Incidents

What went wrong with the harness itself (not with the application) in this project, why, and what changed so it does not happen again. Newest last, ids `P-<n>`, in the form of the engine's entries:

```
### P-<n> · <title>
**What happened.** …
**Why.** …
**What changed.** <the local rule L-<n> it produced, or what else changed>
**Sign for next time.** …
```

### P-1 · Research sessions overshot through subagent reports
**What happened.** On 2026-12-12 `c60-research` ended at 172k and `c59-research` at 194k tokens. Each had started five subagents at once and their full reports arrived together.
**Why.** A fresh teammate starts at about 80k here (O-1), and a subagent's report enters the teammate's context whole; nothing stops several from arriving in one turn.
**What changed.** Local rule L-3. The CTO repeats it in spawn prompts until every lane is synced.
**Sign for next time.** An idle notification that says "five subagents are running" from a session above 110k.

### P-2 · A pull request merged on the checks of its previous commit
**What happened.** On 2026-12-31 #96 (pull request #63) merged ten seconds after its last push. The CI had not tested the merged code; the run on `main` (`c99d37f7`, the same tree) was the first to do it.
**Why.** `prland.sh` read `gh pr checks` right after the push, when the pull request still listed the eleven green checks of the commit before. The case arose because the pull request had been opened early, as a draft, so that the CI ran beside the review.
**What changed.** `prland.sh` counts the check runs of the pushed commit only and compares the pull request's head before it merges.
**Sign for next time.** "GREEN after ~0 min" in the output of `prland.sh`.

### P-3 · Docker Desktop restarted under four running lanes
**What happened.** On 2027-01-01 at 13:34:55 every running container stopped at once (exit 0); Docker Desktop was back at 13:34:58. The setup of lane C died in the middle of `composer install` (error 255).
**Why.** Docker Desktop itself restarted; no harness session had stopped anything. The cause is not known.
**What changed.** Nothing in the rules. The CTO started the existing containers with `docker start <slug>-database-1 <slug>-mailpit-1 <slug>-php-1 <slug>-nginx-1` (no compose call, so no wrong port, L-7) and ran `initlane.sh` again for the half-built lane.
**Sign for next time.** `docker ps` is empty, or a make target in a lane ends with error 255 or 137: look at the start time of `com.docker.backend` before looking for a fault in the lane.
