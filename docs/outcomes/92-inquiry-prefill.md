# #92 inquiry-prefill — outcome (2026-12-31)

## Delivered

The scroll-along card of a venue page has two optional fields from 1024 px up, «Wunschtermin (optional)» and «Anzahl Gäste (optional)» (R-57, GH-24 point 5). Its button «Verfügbarkeit prüfen» copies both into the inquiry form and jumps to it. An empty card field leaves the form as it is. Without JS, below 1024 px, on the confirmation page and for a venue without an inquiry form there are no fields. The page stays cached and the same for everyone.

## Interfaces

- `templates/venues/detail/_actions.html.twig`: two `div.venue-actions__field[hidden]`, only if `venue.acceptsInquiries`. The inputs have no `name` and belong to no form; `data-prefill` holds the id of the form field that gets the value (`inquiry_eventDate`, `inquiry_guests`).
- `assets/js/share.js`: for each `[data-prefill]` whose target exists, removes `hidden` from the field's parent and copies the value when `.venue-actions__primary` is clicked.
- `assets/styles/venues/detail/_actions.scss`: `.venue-actions__field`.
- Translations, domain `venues`: `detail.actions.event_date`, `detail.actions.guests`.
- No route, table, migration, command, setting or PHP class changed.

## How to use it

- Another field for the card: copy one of the two blocks and put the form field's id into `data-prefill`. No script change is needed.
- `InquiryFormRenderingTest` pins the two ids; renaming a field of `InquiryType` means changing `data-prefill` too.
- The issue comment for GH #24 (point 5) is `docs/outcomes/comments/92-gh-24.md`.

## Decisions

- The script stands in `share.js`, not in a file of its own: the page had 132 bytes of its 15 KB JS budget left and a new file costs about 300. Undo: move the block once the budget has room.
- Only the card's button copies; plain scrolling to the form does not.
- A filled card field replaces the form's value, an empty one changes nothing.
- The card checks nothing: the form and the server already check date and guests.

## Deviations

None from the plan or the settled decisions.

## Carried forward

- JS budget of the venue page: 15,338 of 15,360 bytes. A later script there needs savings first; `.claude/rules/module-venues.md` says so.
- The card is about 177 px taller. At 1440 × 900 its button ended at 845 px on load and now ends at about 1022 px, below the fold; «Location merken» stays above it, and the whole card is in view once it sticks. Not scheduled.
- Seen, not from this cycle: the heart in the card's Merken button has the button's own pink from 1024 px, so it cannot be seen until the venue is saved. Not scheduled.

## Verification

- `make cs-fix`, `make lint`: pass. `AssetBudgetTest` (23 tests): pass.
- Not run locally (L-11), left to the pull request's CI: everything else, above all `InquiryFormRenderingTest` (one new test, two extended), `VenueDetailControllerTest`, `PublicCacheHeadersTest`, `TranslationCompletenessTest`, `PublicCopyAddressTest`.
- `make validate-html` on `/location/gasthof-kirschgarten`: no errors. `make lighthouse`: performance 99, accessibility 100, best practices 100, SEO 69 (dev pages are `noindex`).
- Headless Chrome, same page:
  - 1440 px: date and "80" from the card stand in the form after the button, URL ends in `#anfrage`, form in view; "50" in the form survives an empty card; JS off shows no fields; CLS 0.003.
  - Keyboard at 1440 px: Merken, date, guests, button, each with a visible focus; Enter copies and jumps.
  - 1024 × 768: the fields fit the card, the date is not cut, the stuck card ends at 617 px. 1023 px: no fields.
  - 390 px: no fields; the screen is pixel-identical with and without the new markup.
  - Confirmation page after a sent inquiry: no fields, no script error. `/location/kulturscheune-wiesental`: no fields in the HTML.
- Pending for a human: nothing.
