# #86 konto-form — outcome (2026-12-14)

## Delivered

The manager's editor `/konto/locations/{number}` is one form with fourteen cards, one sticky save bar at the bottom and a leave guard (R-44, T-36). "Grunddaten" (Gäste max. and the read-only name) comes first (R-43, T-35). A new Regionen card lets managers set See / Gegend (stated regions only, S20/D-014). Chip groups with more than 8 options collapse into `<details>` showing "N ausgewählt", in both /konto and /admin (R-48, T-41). Haupt-Art and Lage each have one line of help (R-49, T-42). "Profil zu X % vollständig" at the top lists what is missing, with links (R-48). Haupt-Art, weitere Arten, Lage, Stil and Apéro stay in the Merkmale card (R-42, T-34). /admin and the wizard still use one form per card.

## Interfaces

- Routes: `portal_location` (GET) and `portal_location_save` (POST), both on `/konto/locations/{number}`. They replace the 13 `portal_location_<card>` POST routes.
- `Portal\Form\LocationFormSaver`: binds every submitted card (P-1). It validates the touched cards first (P-2, P-3). It then dispatches them in page order and stops at the first refusal or stale card (P-4). Before each later card it reloads `VenueEdit` and catches up `loadedAt`, and for Regionen also `primary`/`primaryLocked`. It returns `Portal\ValueObject\LocationSaveResult` (`saved`, `failed`, `skipped`, `notSaved()`, `stale`).
- `Portal\Form\LocationForms`: `bindAll()`, `views(VenueEdit, array $bound = [])`, no `action` option.
- `Portal\ValueObject\LocationCard`: P-7 order, new case `Regions` (anchor `regionen`), `route()` removed.
- `Portal\ValueObject\ProfileCompleteness::of(VenueEdit, string $defaultLocale)` with `items()`, `missing()`, `percent()` (rounded down) and `isComplete()`. Each item is a `CompletenessItem` (`code`, `labelKey`, `?card`, `done`).
- `Cms\Form\VenueCardSaver::isTouched()` (public), `Cms\Form\VenueRegionsType` option `staff` (default true), `Cms\Form\TermChoices::COLLAPSE_ABOVE = 8` → `block_prefix: collapsible_choice`.
- Twig: `admin/components/_save_bar.html.twig` (`label`, `dirty_text`, `errors`, `notice`), `admin/form/theme.html.twig` block `collapsible_choice_row`, the `_card_shell.html.twig` `embedded` mode (with `loaded_at`), and `portal/location/_completeness.html.twig`.
- JS: in `assets/js/admin/unsaved-cards.js`, `form[data-unsaved-guard][data-dirty]` is the dirty state. A re-render with `data-dirty` is dirty from the start.
- SCSS: `assets/styles/admin/_save-bar.scss` (one line appended to `admin.scss`), `.field--collapsible` in `_field.scss`.
- Keys: `cms` `terms.help.main_kind`, `terms.help.setting`, `terms.selected`; `editor.card.capacity` now reads "Grunddaten". `portal` `location.saved`, `location.partly_saved`, `location.unchanged`, `location.unsaved`, `location.basics.name`, `location.completeness.*` (incl. a visually hidden `heading`). `admin` `ui.save_bar.*`.
- No migration, table, module, firewall or package.

## How to use it

- Add a /konto card: add a case to `LocationCard` (its position is the page order) and render it through `_card_shell` with `embedded: true, loaded_at:`. `LocationFormSaver` picks it up.
- Add a completeness item: add it in `ProfileCompleteness` and add `portal` `location.completeness.item.<code>` (a unit test checks the catalogue).
- Any other one-form page: put `data-unsaved-guard` on the form and render the save bar as the form's last child.

## Decisions

- P-1 to P-12 of the plan (`.rpi-tracking/plans/2026-12-14/konto-form-plan.md`) stand. D1 to D7 are from research D-042.
- `LocationSaveResult` has a list of skipped cards, so every touched card that was not saved keeps its input after a 422. Undo: merge it into `failed`.
- When nothing changed, the toast is `portal` `location.unchanged` ("Keine Änderungen."), because `cms` `editor.unchanged` needs a card name.
- A failed save reloads the venue, so the untouched cards show what is stored now.
- Trauung and Ausstattung link to the Hochzeit card. The photos threshold is `min(5, photoLimit() ?? 5)`, so Gratis needs one photo.
- "N ausgewählt" counts only the ticked chips, not the empty «Keine Angabe» radio (P-9 said `data|length`).
- The completeness card has only a visually hidden heading, because its progress label says it.
- `useTownCentre` and Enter submit the whole form. Every touched card saves, and the town centre is set as well (P-6).

## Deviations

- The plan put the amenity group at 15 options. The database has 14; it still collapses.
- `VenueCardsValidationTest`, `LocationAddressCardTest`, `SecurityHeadersTest` and `LocationRoutesAccessTest` (`WALKED` 18 → 13) were adjusted for the new form and route. The plan did not name the last three.
- In the leave guard, the `data-dirty` attribute is the state, so there is no on-load scan. The behaviour is the same.
- Phase 5 fixes: the focused textarea is scrolled above the save bar, and the embedded card wrappers are now `div#<anchor>.venue-card` (the nested `_card` section keeps its labelled `h2`), and the completeness card got a visually hidden `h2` — 0 vnu warnings on /konto and /admin (plan's Changes log).
- The save bar sets `scroll-padding-bottom` so a field reached with Tab does not end up under it. The plan did not ask for this.

## Carried forward

- A save that relocates the venue can take up to about 4 s longer (swisstopo timeout). This is accepted and has no cycle.
- Real-phone check of the sticky bar, the leave dialog and the screen-reader output of the bar's live line → owner or human check.
- Dev only: after a redirect, the web debug toolbar covers the save button at 390 px. Not scheduled.
- Minor review findings, not scheduled: a 409 after a saved card hands the stale card a fresh token (millisecond race); the new cms help lines for Haupt-Art and Lage say "deine" to staff too; collapsed chip groups (`details`/`summary`) lose the group name for screen readers and «N ausgewählt» updates only after a save; «Gäste Bankett max.» in the /konto field index still points to the staff card `basics`; no test posts the whole page unchanged on a fully filled venue (idle-card no-write).

## Verification

- `make cs-fix`, `make lint`, `make test` (PHPUnit OK, 8003 tests; Vitest 38 files) and `make perf-check` all pass at d4f8c84; after the Phase 5 fixes `make lint` and `make test` (PHPUnit OK, 8003; Vitest 38 files) pass again at 6e94d17.
- Headless Chromium at 1440 and 390 px on `/konto/locations/61`, with a hand-made `portal_venue_access` row. Checked: the bar sticks; three cards saved in one save («Gespeichert: Grunddaten, Merkmale, Texte.»); completeness went from 81 % to 90 %; Enter saves; the leave dialog appears after a change and after a 422; the collapsible groups work by keyboard; the help lines show; Regionen has See / Gegend only. `/admin/locations/61` at 1440 px: collapsed chips and help show, and each card still saves on its own.
- On `/konto/locations/61`, validate-html found 0 errors. Lighthouse: Accessibility 100, Performance 99, Best practices 100. `make admin-lint` and `make admin-test` (513) pass.
- Pending a human: a real phone (touch, the browser's own toolbars) and a screen reader.
