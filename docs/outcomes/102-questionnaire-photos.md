# #102 questionnaire-photos — outcome (2026-12-31)

## Delivered

An invited person uploads photos (step 6, several at once: JPEG, PNG, WebP, HEIC) and an author photo (step 1: JPEG, PNG, WebP) inside the questionnaire, sees them and removes them. A small script sends the photos one by one and shows the progress; without a script a button does it in one request. The files lie outside `public/` and are served only to the link's holder and to staff, who see all of them on the invitation screen. The limits of S30 hold before a file is stored, and deleting an invitation deletes its files (R-92, R-93, R-98).

## Interfaces

- Table `contribution_files` (kind `photo`, `video`, `author_photo`; original and stored name, size, MIME type, `deleted_at`). Parameter `app.contributions_root` = `var/contributions`.
- Routes: `invitation_file` (`/einladung/{token}/dateien/{file}/{variant}`), `admin_invitation_file` (below `/admin/einladungen/`).
- `App\Contributions\FileStore` (`put`, `path`, `previewPath`, `remove`, `removeAll`), `FileResponder`.
- Commands `StoreFiles`, `RemoveFile`, `RemoveStoredFiles`; exception `UploadLimitReached`; read model `FileQuery` (`ofInvitation()`, `one()`) with the view `FileDetail`.
- `FieldType::Photos` and `AuthorPhoto`, `FieldType::fileKind()`, `Step::fileField()`.
- Templates `contributions/questionnaire/_files.html.twig`, `admin/contributions/invitation/_files.html.twig`; script `assets/js/questionnaire-photos.js` (1.3 KB gzip); `StoredFileFactory`.
- Demo: `STARTED_TOKEN` has an author photo and two photos, Dario's invitation a photo and a HEIC file.
- Runbook: `docs/operations.md` § Questionnaire files (#102).

## How to use it

- Photos in another questionnaire (#103): give a step a `Field` of type `Photos`. Form, list, limits and script follow. A step has at most one file field.
- The files for a draft (#106, #108): `FileQuery::ofInvitation($id, FileKind::Photo)`, bytes at `FileStore::path($invitationId, $storedName)`.
- Rules for the module: `.claude/rules/module-contributions.md`, points **Files** and **Script of the files**.

## Decisions

- The files are part of the step form, so «Weiter», «Zurück», upload and remove all keep the typed text. Undo: a form and an endpoint of its own.
- The script sends the whole step form for each photo; each photo counts as one of the 120 saves per hour.
- If one of several files in one request is bad, none of them is stored (without the script). With the script each photo stands alone.
- A new author photo replaces the old one. One of more than 40 megapixels is refused.
- After an interrupted upload the script stops with a sentence; what arrived stays in the list.
- HEIC shows its name and «Keine Vorschau», as decided (G20).

## Deviations

- The step form has an explicit `action`. Without it a browser carried `#dateien` on to the next steps.
- When a refused answer has no error at the file field, the script shows the summary of the page. The plan named one general sentence. Every answer other than 200 or 422, too many saves included, stops it with «Der Upload ist abgebrochen.»
- After the last photo the status says «Fertig hochgeladen.», so that a screen reader hears the end.
- `StoredFile` has a getter for every column (PHPStan reports write-only properties).

## Carried forward

- #103: the guide's uploads step needs a `photos` field, and `start.html.twig` needs `questionnaire.guide.start.upload.title` and `.text`.
- #105: adds `bytes_received` and `completed_at`, the kind `video` and its limits. The runbook's figure of 310 MB per invitation grows then.
- #106: the author photo here may have 10 MB and 40 megapixels, `AuthorType` in the CMS takes 5 MB and 20. #108: article images take 20 megapixels.
- #107: writes `deleted_at` (nothing reads or writes it yet) and can dispatch `RemoveStoredFiles`.
- A full disk or a broken upload shows two sentences, Symfony's and ours, as the author form of the CMS does. Not scheduled.
- Without a script a request above the web server's own limit gets the server's bare error page. Not scheduled.
- Minor review findings, not scheduled: the unused parameter `kind` of the test helper `QuestionnaireFiles::store()`; no test for the 40-megapixel sentence of the author photo; no integration test for `FileQuery` (its `kind` filter is unproven); the class `questionnaire__upload` has no style.
- Without a script PHP takes 20 files per request (`max_file_uploads`) and drops the rest without a sentence. Not scheduled.

## Verification

- `make cs-fix`, `make lint` (with `admin-lint`): pass.
- PHPUnit in parallel mode: all tests of the module and the 11 shared classes the cycle touches, 374 tests, pass. **The full suite and `make perf-check` are left to the CI of the pull request** (L-11).
- `make db-fresh`, `make seed`; a second `make seed` adds no file.
- `make validate-html`: no errors on steps 1 and 6 and on the invitation screen.
- Lighthouse, mobile, performance / accessibility / best practices: step 6 96 / 100 / 100, step 1 99 / 100 / 100, invitation screen 99 / 100 / 100. SEO is 58 because of `noindex`, by design.
- Headless Chrome on port 8002: step 6 at 1440 and 390 px, step 1 at 390 px, invitation screen at both; no horizontal scroll where measured (step 1, step 6 and the screen). Five files at once: three stored one by one, one above 10 MB and one PDF refused by name, typed text kept, also after a reload. Remove, an interrupted upload, a HEIC as author photo (refused), Enter in a text field (goes forwards), the Tab order of the list, and upload and refusal with JavaScript off.
- A photo's address: 200 with the token, 404 with a wrong one; the staff address leads to the login without a staff login.
- Keyboard alone, headless Chrome at 1440 px (review): from the start page through all seven steps to the thank-you page. The file field, upload, refusal and «Entfernen» on steps 1 and 6 work, every stop shows its focus, and after a removal Tab goes on at the file field.
- A JPEG of 39.8 megapixels that has to be turned gets its preview within the 256 MB of PHP (review).
- Pending for a person: on a real iPhone and a real Android phone, choose several photos from the library and see previews or placeholders.
