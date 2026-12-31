# #100 entry-content — outcome (2026-12-31)

## Delivered

Chapter 2 of the entry flow in `/konto` without Fotos: the screens Trauung, Ausstattung, Essen, Stil and Text. They follow chapter page 2, save on the unpublished location, resume like chapter 1, and each can be left empty. The first four are chips to tap. Essen has «Alles möglich», which ticks the ten diet codes. Stil takes at most three words. Text opens with a proposal made from Art, Lage, Stil and the guest number, with a counter up to 160 characters. After Text the flow hands over to the old wizard at its first gap (Fotos for a new location).

## Interfaces

- **Routes, tables, commands:** none new. The screens open under `portal_entry_screen` (`/konto/locations/{number}/eintragen/{trauung|ausstattung|essen|stil|text}`).
- **`Portal\ValueObject\EntryScreen::BUILT`:** five more cases, one per line.
- **`Portal\Form\EntryTermsData`, `EntryTermsType`** (option `groups`): one pair for the four chip screens. `EntryForms::TERM_GROUPS` says which term groups a screen shows. `EntryTermsType::MAX_STYLES` = 3.
- **`Portal\Form\EntryTextData`, `EntryTextType`:** the German short text (`summary`).
- **`Portal\Form\EntryTextProposal::forVenue(VenueEdit): ?string`:** the proposed text; without the guest sentence if it would be longer than 160 characters, null if even the first sentence does not fit.
- **Templates:** `templates/portal/entry/{trauung,ausstattung,essen,stil,text}.html.twig` and `_chips.html.twig` (`field`, `legend`, `legend_visible`, `all_values`).
- **Texts:** `entry.screen.{ceremony,features,food,style,text}`, `entry.proposal.*`, `entry.field.summary` in domain `portal`; `portal.entry.too_many_styles` in `validators`.
- **Styles:** `.entry-chips` and `.entry .chip-check` in `assets/styles/admin/_entry.scss`. The back office keeps its 32 px chips.

## How to use it

- **#101 (Fotos):** add `self::Photos` between `Food` and `Style` in `BUILT`. In `EntryScreenTest` exactly two lines change: `Food->next()` and `Style->previous()`. In `EntryVenueFlowTest` `essen` then leads to `fotos`. Fotos has no card data, so it branches in `EntryController::screen()`.
- **#104 (chapter 3):** `Text->next()` is null today, and that is the hand-over to the wizard it removes.
- **Another chip screen:** one line in `TERM_GROUPS`, one in `forVenue()`, a template that includes `_chips.html.twig`.

## Decisions

- **The Text screen is the short text, 160 characters**, not the long description. Undo: another property in `EntryTextData`.
- **Ausstattung also asks `amenity`** (Übernachtung, Parkplätze, Tanzfläche …) beside Umgebung, Technik and Infrastruktur; confirmed by the CTO (D-055). Undo: `TERM_GROUPS` and the loop in `ausstattung.html.twig`.
- **A tick taken away clears its stored number** (Zapfengeld, rooms, parking), because the handler would tick it again or refuse the save. Undo: `EntryTermsData::cards()`.
- **All codes of a group are shown**, in the order of the vocabulary. Undo: filter in `EntryTermsType`.
- **More than three words stored by the old wizard** are all shown, and the screen asks to untick; nothing is dropped silently. The limit is the screen's only (R-75). Undo: `MAX_STYLES`.
- **The proposal is stored with «Weiter» even if untouched**, because the manager has seen it. A manager who empties the field leaves it empty; the next visit proposes again. Undo: `EntryForms::text()`.
- **The Stil words stand after a colon** («… am See: romantisch und elegant.»), because three of them cannot be inflected. Undo: `entry.proposal.sentence_words`.

## Deviations

- `OnboardingWalkTest` walks the five new screens; the plan had not listed it.
- No other deviation from the plan, the settled decisions or the design.

## Carried forward

- Fotos — #101. Chapter 3 and the end of the wizard — #104.
- A ticked chip turns bold and so a little wider, which can move the chips after it; the back office does the same — not scheduled.
- Minor review findings, not scheduled: without scripts the hint on Essen names «Alles möglich» although the button stays hidden; `EntryController::urlAfter()` still has a branch for a chapter 2 with nothing built, which #104 can drop with the hand-over.

## Verification

- `cs-check`, `phpstan`, `lint-translations`, `admin-lint`: pass. Touched test classes and their neighbours in the flow (217 tests): 214 passed at once, the 3 of `OnboardingWalkTest` after its change. No code changed after that. The full suite runs in the pull request's CI (L-11).
- CSS, compiled and `gzip -9`: `admin.css` 16 968 of 30 720 bytes, `app.css` (not touched) 19 353 of 25 600; as in the two budget tests, the first with and the second without the dev source map. `make perf-check` itself runs in CI.
- Scripted headless Chrome on `:8004` as the dev manager, from «Neue Location» («Schloss Seeblick», Schloss, am See, 150) to the wizard, at 390×844 and 1440×900: no sideways scrolling, every target at least 44 px, the last chip or field ends at least 48 px above the bar.
- Keyboard at 390 px: Tab, Space and Enter reach and work the chips, «Alles möglich» and «Weiter»; Enter on a chip means «Weiter»; no focus behind the bar; the focus ring was looked at on a chip and on the button.
- «Alles möglich» ticked exactly the ten diet codes of 19 and stayed on the page. A fourth word: 422, the sentence tied to the fieldset, four ticks kept. The proposal read «Schloss Seeblick ist ein Schloss am See: romantisch und elegant. Hier feiern bis zu 150 Gäste.» (94 / 160). At 177 characters the counter turned red and the save was refused with a sentence.
- Scripts disabled at 390 px: the same five screens, «Speichern & beenden» on Stil, resume on Stil with its tick, then to the wizard; «Alles möglich» stays hidden.
- Browser log: nothing but the two 422 answers provoked above.
- `make validate-html` on the five screens: no errors. Lighthouse on `ausstattung` and `text`: accessibility and best practices 100 (performance 75 and 86, dev mode with other checks running beside it, so no measure).
- Pending for a human: a real phone, a screen reader.
