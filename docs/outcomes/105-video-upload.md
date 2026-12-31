# #105 video-upload — outcome (2026-12-31)

## Delivered

On the photo step of the questionnaire an invited person also uploads up to 10 videos of up to 2 GB (MP4, MOV, WebM). A script sends each one in pieces of 8 MB with a progress bar. After a dropped connection it tries again by itself; after a reload the person chooses the same file and the upload goes on where it stopped. The person sees name and size, or how much has arrived, and can remove a video. Staff play and download complete videos on the invitation's screen.

## Interfaces

- Table `contribution_files`: new columns `bytes_received`, `completed_at` (migration `Version20261231212926`).
- Routes (POST, JSON): `invitation_video` (`/einladung/{token}/videos`: `name`, `size`) and `invitation_video_piece` (`/einladung/{token}/videos/{file}`: `offset`, file `piece`). Both answer `{id, received}`; a refusal is a 422 with `{error}`, too many requests a 429, an unknown link or video a 404, a sent questionnaire a 409.
- Commands `AnnounceVideo`, `AppendPiece` (both return `UploadProgress`); removing is `RemoveFile` as before.
- `FileStore::append()`, `FileStore::VIDEO_EXTENSIONS`; `StoredFile::announceVideo()`, `identify()`, `receive()`; `FileDetail::$bytesReceived`, `isComplete()`.
- Limiter `contribution_upload`: 3000 requests an hour for one invitation.
- `ContentSecurityPolicy::UPLOADED_VIDEOS`: `media-src 'self'`, on the route `admin_invitations_show` only.
- `step.html.twig` gets the variable `videos`; script `assets/js/questionnaire-videos.js` (1.8 KB gzip); `StoredFileFactory::video($size, $received)`.
- Demo: Carla's invitation (`STARTED_TOKEN`) has a complete and an unfinished video, Dario's a complete one (`src/Story/demo-video.mp4`, 9 KB).
- Runbook: `docs/operations.md` § Questionnaire files.

## How to use it

- **Another questionnaire (#103):** a step with a `Photos` field that renders `_uploads.html.twig` takes videos too. The template needs **no new form field**; its new variable `videos` comes from `QuestionnaireController` for every such step. Since the merge of #103, step 3 of the guide does so, and its start page (`questionnaire.guide.start.upload.text`) names the videos.
- **Cleaning up (#107):** unfinished = `completed_at IS NULL`, last activity = `updated_at`. `RemoveFile` deletes the row and the bytes, but only while the questionnaire is not sent (`SubmissionClosed` afterwards, also with an unfinished video); `RemoveStoredFiles` deletes only the bytes. So #107 needs a command of its own for sent questionnaires. An unfinished file is `<id>.part` until its first piece is recognised.
- **The videos for a draft:** `FileQuery::ofInvitation($id, FileKind::Video)`, and check `isComplete()`.

## Decisions

- A video is a row from its announcement on, found again by name and size. So an unfinished one counts with its full size and takes one of the 10 places; the person can remove it.
- A wrong offset is no error: the answer names the right number and the script goes on from there.
- The script tries again five times without progress (31 seconds in all), then stops with a sentence. A refusal concerns one video, and the next one is sent; everything else stops all.
- The holder's list has no link to the video; the cycle asks for name, size and «Entfernen» only.
- Without a script there is no video field. The page points to the link fields instead.
- The web server does not transcode or make posters, as decided (S31).

## Deviations

- A piece request without a file answers 422 before the video is looked up (the plan expected 404 for an unknown one).
- The privacy page and the start page name the videos now; the runbook says «up to 12 GB for one invitation».

## Carried forward

- #107: delete unfinished uploads.
- A MOV with a codec the browser does not know (HEVC from iPhones in some browsers) does not play in the panel; downloading works. Not scheduled.
- The demo's unfinished video has no bytes on disk, so it cannot be continued. Not scheduled.
- If the server dies between writing and recording the first piece and the person then removes the video, `<id>.mp4` stays until the invitation is deleted. Accepted.
- Minor review findings, not scheduled: a video whose name holds `\` or `/` uploads, but its file address answers 500, so staff can neither play nor download it (`FileResponder`, `makeDisposition`; fix: replace both characters in `VideoUploadController::announce()`); an MP4 with the brand `MSNV` (some Sony cameras and editors) is detected as `audio/mp4` and refused; no test reaches the 429 or a script whose pieces all fail; the runbook's «goes on» for an unfinished video holds only before sending; the module rule says the scripts lock the whole form, they lock only buttons and file fields; between migration and code switch of a deploy a photo upload by the old code fails (`bytes_received` has no default).

## Verification

- `make lint`: passed. Vitest: passed. PHPUnit, run locally in parts: Contributions (unit, integration, application), `SecurityHeadersTest`, `PublicPagesStartNoSessionTest`, `PublicCacheHeadersTest`, `RateLimiterLockTest`, `AssetBudgetTest`, `LegalPagesTest`, `VocabularyChecksTest`: passed. The full suite is left to the CI of the pull request.
- `make validate-html` on step 6 and on the staff screen: no errors. Lighthouse: step 6 96/100/100, staff screen 100/100/100 (performance, accessibility, best practices).
- In a headless Chrome on port 8001 (the browser extension was not connected), at 390 and 1440 px without horizontal scroll: a 40 MB file, nginx stopped in the middle, the bar went on after the start; reloaded in the middle, the same file chosen again, went on; stored bytes equal by hash; a wrong type shows its sentence; removed; the tab order is right; without JavaScript the hint shows and the field does not. Staff: the demo video plays, seeks and downloads, no message in the console.
- Review, `make perf-up` (production cache), the demo video on the person's file address: `bytes=100-199` twice 206 with exactly these bytes, without a range 200 with `Accept-Ranges: bytes` and the whole file, a range behind the end 416, always `no-store, private`. The staff route uses the same `FileResponder`.
- CI of the pull request (full suite, lint, release): green on eb242340.
- Pending for a human: a video from a real iPhone and a real Android phone, with the screen locked in between.
