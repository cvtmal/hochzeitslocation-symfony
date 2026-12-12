# Decisions and owner inbox

Edited only by the CTO. The owner reads this file to check in: every row in the log is a call that was made without asking and can be reversed.

## Owner inbox

Things only the owner can do or approve. The project keeps moving on the default meanwhile.

| # | What is needed | Why | Default we run on | Status |
|---|---|---|---|---|
| O-1 | Trim the `~/.claudepj` profile for harness runs: disconnect the claude.ai connectors and plugins a build does not need (Adobe, Ahrefs, Semrush, Zapier, Bilano, Calendar, Drive, marketing, cyon, cx-*). | A fresh teammate starts at about 80k tokens instead of about 50k, which leaves 70k of working room below the 150k limit. Files under `~/.claude*` are the owner's. | Sessions run as they are; every M and L phase is split over more sessions and bulk work goes to subagents. | open |
| O-2 | Local rule L-1 (lanes open with `--no-install`) is an upstream candidate for the plugin. | Only the owner writes to the dark-factory repository. | The rule stays local. | open |
| O-3 | Allow the CTO session to write columns F and G of «Mentor» (rows 16–72), or enter the statuses by hand. | Auto mode refused the write to the Google workbook on 2026-12-12 (a subagent with the Sheets connector); a refused action is not done another way. | G2's default: the «Mentor» updates wait. `docs/harness/STATE.md` § Mentor updates waiting lists what to enter; each outcome file names its `T-n`. | open |

## Log

Newest last. "Undo" says what it would take to reverse the call.

| ID | Date | By | Decision | Why | Undo |
|---|---|---|---|---|---|
| D-001 | 2026-12-12 | CTO-1 | The bootstrap commit `af18785` took everything in the main checkout, including the uncommitted `compose.yaml` change (tmpfs for `var/lock`). | The bootstrap list says to commit what is present, and lanes need the lock fix for `RateLimiterLockTest`. | Revert that hunk of `compose.yaml`. |
| D-002 | 2026-12-12 | CTO-1 | The workbook snapshot (S23) was written by a subagent of the CTO session through saved connector results and a script, and checked column by column against a second read. | Reading eight tabs in the CTO's own context would have cost about half its budget. | Re-export a tab with File → Download → CSV into `docs/harness/workbook/`. |
| D-003 | 2026-12-12 | CTO-1 | Teammate limits stay at 150k/180k although the baseline is 80k; spawn prompts tell teammates to delegate bulk reading and to keep output in files. | The limits are the playbook's and `harness ctx` judges by them. | Owner trims the profile (O-1). |
