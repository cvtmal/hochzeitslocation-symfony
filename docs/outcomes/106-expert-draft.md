# #106 expert-draft — outcome (2026-12-31)

## Delivered

Staff turn a sent Location-Empfehlung into the unpublished draft of an Erfahrungsbericht with one click: an author (new from the answers, or an existing one), the author photo, the venue, the answers under their questions, and the first link that is a video. When the person typed a location that is not in the list, staff choose the venue first. A second take-over is refused while the draft exists. Authors have an Instagram address, in the author form and on their page. An author's page answers 404 until the author has a published article. A PNG as author photo may have at most 25 megapixels.

## Interfaces

- Route `admin_invitations_take_over`: `POST /admin/einladungen/{id}/uebernehmen`, `ROLE_EDITOR`, always 303 to the invitation, every outcome is a flash.
- Command `App\Contributions\Command\TakeOverExpertReport(invitationId, authorId = null, venueId = null)`; the handler returns true when the author photo had to be left out. Refusals: `App\Contributions\Exception\TakeOverRefused`, `$reason` = `not_submitted`, `already_taken_over`, `venue_missing`, `invalid`.
- `App\Contributions\Questionnaire\AnswersAsMarkdown::of(array $steps, array $answers): string`.
- `Submission::takeOver()`, `Submission::expertReport()`, `SubmissionDetail::$expertReportId`.
- `SaveAuthor::$instagram` (last parameter), `AuthorView::$instagram`, `AuthorEditorRow::$instagram`.
- `FileStore::MAX_PNG_PIXELS`, `FileStore::hasTooManyPixels()`.
- Migration `Version20261231212314`: `authors.instagram` (CHECK: starts with `https://`), `contribution_submissions.expert_report_id` (foreign key, `ON DELETE SET NULL`, index).
- Panel: `templates/admin/contributions/invitation/_takeover.html.twig`. Texts: `take_over.*` and `flash.take*` in `contributions`.

## How to use it

- #108 (guide): `AnswersAsMarkdown` takes any steps of any questionnaire. The handler `src/Contributions/CommandHandler/TakeOverExpertReportHandler.php` shows how to dispatch the commands of Cms inside one transaction and how to choose a free slug before the dispatch.
- Demo: after `make seed`, Hanna Muster (one click) and Dario Beispiel (venue first) at `/admin/einladungen`.

## Decisions

- An author without a published article has no page (D-060). Otherwise a take-over would make the person's name and portrait public. Undo: `AuthorController`.
- An existing author stays as it is; the answers change nothing about it.
- A website or Instagram answer that is no usable address is left out; it stays visible in the answers.
- An author photo that cannot be decoded is left out, and the flash says so. The draft is still made.
- The venue field is a required field, so the browser stops an empty form; the server refuses it with a flash as well.
- Deleting the draft makes the take-over possible again.

## Deviations

- The demo person of the plan, «Gina Muster», is «Hanna Muster», because Gina already has the guide invitation of #99.
- Dario's demo link is now a real Vimeo video; `v=demo` is no video id.

## Carried forward

- #108: needs `contribution_submissions.guide_id` for its own take-over.
- Not scheduled: two authors with the same name show as one in every author select (`AuthorChoices`); in the preview of a draft report the author's link leads to a 404 until something of the author is published; photo files stay on disk when a take-over is rolled back; the PNG limits of the author form and of venue photos are unchanged.

## Verification

- `make lint`: green. 491 tests in parallel, green: everything in `Contributions`, the schema, author, guide and report classes, public cache headers, sessions, sitemap. The full suite and the byte budgets run in the CI of the pull request.
- Migration down and up in the dev database; `make db-fresh`, `make seed` twice, the second adds nothing.
- Pages in headless Chrome (the browser extension was not connected) at 390 and 1440 px, no overflow and no script error: the panel with and without the venue field, the author form, the author's page. Both take-overs by keyboard only.
- `make validate-html`: no errors on the invitation screen and the author's page. Lighthouse: invitation screen accessibility 100; author's page 99 / 100 / 100, SEO 69 only because the dev environment sends `X-Robots-Tag: noindex`.
- PNG with transparency through the browser: 5001×5000 is refused with its sentence; 5000×5000 is stored, sent and taken over within the 256 MB of a web request.
- Pending for a human: nothing.
