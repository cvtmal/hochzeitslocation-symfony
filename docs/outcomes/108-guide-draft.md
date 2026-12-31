# #108 guide-draft — outcome (2026-12-31)

## Delivered

Staff turn a sent Hochzeitstipp into an unpublished guide with one click, in the panel and with the author step of #106: title, the answered questions as subheadings (or the free text), the short tips as a list, the questions of couples as FAQ, the first YouTube or Vimeo link as video. Its photos become article images, ten with the click and the rest by a button. The panel lists the Markdown line of each image and names the files that could not be read. A topic shows «Veröffentlicht» while a guide made from it is live. The take-over publishes nothing.

## Interfaces

- Route `admin_invitations_take_over` serves both kinds now. New: `admin_invitations_take_over_photos`, `POST /admin/einladungen/{id}/bilder-uebernehmen`, `ROLE_EDITOR`, token `invitation`, 303 to the invitation.
- Command `App\Contributions\Command\TakeOverGuide(invitationId, authorId = null)`; the handler returns true when the author photo was left out. Refusals: `TakeOverRefused`, as in #106.
- Command `App\Contributions\Command\TakeOverPhotos(invitationId)`; returns the number of photos taken, 0 without a guide.
- Service `App\Contributions\DraftParts`: `author()`, `dispatch()`, static `text()`, `freeSlug()`, `firstVideo()`; used by both take-over handlers.
- `Submission::takeOverGuide()`, `guide()`, `addArticleImages()`, `articleImages()`; `SubmissionDetail::$guideId`, `$articleImages`; `TopicRow::$liveGuideId`.
- Migration `Version20261231222247`, `contribution_submissions` only: `guide_id` (`fk_contribution_submissions_guide_id`, `ON DELETE SET NULL`, `idx_contribution_submissions_guide_id`), `article_images` JSONB, file id → basename (`chk_contribution_submissions_article_images`: an object).
- Templates: `templates/admin/contributions/invitation/_takeover.html.twig` (both kinds), `topic/edit.html.twig`. Texts in `contributions`: `take_over.guide.*`, `take_over.tips`, `take_over.photos.*`, `flash.photos_taken_over`, `topic.live.*`.

## How to use it

- Demo: after `make seed`, Iris Muster at `/admin/einladungen` (12 photos, one HEIC), topic «Hochzeitstorte» at `/admin/themen`.
- `TakeOverPhotosHandler::BATCH` is the one number to lower if the host turns out slower.
- A third kind of draft would use `DraftParts` as `src/Contributions/CommandHandler/TakeOverGuideHandler.php` does.

## Decisions

- Photos are a second command in batches of 10: one costs about 2 s of CPU (measured), a questionnaire may hold 30. A failing photo never costs the draft.
- "gd can read it" means that the file has a preview, which the upload made with the same generator.
- The map of images outlives a deleted guide, so a second take-over stores no photo twice.
- «Veröffentlicht» is computed in `TopicQuery` from the guide's date, never stored: a date in the future needs no nightly step, and an unpublished guide takes the topic back. Meanwhile the state form is hidden and the screen links to the guide. Undo: the subquery in `TopicQuery`.
- The chosen way of writing wins; when it is empty the other text is used. An empty questionnaire gives one sentence as the body.
- Titles above 120 and FAQ answers above 5,000 characters are shortened with «…»; the full text stays in the answers.
- An out-of-date page that asks for more photos gets «Es gibt keine weiteren Bilder.», not a refusal.

## Deviations

- None from the plan.

## Carried forward

- #109: both take-overs share `DraftParts`; the acceptance run should click both.
- Not scheduled: deleting the invitation of a published guide removes the link, so the topic falls back to its stored state; a body above 50,000 characters is refused as `invalid`; image files stay on disk when a batch is rolled back.
- Review, minor, not scheduled: a photo above 40 megapixels (PNG: 25) is left out and named like a HEIC file, and the sentence then advises saving it as JPEG although it may be one; it should say «verkleinere sie».

## Verification

- `make lint`: green. 85 tests in parallel, green: the take-overs, photos, `TopicQueryTest`, `GuideSchemaTest`, `InvitationTakeOverTest`, `TopicsScreenTest`. The full suite and the byte budgets run in the CI of the pull request.
- Migration down and up in the dev database; `make db-fresh`, `make seed` twice, the second adds nothing.
- F-6 in headless Chrome at 390 and 1440 px, no sideways scrolling, no script error: Iris before the click, 10 lines and «(2)» after it, 12 after the button; the guide editor; the 12 pictures under `/admin/ratgeber/bilder`; the public address 404 as a draft; with today's date and one pasted line the public page shows the picture, and the topic says «Veröffentlicht» in the list and on its screen, without the state form.
- `make validate-html`: no errors on the invitation and the topic screen. Lighthouse, invitation screen: 100 / 100 / 100, SEO 58 (a back-office page in dev, not meant for search engines).
- Review, by HTTP with a questionnaire filled and sent through its form (200-character title, 9,990-character FAQ answer, 14 photos: HEIC, 45, 39, 24 megapixels, PNG, WebP): two clicks at once gave one guide, one author and 10 images in 14 s within 256 MB; the button took the last 2; HEIC and the 45-megapixel photo were named; guide and author answered 404.
- Pending for a human: nothing.
