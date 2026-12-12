# #58 ci-harness-shape — outcome (2026-12-12)

## Delivered

`.github/workflows/ci.yaml` has the shape the harness reads after every landing. It runs on pushes to `main` and on pull requests, and both ignore `docs/harness/**`, `docs/rpi-cycles.md` and `docs/rpi-cycles-v1.md`, so a harness push starts no run. Runs are grouped per commit on `main` and per branch on a pull request; only a pull-request run is cancelled by a newer one. A `workflow_dispatch` trigger starts a run by hand, each in a group of its own. The three jobs (`checks`, `release`, `ops-lint`) are byte-identical to before. `docs/operations.md` has a new section for the one consequence on the deploy.

## Interfaces

- `.github/workflows/ci.yaml`, lines 3–24 only:
  - `on.push` (`branches: [main]`) and `on.pull_request`, each with `paths-ignore` for the three harness paths.
  - `on.workflow_dispatch`, no inputs.
  - `concurrency.group`: `ci-pr-<head_ref>` on a pull request, `ci-manual-<run_id>` on a manual run, `ci-main-<sha>` on a push.
  - `concurrency.cancel-in-progress`: true only for `pull_request`.
- `docs/operations.md` § Deploy and purge → `### CI on harness-only commits (#58)`.
- No route, service, table, command, env variable or Makefile target changed.

## How to use it

- Start CI by hand on `main` (a hung run, or a head commit that has no run): `gh workflow run ci.yaml --ref main`, or Actions → CI → Run workflow.
- A new file that only the harness pushes: add its path to both `paths-ignore` lists in `.github/workflows/ci.yaml`. A path in one list only makes pushes and pull requests behave differently.
- A change to the jobs `release` or `ops-lint` must still be copied into `tests/Deploy/linux-owner-check.sh` (unchanged here).

## Decisions

- **Each manual run has its own group** (`ci-manual-<run id>`), not one group for all manual runs. Why: a shared group would queue the new run behind the hung one it is meant to replace. Undo: replace `github.run_id` by a constant in the group expression.
- **The pull-request group is `github.head_ref`** (the branch), as the cycle section says, not the pull-request number. Two forks with the same branch name would share a group; the repository takes no fork pull requests. Undo: use `github.event.pull_request.number`.
- **No change to `CLAUDE.md` § CI or to a module note.** The sentence there stays true; this file and the runbook section document the new shape.
- **The runbook section sits at the end of § Deploy and purge** (after "Going back"), not at the end of the file, because a reader with a failed deploy looks there. Undo: move the section.

## Deviations

- The plan said only `ci.yaml` and this file change. By the CTO's decision (spawn prompt) `docs/operations.md` also got `### CI on harness-only commits (#58)`: `deploy.yaml` needs a green `ci.yaml` run on the exact commit, a harness-only head commit has none, and the remedy is `gh workflow run ci.yaml --ref main` before a deploy. The plan has the step as 2.2a.
- The RPI task list (`TaskCreate`) was not mirrored: the tool is not in this session. The plan's checkboxes and the changes log carry the state.

## Carried forward

- **Deploy on a harness-only head commit.** `deploy.yaml` is unchanged and still asks for a green `ci.yaml` run on the exact commit. With a harness-only commit at the head of `main` its first step prints `CI for <sha>: none` and fails; nothing is deployed. The remedy is in `docs/operations.md` (see Deviations). Making `deploy.yaml` look at the last code commit instead would remove the manual step; not scheduled, the CTO decides.
- **Branch protection.** If `main` ever gets a rule that requires the `checks` job, a pull request that changes only ignored paths waits for a check that never starts. No such pull request is expected (harness files go to `main` directly). Not scheduled.
- **Docs-only pushes still run CI.** Only the three harness paths are ignored; `docs/outcomes/**` and `docs/operations.md` start a run, as the cycle section asks.
- **A manual run on a commit that already has a green run.** `deploy.yaml` reads the newest `ci.yaml` run of the commit only. While a manual run on that commit is in progress, or if it fails, the deploy refuses although the push run was green. Wait for the manual run, or start another. Not scheduled.
- **Minor review finding, not scheduled:** the deploy step in `docs/operations.md` § Deploy and purge ("`deploy` refuses unless CI passed on that commit") and the table under "When a deploy fails" do not link to the new section, which is the only place that names the log line `CI for <sha>: none`.

## Verification

- `make workflow-lint` (actionlint 1.7.12): exit 0.
- Jobs unchanged: `diff` of everything from `jobs:` on against the merge base: no output, exit 0.
- `grep -c "paths-ignore" .github/workflows/ci.yaml` prints 2; `grep -c "workflow_dispatch"` prints 2.
- `git diff --name-only <merge-base> HEAD` lists `.github/workflows/ci.yaml`, `docs/operations.md` and this file.
- `make cs-fix`, `make lint`, `make test` not run: the diff holds no PHP, Twig, Sass or JS and the lane has no stack. The pull request's own run executes all three jobs.
- No page changed, so no browser check.
- Review (2026-12-12): `make workflow-lint` again exit 0; the jobs are identical to `origin/main`; `deploy.yaml` has no `--event` or `--branch` filter in its CI check, so it accepts the manual run; nothing in the repo reads `ci.yaml` by content or line number. Verdict Complete, one minor finding.
- **Pending, CTO, with the pull request:** the pull request's run is green in all three jobs (`gh pr checks <pr>`).
- **Pending, CTO, after the merge:** a `workflow_dispatch` run on `main` is green (`gh workflow run ci.yaml --ref main`, then `gh run watch`). GitHub offers the trigger only once the file on `main` has it.
- **Pending, CTO, after the merge:** a push that changes only `docs/harness/` starts no run (`gh run list --workflow ci.yaml --commit <sha> --json databaseId --jq length` prints `0`).
