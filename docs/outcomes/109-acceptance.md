# #109 acceptance — outcome (2026-12-31)

## Delivered

The acceptance walk of the plan #88 to #108 found eleven small defects; they are fixed. `docs/release-report.md` gives the state of each requirement R-53 to R-108, what waits for people, and what is not scheduled. No migration, no new route, no new option.

| Id | Now |
|---|---|
| A1 | A refused form of the entry flow says so in a line above the fields; on the Übersicht the line names the missing tick at the bottom |
| F4 | Fotos and Kontakt of the entry flow show again what the location's package hides (lost with #104) |
| F6 | «Höchstens» on Gäste has its help «Gäste am Bankett, sitzend.» |
| F2 | The package a manager asked for is forgotten when staff accept the location |
| E1 | The dialog «Einladung löschen?» says that answers, photos and videos go too |
| E2 | The last step of a questionnaire says when a video is not fully uploaded; sending stays possible |
| B2 | An invitation whose questionnaire was sent has no «Einladung per E-Mail senden» |
| E3 | The number of tips and questions of a Hochzeitstipp stands in one place |
| F3 | A location without a street: a pin on the old town's centre moves with a changed town |
| D1 | A profile and its `.md` say «Flughafen Zürich», no longer «Flughafen Flughafen Zürich» |
| E4, F10, F11 | False lines in the rule files of Contributions, Portal, Cms and Venues, and in two comments |

F3 and D1 are older than this plan.

## Interfaces

- `templates/portal/entry/_layout.html.twig`: new block `error_summary`; texts `entry.error.summary`, `entry.error.rights` (`portal`).
- `templates/portal/entry/kontakt.html.twig` gets `venue` (`VenueHeader`) from `EntryController`.
- `templates/contributions/questionnaire/step.html.twig` gets `unfinished_video` (bool); text `questionnaire.video.unfinished_before_sending` (`contributions`).
- `GuideQuestionnaire::EXTRAS` is public.
- `Submission::accept()` empties `requested_package`.

## How to use it

- A new entry screen shows the error line by itself; override `error_summary` only when the field is out of sight.
- What a package hides: include `admin/cms/venue/_package_notice.html.twig` with `package` and `subject`.

## Decisions

- P-1: the error line stands in the layout, so every screen has it. Undo: remove the `if` below `form_errors(form)`.
- P-2: «Flughafen» is dropped in `VenueDetailQuery::distances()`, because the page and the `.md` print one list. The editors still show the stored name.
- P-3: the pin moves only when it is flagged as town centre, was not touched, no address was looked up, and the town is another one.
- P-4: an unfinished video never blocks sending; the box names no file.
- P-5: Lighthouse was not run again: no public page got new markup except one sentence on the questionnaire's last step.
- P-6: two comment files, `109-gh-49.md` and `109-gh-38.md`. The CTO posts them after the landing.

## Deviations

- `.entry .package-notice` has a 16 px gap below (`assets/styles/admin/_entry.scss`). Not in the plan: in the browser the line touched the box under it.
- The release report and the two comments were written by subagents from the plan's outline.

## Carried forward

- Everything not scheduled is in `docs/release-report.md`, with the reasons.
- `make validate-html` writes each page to the same file, so two runs side by side check the same page. Run them one after the other. Not scheduled.
- Minor review finding, not scheduled: in `VenueDetailControllerTest` the new airport test stands between another test and that test's comment.
- 22 more topics that Junus asked for on GH-45 after the scope was written are not built (release report, section 7).

## Verification

- `make lint`: green. After it only one SCSS rule and documents changed.
- `make test-parallel` with the 10 new or changed tests: green (118 assertions).
- Headless Chrome at 390 and 1440 px, demo data: Übersicht without the tick (also without JavaScript), Kontakt with a wrong phone number, Fotos, Gäste, the questionnaire's steps 6 and 7. At 1440 px: invitation list, one invitation, the delete dialog, topic list, `/zentralschweiz`, «Nur Premium», a profile and its `.md`. No sideways scrolling where it was measured (all but «Nur Premium»).
- `make validate-html`: no errors on Kontakt, Fotos, Gäste and a profile.
- The full suite, the group `budget` and Vitest ran in the CI of pull request #77: all 11 checks green on `05772da4`. Lighthouse was not run: see P-5.
- Review: the steps under «Anschauen» of both comments were clicked through at 1440 px on freshly seeded data, and the comments corrected.
- Pending for a human: see `docs/release-report.md`.
