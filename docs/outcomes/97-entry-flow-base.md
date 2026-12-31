# #97 entry-flow-base — outcome (2026-12-31)

## Delivered

The new entry flow of `/konto` with its shell and chapter 1. "Neue Location", and an account that has nothing yet, open the chapter page; then come Art, Lage, Name und Adresse, Gästezahlen und Nutzung, one question per screen. Answers stay in a draft until the chapter ends, then the location exists and the flow hands over to the old wizard at its first gap. «Speichern & beenden» works on every screen; `/konto` lists drafts and unpublished locations with «Weiter eintragen», which opens the screen the manager left. All three chapter pages exist, with the animated pictures. Nothing needs a script.

## Interfaces

- **Routes:** `portal_entry_start` (`/konto/eintragen`), `portal_entry_draft` (`…/{draft}`), `portal_entry_draft_screen` (`…/{draft}/{screen}`); `portal_entry` (`/konto/locations/{number}/eintragen`, the resume link), `portal_entry_chapter` (`…/kapitel/{2|3}`), `portal_entry_screen` (`…/{screen}`). A published location redirects to `portal_location`.
- **Tables** (`Version20261231173420`): `portal_entry_drafts` (manager, `current_screen`, `answers` as JSON, timestamps); `portal_submissions.current_screen`, NULL = go on in the wizard. Both CHECKs already list all 13 screens.
- **`Portal\ValueObject\EntryScreen`:** the 13 screens in the order of R-73, `isBuilt()`, `chapter()`, `next()`, `previous()`, `firstBuiltOf()`, `lastBuiltBefore()`, `progress()`. `EntryAnswers`: the typed answers of a draft.
- **Commands:** `StartEntry`, `SaveEntryDraft`, `RememberEntryScreen`. `CreateOwnLocation` takes optional draft, street, Art, Lage, the numbers and Nutzung.
- **Reads:** `EntryDraftQuery::find()`, `::ofManager()`; `SubmissionQuery::currentScreen()`.
- **Forms:** `EntryForms::forDraft()`, `::forVenue()` (form `entry`, id `entry-form`); `EntrySaver::intoDraft()`, `::intoVenue()`; the interfaces `EntryScreenData` (a screen on a location) and `EntryDraftData` (chapter 1).
- **Templates:** `templates/portal/entry/_layout.html.twig` (blocks `question`, `hint`, `screen`, `after_form`, `finish`, `scripts`), `_tiles.html.twig` (radio tiles or rows), `chapter.html.twig`. Styles: `assets/styles/admin/_entry.scss`. Texts: `entry.*` in domain `portal`.

## How to use it

- **#100 (screens of chapter 2):** per screen one line in `EntryScreen::BUILT`, one `Entry<Name>Data` implementing `EntryScreenData`, one `Entry<Name>Type`, one line in `EntryForms::forVenue()`, one template named after the enum value. Controller, progress, «Zurück» and resume follow by themselves. Card data: `VenueWeddingData` and `VenueTermsData` for Trauung, Ausstattung and Essen, `VenueTermsData` (`style`) for Stil, `VenueTextsData` with `staff: false` for Text.
- **#101 (Fotos):** the screen has no card data, so `EntryController::screen()` needs a branch with its own action, as `WizardController::photos()` has. The layout already loads the `csrf-token` meta and the island assets.
- **#104:** `portal_entry_screen` is the target of «Ändern». `portal_entry` must then treat NULL as "first screen without a value" instead of the wizard, and `NewLocation*`, `Wizard*` and the hand-over can go.
- **#96:** calls nothing here. If it adds a parameter to `ChangeVenueTerms` or `ChangeVenueWeddingFacts`, `CreateOwnLocationHandler` needs it too.

## Decisions

- A hidden, nameless submit button is the first one in the document, so Enter means «Weiter» while the Tab order follows the screen. Undo: `_layout.html.twig`.
- An empty draft is reused by the next «Neue Location», and every draft counts towards the limit of 10. Undo: `StartEntry` handler, `SubmissionRepository::countUnfinished()`.
- «Weiter eintragen» replaces "Weiter einrichten" for locations as well. A rejected location goes through the same link.
- A chosen Art or Lage can be changed but not cleared without a script; Nutzung has «Keine Angabe».
- Name matches are a list, not the wizard's table, which does not fit 390 px. The four guest numbers stand in two columns, four from 568 px.

## Deviations

- Chapter page 3 says less than the design, because its text named screens that are planned differently. The sentence is in `entry.chapter.three.text`.
- The grey sentence on `gaeste` reads «Grobe Zahlen genügen. So sehen Paare schnell, ob es passt.» instead of the design's «Sie helfen Paaren …»: `PublicCopyAddressTest` refuses every «Sie» in `/konto`.
- «Noch Fragen?» and the map placeholder of the design are not built: no requirement names them.

## Carried forward

- `/konto/locations/neu` still answers but nothing links to it — #104.
- The rejection mail and the location page still link to the wizard — #104.
- The refusal of the numbers says «Ideal für» (shared with the editor), the fields say «Ideal von» and «Ideal bis» — not scheduled.
- «Exklusiv (nur deine Hochzeit)» and the small sentence under it say nearly the same — not scheduled.
- A draft cannot be deleted by the manager; an empty one is reused — not scheduled.
- A screen remembered on a location is not forgotten when the manager goes on in the wizard by another link (the location page): «Weiter eintragen» then opens that chapter 1 screen, whose «Weiter» leads on to the wizard. Minor finding of the review — not scheduled; #104 ends it with the wizard.

## Verification

- PHPUnit, whole suite: 8517 tests, pass. `make perf-check`: 27 tests, pass. `make lint`: pass. Vitest: 533 tests, pass. All after the last code change, before the sync with #94 and #95. Review, on the synced code: Portal tests and `VocabularyChecksTest` (794 tests) and every part of `make lint` pass; the pages looked at again at 390 and 1440 px. The full suite runs in the pull request's CI.
- `make db-fresh && make seed`: pass, `/health` ok. It restarts the php container, so it kills a test run in the same lane.
- Scripted headless Chrome on `:8004` as the dev manager, at exactly 390×844 and 1440×900: chapter pages 1 to 3, the four screens on a draft and on a location, `/konto`. No sideways scrolling, every target at least 44 px, nothing in the browser log.
- Chapter 1 at 390 px with Tab, arrow keys, Space and Enter only, from the start page to the wizard's «Texte»: all values arrived, the town was chosen from the suggestions, the focus was never behind the bar; the focus ring was looked at on a tile, a row, a field and «Weiter». Enter on a radio and in a field means «Weiter».
- Scripts disabled at 390 px: «Speichern & beenden» on Lage, «Weiter eintragen», then «Weiter» through to the wizard: works.
- Chapter picture on the real page: three frames one second apart differ; with reduced motion forced they are equal.
- Lighthouse on `/konto/eintragen`: performance, accessibility and best practices 100; on the screen `gaeste`: accessibility and best practices 100. `make validate-html` on the start page, chapter page 2, `art`, `adresse`, `gaeste` and `/konto`: no errors.
- Pending for a human: a real phone, a screen reader.
