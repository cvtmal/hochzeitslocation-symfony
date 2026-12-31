# #98 questionnaire-expert — outcome (2026-12-31)

## Delivered

Behind `/einladung/{token}` a person from the trade fills in the Location-Empfehlung: a start page, seven steps saved one by one, and a thank-you page. The link continues on any device at the step where the person stopped. Step 5 asks by profession, and answers survive a change of profession. Sending closes the questionnaire, mails the person and staff, and the back office shows the answers with the invitation (R-91, R-94, R-95, R-100, R-101).

## Interfaces

- Routes: `invitation` (start page), `invitation_step` (`/einladung/{token}/schritt/{step}`, GET and POST), `invitation_thanks` (`/einladung/{token}/danke`), `invitation_fallback` (every other address below a link, except dot segments, see Carried forward).
- Table `contribution_submissions`: one row per invitation, `answers` JSONB by field code, `current_step`, `submitted_at`.
- `App\Contributions\Questionnaire\`: `Questionnaire` (interface), `Questionnaires::for($kind)`, `Step`, `Field`, `FieldType`, `StepAnswers`, `ExpertReportQuestionnaire`.
- Commands `SaveStep`, `SubmitQuestionnaire`; both handlers return whether the state changed, and the controller publishes `InvitationStateChanged`.
- Read models `SubmissionQuery::byInvitation()`, `VenueChoiceQuery`; `UsableInvitation` has `profession`, `venueId`, `venueLabel`.
- `SubmissionMailer::sendConfirmation()` and `sendNotice()`.
- `PersonalPageHeadersListener`: cache, robots and referrer headers for everything below `/einladung/`.
- Limiter `contribution_save`: 120 saves per hour and invitation.
- Templates `contributions/questionnaire/*`, `contributions/email/submission_*`, `admin/contributions/invitation/_submission.html.twig`; style `assets/styles/contributions/_questionnaire.scss`.
- Demo tokens `ContributionsStory::STARTED_TOKEN` and `SUBMITTED_TOKEN`; `QuestionnaireSubmissionFactory`.

## How to use it

- A new kind (#103): one class that implements `Questionnaire`, texts under `questionnaire.guide.*`. The mail texts `submission.mail.confirmation.*` speak of an «Empfehlung» and need a version per kind then.
- Uploads (#102, #105): extend `_uploads.html.twig`; it gets only `form`.
- The draft (#106): read `SubmissionQuery::byInvitation($id)->answers`. The stored form of each field type is in `.claude/rules/module-contributions.md`.

## Decisions

- The start page saves nothing: «geöffnet» and «begonnen» stay apart. Undo: save the prefill in `InvitationPageController`.
- The invitation's e-mail address is not filled in: it may be a company's. Undo: add the address to `UsableInvitation` and to the SELECT of `InvitationQuery::byToken()`, then set `email` in `ExpertReportQuestionnaire::prefill()`.
- The location is a text field with a native `<datalist>`; free text is allowed, and the panel marks it «Nicht aus der Liste gewählt». Undo: a search endpoint and a script.
- `media_rights` is required although nothing can be uploaded yet: links lead to photos and videos too.
- The promise of proofreading stays, in the wording of the preview; keeping it is staff work.
- The confirmation has no link: it would only show the thank-you page.
- A mail that fails is logged with the invitation's id and changes nothing for the person.

## Deviations

- Step 6 has one field for links, «Links zu deinen Videos und Fotos», with its own help text. The preview had two (videos on YouTube, a folder with files).
- `Referrer-Policy: strict-origin` below `/einladung/`: a dead link clicked on a personal page would have put the token into the log.
- `/einladung/{token}/` answers 301 (the router removes the slash), not 303.
- The notice mail has a heading and a line that the plan does not name; without them its text touched the accent line.
- The demo invitation of Carla is a DJ now (was photography): the acceptance needs the DJ questions.

## Carried forward

- A guide link shows «Der Fragebogen folgt hier in Kürze.» until #103, so staff send no guide invitation before that. The texts `public.soon` and `public.intro.expert_report` go with #103; the second is unused since this cycle, because `invitation.html.twig` serves guides only.
- #103: `SubmissionMailer` reads the field codes `email`, `full_name`, `profession` and `location`. The guide needs at least `email` and `full_name`, or no mail goes out.
- Accepted (D-054): dot segments sent as they are (`/einladung/{token}/.`, `/..`, `/schritt/.`) match no route, so the token reaches the log. Browsers resolve them first; only bots or raw clients send them. Not scheduled.
- #102 puts back the upload point of the start page and the preview's intro of step 6.
- Retention of the answers: #107.

## Verification

- `make cs-fix`, `make lint`, `make admin-lint`, `make admin-test`: pass.
- PHPUnit on the 17 test files this cycle touches, plus `PublicCopyAddressTest` and the schema test: 231 tests, pass.
- **The full suite and the final `make perf-check` were left to the CI of the pull request** (owner's rule of 2026-12-31). A full local run was stopped at 8052 of 8575 tests, with no failure in its progress so far. `make perf-check` was green before the last small additions to `_questionnaire.scss`.
- `make validate-html`: no errors on the start page, steps 1, 2, 5, 6, 7, the thank-you page, `/datenschutz` and the invitation screen.
- Lighthouse, mobile, performance / accessibility / best practices: start page 100 / 100 / 100, step 5 96 / 100 / 100, thank-you page 99 / 100 / 100, invitation screen 99 / 100 / 100. The start page and the thank-you page first gave 85 and 77 while the tests ran beside them; the figures are from a second run. SEO is 58 because of `noindex`, by design.
- In headless Chrome on port 8002, at 390 and 1440 px: start page, steps 1, 2, 5, 6, 7, thank-you page and the invitation screen have no horizontal scroll. `/fuer-locations` was checked the same way.
- F-4: steps 1 to 4 on a phone width, then the link in a second browser context opened step 5 with the four DJ questions; a change to «Freie Trauung» and back kept the first answers; a link and both ticks; sent. The first device then showed the thank-you page.
- A missing required field answers with the marked field; both ticks are required.
- Both mails in Mailpit at 390 and 700 px; the notice's button leads to the invitation with its answers.
- Keyboard only: tiles by arrow key, `<details>` by Enter, «Weiter» before «Zurück», Enter in a text field goes forwards.
- Step 2 weighs 5.1 KB gzip (25.8 KB raw) with the 64 seeded venues. 900 venues are an estimate, not a measurement.
- Pending for a person: the `<datalist>` of step 2 on a real iPhone and a real Android phone. If it offers nothing, the field is free text and staff pick the venue.
- Rework after the review: two connections that save and send in turn (`A.save B.save A.submit B.submit`) now give one sending, not two; `%FF` below a link answers 303 or 404 and logs no token. `make lint` and the 222 tests of the module and the two page lists: pass.
