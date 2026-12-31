# #107 contribution-retention — outcome (2026-12-31)

## Delivered

Every night the site deletes what is left over from the questionnaires. An invitation that was never sent goes 30 days after its link expired, with its answers and files. The videos of a sent questionnaire go 90 days after sending; the panel «Dateien» keeps their row and says "gelöscht am" with the date. An upload that was never finished goes 7 days after its last piece. Answers and photos of a sent questionnaire stay until staff delete the invitation.

## Interfaces

- Console: `app:contributions:purge [--dry-run]`, prints `%d invitations, %d videos and %d unfinished uploads deleted.` (or `would be deleted.`).
- Command `PurgeContributions(bool $dryRun)`; its handler returns `ValueObject\PurgedContributions` (`invitations`, `videos`, `uploads`). Periods: `UNSENT_DAYS`, `VIDEO_DAYS`, `UPLOAD_DAYS` in `PurgeContributionsHandler`.
- `StoredFile::markDeleted()`, the only writer of `contribution_files.deleted_at` (column since #102; no migration here).
- `StoredFileRepository::unfinishedSince()`, `videosSentBefore()`; `InvitationRepository::unsentExpiredBefore()`.
- `FileDetail::$deletedAt`; translation key `files.deleted` in `contributions`.
- Step `contributions-purge` in `bin/cron-daily`, after `inquiries-purge`. The crontab lines are unchanged.
- Runbook: `docs/operations.md` § Questionnaire files, «What is deleted by itself», and two rows in § Cron.

## How to use it

- **Reading files of a sent questionnaire (#108):** photos, author photos and answers are never touched. A reader of videos checks `FileDetail::$deletedAt`; `isComplete()` stays true after the bytes are gone.
- **Another period:** change the constant in `PurgeContributionsHandler`, the runbook table and the module rule.

## Decisions

- "Never sent" is read from the invitation's state, so a sent questionnaire can never match. To undo: ask for a missing `submitted_at`.
- An unfinished video of a sent questionnaire falls under the 7-day rule and loses its row: there never was a video to report as deleted.
- Rows are loaded and removed one by one, no bulk SQL: the file names are needed anyway, and the dry run and the real run share the same queries.
- No audit entry, as for `app:inquiries:purge`. To undo: make the command an `AuditableCommand`.
- The purge does not count as activity: «Letzte Aktivität» stays the person's.
- The topic of a deleted guide invitation keeps its state, as when staff delete the invitation; staff set it back in `/admin/themen`.

## Deviations

None from the plan.

## Carried forward

- Nobody is told before something is deleted. Not asked, not scheduled. Changed on 2027-01-01 by `fix-video-cleanup`: a reminder mail from day 76, the date in the panel, a delete button per file. The days of the videos moved from `VIDEO_DAYS` to `ValueObject\VideoRetention` and count calendar days in Zurich, and readers of files check `FileDetail::isAvailable()`.
- Bytes whose row is gone after a server death between commit and delete stay on disk. Accepted in #105.
- Minor review findings, not scheduled: in the runbook, «To free space» now reads as if the nightly job, too, deleted answers at once ("This" means deleting an invitation); the test helper `purge()` in `PurgeContributionsCommandTest` has a parameter `$now` that nobody passes.

## Verification

- `make cs-check`, `make phpstan`, `make lint-translations`, `make admin-lint` (the four parts of `make lint`): passed. ShellCheck and `dash -n` with the file list of the CI job `ops-lint`: passed.
- `PurgeContributionsCommandTest`, `InvitationFilesTest::test_a_deleted_video_shows_its_date_and_opens_nowhere` and `HostingFilesTest::test_the_nightly_chain_names_its_commands`: passed. The full suite and `make deploy-test` passed in the CI of pull request #75 (commit 3103b46a, all 11 checks).
- By hand on the seeded database: Dario's questionnaire moved back 91 days. The dry run counted 1 video and changed nothing; the real run deleted `Trauung.mp4` and kept its row, both photos and all invitations; a second run found nothing.
- The panel «Dateien» of that invitation in a headless Chrome at 390 and 1440 px, from the saved HTML of the page: "gelöscht am 31.12.2026", no player, no link, no horizontal scroll. `make validate-html` on the page: no errors.
- Pending for a human: nothing.
