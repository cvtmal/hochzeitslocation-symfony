# #101 entry-photos — outcome (2026-12-31)

## Delivered

The Fotos screen of the entry flow in `/konto`, between Essen and Stil: one large drop area, the photos below it, the first marked «Titelfoto». Photos are ordered by dragging or with the two buttons «Nach vorne» / «Nach hinten». No photo is required to go on. Without JavaScript a plain form uploads one photo at a time. The mark, the button names and the chevrons are in the shared photo island, so the `/konto` editor and the back office have them too. Chapter 2 is complete.

## Interfaces

- **Routes, tables, commands, endpoints:** none new. The screen opens under `portal_entry_screen` (`/konto/locations/{number}/eintragen/fotos`) and uses the existing `portal_api_photos_*`.
- **`Portal\Form\PhotoUploadType`** (renamed from `WizardPhotoType`, form name `photo_upload`) and **`Portal\Form\PhotoUploadSaver::save(FormInterface, int $number, string $managerId): bool`**: the upload without JavaScript, moved out of `WizardController`. False means refused, with the reason on the field `file`.
- **`Portal\Form\EntryPhotosData`:** the screen's data, without fields or cards. Its form is Symfony's `FormType`.
- **`Portal\ValueObject\EntryScreen::BUILT`:** one more line, `Photos`.
- **Templates:** `templates/portal/entry/fotos.html.twig`, and `_upload_form.html.twig` (`upload_form`, `count`), which the wizard includes too.
- **`UiSortableList.vue`:** props `upIcon` and `downIcon`, default arrows; the room editor keeps them.
- **Texts:** `entry.screen.photos.*` in `portal`, `portal.entry.photo_required` in `validators` (moved from `portal.onboarding`), four changed lines under `photos` in `cms`.
- **Styles:** `.entry .btn`, `.entry .btn--icon`, `.entry input[type='file']` and `.entry .dropzone` in `assets/styles/admin/_entry.scss`.

## How to use it

- **#104 (removing the wizard):** delete `WizardController::photos()` and `renderPhotos()`; the saver, the form type and the partial stay for the flow.
- **Another screen that saves by itself:** an empty data class, the content in the block `after_form`, extra context in `EntryController::page()`.

## Decisions

- **The no-JS upload is one class and one partial** for wizard and flow, not a second copy. Undo: inline them.
- **44 px buttons only inside `.entry`;** editor and back office keep their 30 px. Undo: the four rules in `_entry.scss`.
- **The upload form is asked before the screen's own form**, because Symfony puts the error for a body above `post_max_size` on the first form asked. Undo: the branch in `EntryController::screen()`.
- **«Titelbild» became «Titelfoto» in the photo island and the wizard only.** Curated lists and guides keep their word.

## Deviations

- `.entry input[type='file']` is not in the plan: without JavaScript the file field was 21 px high, now 44.

## Carried forward

- The limit tests of the upload (crafted name, portrait limit, scans, 31st photo, limiter) are still in `WizardPhotosTest`: move them to `EntryPhotosTest` when the wizard goes — #104.
- `onboarding.photos.intro` goes with the wizard — #104.

## Verification

- `make lint`: pass. `make admin-test`: 536 passed. The seven touched PHPUnit classes and neighbours: 106 passed; only one style rule and the notes changed after that. The full suite runs in the pull request's CI (L-11).
- `gzip -9`: `admin.css` 17 025 and the photo island 10 994 (counted as in `AdminAssetBudgetTest`), each of 30 720 bytes. That test itself runs in CI.
- Scripted headless Chrome on `:8003` as the dev manager, on a location made through the flow:
  - 390×844: five photos uploaded at once. The fifth went to the front with Tab, Enter and Space only; the focus stayed on its button, nothing was focused behind the bottom bar, and after a reload it was first with «Titelfoto».
  - 1440×900: a photo dragged by its grip from place 4 to 1, saved with 200.
  - Both widths: no sideways scrolling, every button, link and field at least 44 px, the dialog «Entfernen» included; nothing overlaps in a tile.
  - Scripts disabled at 390 px: upload, «Weiter», «Zurück», «Speichern & beenden», «Weiter eintragen».
  - The Fotos page of the `/konto` editor and of the back office at 1440 px: «Titelfoto», chevrons, buttons 30 px.
  - Browser log clean on all of them.
- `make validate-html`: no errors. Lighthouse: accessibility 100, best practices 100, performance 91 (dev mode).
- Pending for a human: a real phone (dragging by touch included), a screen reader.
