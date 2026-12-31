# #104 entry-finish — outcome (2026-12-31)

## Delivered

Chapter 3 of the entry flow in `/konto`: Gastgeber und Kontakt (with the hosts' photo), Paket and Übersicht. The Übersicht lists every point with its value or «fehlt» and submits the location. The old wizard is gone; its addresses redirect into the flow. An entry begun in the wizard opens at its first screen without a value.

## Interfaces

- **Routes:** `portal_entry_screen` opens `kontakt`, `paket`, `uebersicht`. `OldEntryUrlController` (GET, 302): `/konto/locations/neu` → `portal_entry_start`, `/konto/locations/{number}/einrichten[/{step}]` → `portal_entry`. The wizard's routes are gone.
- **Table:** `portal_submissions.requested_package` (`standard`, `premium` or NULL, with a CHECK), `Version20261231210014`.
- **Command:** `Portal\Command\RememberPackage(venueNumber, ?Package)`; it updates a row and never creates one.
- **Services:** `Portal\PackageWish::request()` → `PackageWishOutcome` (decides, sends, stores); `Portal\LocationSubmission::submit(VenueEdit, PortalIdentity)` (command, both mails, event).
- **`Portal\ValueObject\EntrySummary`:** `of(VenueEdit, locale, ?Package)`, `rows()`, `firstEmpty()`; the rows are `EntrySummaryRow`.
- **Event:** `PackageRequested` has a last argument `?string $venueId`; the CRM then books on that venue's company.
- **Forms:** `EntryContactData`/`Type`, `EntryPackageData`/`Type`; `EntryForms::forVenue()` takes the account's e-mail, new are `package()` and `submission()`.
- **Templates:** `templates/portal/entry/{kontakt,paket,uebersicht}.html.twig`; `_layout.html.twig` has a block `next_label` and allows a page without a form.
- **Texts:** `entry.screen.{contact,package,overview}`, `entry.summary.*`, `entry.chapter.search_link` in domain `portal`.
- **Removed:** `EntryScreen::BUILT`, `WizardStep`, `WizardForms`, `WizardController`, `NewLocation*`, `templates/portal/wizard/`, the parameter `submit_label` of the venue cards.

## How to use it

- **Link to an unfinished entry:** always `portal_entry`; it knows where to go on.
- **A new screen or point:** a case in `EntryScreen`, and a row in `EntrySummary`. `EntrySummaryTest` fails when a `VenueEdit::MISSING_*` code has no row.
- **Submitting from elsewhere:** `LocationSubmission::submit()`.

## Decisions

- **P1: a claimed location stores no package wish** (D-059). There "once" is not remembered: choosing a paid package again sends again, at most 5 an hour. Undo: create the row in `RememberPackageHandler`.
- **P2: every old step leads to `portal_entry`**, `pruefen` too. Undo: a branch in `OldEntryUrlController`.
- **P3: over the limit the Paket screen answers 429, a failed mail 503**, both on the form, with the texts of the price page.
- **P4: the draft argument of `CreateOwnLocation` stays optional**; three tests use it without one.
- **P5: an unknown gap code is no longer refused**; a test proves instead that every code has a row.
- **P6: after adding or removing the hosts' photo the manager stays on the screen**, and the typed fields are saved. The fields are saved before the photo, because the photo changes their stale token.
- **P7: submitting lives in a service**, not in `EntryController`.
- The Adresse screen counts as empty without a street or a town.
- The page says that staff review the entry, not «sofort sichtbar» as the preview does.

## Deviations

- No round placeholder while there is no hosts' photo, and its row says «fehlt» like every other (preview: «freiwillig, noch keines»). No polish (S25).
- A file chosen together with «Foto entfernen» is ignored and does not count for the upload limiter.
- The 429 of the Paket screen has no `Retry-After` header, unlike the price page.
- Five dead test files of the wizard were deleted by the CTO after the owner's yes (O-18).

## Carried forward

- `docs/product.md:38` still says "a short wizard" (product owner).
- The overview's Schema cell of #104 should name `portal_submissions` (CTO).
- The review queue does not show the package asked for; the notice and the CRM carry it. Not scheduled.
- The Übersicht prints the phone number as stored (`+41411234567`). Not scheduled.
- Review, minor, not scheduled: (1) a screen of the flow carries no stale token (since #97), so a page left open overwrites its own fields where the wizard answered 409; (2) five assertions of the old wizard tests are weaker or gone, though the behaviour was checked by hand (canton field hidden by default, the texts for an unknown town and for a name without letters, the name in the list of existing locations, the upload address of the photo island); (3) `module-portal.md:62` still names the removed route `portal_locations_new`, now `portal_entry_start`.

## Verification

- `make lint`: pass (its four parts run side by side after the deletion of the five files). Vitest: pass.
- PHPUnit: all Portal and Integration/Crm classes and ten CMS card classes in parallel mode, 1702 tests; the one error was the dead `WizardStepTest`, deleted since. After the last changes `EntryContactTest`, `RecordPackageRequestTest`, `RecordPackageRequestListenerTest`: 30 tests, pass. **The full suite is left to the CI of the pull request** (L-11).
- Headless Chrome on fresh demo data, port 8003:
  - F-1 at 390 px through all 13 screens (`kontakt` to `paket` first at 1440 px) to a submitted entry; staff rejected it, the mail's link opened the Übersicht with the reason, it was sent again by keyboard and accepted; every mail in Mailpit. No horizontal scroll.
  - F-2: «Speichern & beenden» on Essen, log out and in: «Weiter eintragen» points to `portal_entry`, which opened Essen.
  - Keyboard alone at 1440 px: `kontakt`, `paket` and `uebersicht`; Enter means «Weiter», arrow keys choose the package, focus visible. At 390 px the focus on `kontakt` is never behind the bar.
  - JavaScript off at 390 px: photo added, removed and kept by «Weiter», package changed, refusals and submitting.
  - Premium: one notice, one entry and one task on the location's company in the CRM; the location stays Gratis; «Weiter» again sends nothing.
- That check found one bug, fixed: a stored hosts' photo covered the contact form at full size (`_entry.scss`).
- `make validate-html` on the three screens: no errors. Lighthouse: accessibility and best practices 100; performance 87, 86 and 65 in dev mode with three other lanes busy, so no measure (warm, the Übersicht answers in 0.25 s like the others). SEO 58 because of `noindex`. `admin.css` 17,466 bytes gzipped.
- Pending for a human: a real phone.
