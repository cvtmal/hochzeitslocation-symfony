# #70 venue-form-prices — outcome (2026-12-13)

## Delivered
Staff (`/admin`) and location managers (`/konto`) can now enter and change a venue's prices (Saalmiete von–bis, Menü ab pro Gast, Mindestumsatz, in Rappen), its Hochzeitspakete (up to 20), the three answers, a video link (YouTube or Vimeo only) and its Partner-Dienstleister (up to 30). The editor has four new cards for this, after "Hochzeit". A menu price sets the Preisniveau (< CHF 120 moderate, 120–200 medium, > 200 exclusive). Without a menu price, the hand-set level stays. Every value is stored whatever the package. A card only says what the package hides in the profile, and it never refuses to store a value (S19). The content format, the folder import and the demo data carry the new fields too. Nothing is shown on the public profile yet (#77).

## Interfaces
- **Migration `Version20261213055702`:**
  - `venues` gets `room_rent_from_rappen`, `room_rent_to_rappen`, `menu_from_rappen`, `minimum_spend_rappen` (BIGINT) and `video_url`.
  - `venue_translations` gets `answer_unique`, `answer_photo_spot`, `answer_tip`.
  - New tables `venue_wedding_packages` (title, price_rappen, price_unit, content, min_guests, position 1–20) and `venue_partners` (category, name, website, position 1–30), with CHECKs on every limit.
- **Venues:**
  - `Venue::changePrices()`, `changeVideo()`, `changePriceLevel()`; all three go through the private `settlePriceLevel()`.
  - `PriceLevel::forMenuPrice()`, `PriceUnit`, `PartnerCategory` (the seven `term.vendor.*` labels), `VideoLink::fromInput()`.
  - `VenueTranslation::answerQuestions()`, `WeddingPackageSet`, `PartnerSet` (replace the whole list, with a flush between delete and insert).
  - Commands `ChangeVenuePrices`, `ChangeVenueWeddingPackages`, `ChangeVenueStory`, `ChangeVenuePartners`, all auditable. `ChangeVenueWeddingFacts` no longer carries `priceLevel`.
- **Cms:**
  - `VenueCard::{Prices,WeddingPackages,Story,Partners}`, with routes `admin_locations_{prices,wedding_packages,story,partners}` (`POST …/{preise,hochzeitspakete,fragen-video,partner}`).
  - `Form\FrancsType`; `Venue{Prices,WeddingPackages,Story,Partners}{Data,Type}`, row forms `Venue{WeddingPackage,Partner}Row{Data,Type}`, `VenueLocaleStory{Data,Type}`.
  - `VenueEdit` gains the amounts, `videoUrl`, `weddingPackages`, `partners`; `VenueEditTranslation` gains the answers.
  - Templates `_card_{prices,wedding_packages,story,partners}.html.twig` and `_package_notice.html.twig`.
- **Portal:** `LocationCard::{Prices,WeddingPackages,Story,Partners}`, with routes `portal_location_{prices,wedding_packages,story,partners}`. The editor now has 11 cards; the wizard is unchanged.
- **Content format:** the `prices` object holds the four amounts; `video`, `wedding_packages` and `partners` are top-level; the answers sit per locale (`docs/content-format.md`, `docs/content-format.schema.json`).
- **Strings:**
  - `cms`: `editor.card.*`, `prices.*`, `wedding_packages.*`, `story.*`, `partners.*`, `history.command.ChangeVenue{Prices,WeddingPackages,Story,Partners}`.
  - `package_notice.{prices,wedding_packages,partners,video,row_hidden}`.
  - `validators`: `cms.venue.*` (price, room_rent, position, min_guests, wedding_package, partner, video.host).

## How to use it
- #77 reads the new columns and tables for the public profile. Ask the `Package` methods (`showsPrices()`, `weddingPackageLimit()`, `partnerLimit()`, `showsVideo()`) what to show.
- `templates/admin/cms/venue/_package_notice.html.twig` takes `{package, subject}`, with subject `prices|wedding_packages|partners|video`. **Merge with #71:** #71 creates the same file with seven subjects of its own. The subjects and keys of #70 are exactly the ones listed above (`package_notice.{prices,wedding_packages,partners,video,row_hidden}`). #70 landed second and merged both: #71's seven subjects keep the `package-notice` class and the `{% if package %}` guard, #70's four keep `venue-card__hint`.
- For list editing without JS, follow `VenueWeddingPackagesType`: a fixed set of row children (stored rows + 3 blank ones), a position number per row and a remove checkbox. It does not use `CollectionType`.

## Decisions
- **Story labels in "du":** "Was ist an deiner Location einzigartig?" and "Dein Tipp für Paare". Scope R-13's "bei euch" / "Euer" is forbidden by `.claude/rules/i18n.md`. Undo: change two `cms` keys.
- **Notice wording:** the notices end with "Gespeichert bleiben sie trotzdem." rather than "Sie bleiben gespeichert.", so a manager does not read it as the formal "Sie".
- **`FrancsType` takes digits only:** plain `IntegerType` silently turned "1,5" into a whole number. The field carries no `min` attribute; `min` is invalid on a text input.
- **Form error keys live in `validators`, under `cms.venue.*`,** as the repo's other card errors do. The plan had them in `cms`.
- **Handler list errors show at card level:** the handlers name the fields `packages` and `partners`, but the forms' list child is `rows`. Undo: rename the child.
- **Pill on every hidden row:** the "im Profil verborgen" pill marks every row at or past the package limit, blank rows included. On a Gratis venue, every row gets it.
- **Session 1 decisions:** partner categories reuse the `term.vendor.*` labels; the sets delete through `$em->remove()`; the content reader refuses a blank title or name and a per-guest price above CHF 10'000.

## Deviations
- The row SCSS is in the module partial `assets/styles/cms/_venue-editor.scss`, not appended to `admin.scss`.
- A blank row with "remove" ticked counts as a change: one audit row, the list unchanged.
- Handlers always `close()`, so saving an unchanged list still moves `updated_at` and `cms_edited_at`. The rows themselves are untouched.

## Carried forward
- CSP `frame-src` for YouTube and Vimeo embeds: #77.
- Budget filter on `menu_from_rappen`: #78.
- The `vendor` term checkboxes overlap with the partners: #83.
- The `/konto` wizard has no step for the new cards: #86.
- The dev manager has no venue after `make seed`. The walk used an access row added by SQL; seed one in a portal cycle (not scheduled).
- Story answers stored in a locale that is not enabled would be cleared on save, as the Texte and Hochzeit cards already do. No venue is affected while only `de` is enabled (not scheduled).
- The Hochzeitspakete card is about 2750 px tall and its rows have no divider (UX, not scheduled).
- Review minors (not scheduled): `VideoLink` accepts the YouTube playlist path `/embed/videoseries` as a video id; a row ticked "remove" is still validated, so bad input in it blocks the save with a 422.

## Verification
- **Full gate:** `make cs-fix` (0 files changed), `make lint` exit 0, `make test` exit 0 (PHPUnit OK, 6897 tests; Vitest 34 files, 472 tests), `make perf-check` exit 0.
- **After the B1 and wording fixes:** `make cs-fix` and `make lint` exit 0, and the phpunit folders `tests/Application/Cms`, `tests/Integration/Cms`, `tests/Application/Portal` and `tests/Unit` pass. `make test` was not rerun as a whole.
- **Lighthouse Accessibility:** 100 on `/admin/locations/57` and on `/konto/locations/31`.
- **`make validate-html`:** no errors on either page, after the `min` attribute was removed from `FrancsType`.
- **`make admin-lint`, `make admin-test`:** exit 0.
- **Screenshots and keyboard (headless Chromium, because the Chrome extension was not connected):**
  - Screenshots at 1440 and 390 px: the four cards share the Hochzeit card's skeleton, and nothing overflows.
  - Keyboard Tab pass: every control is reached in visual order, with a focus ring.
- **Done-when walk on :8004** (forms posted with curl and the dev login, then checked in the DB):
  - Staff filled every field on venue 57.
  - A menu price of 250 gives Exklusiv.
  - Venue 5, without prices, keeps its level.
  - An example.com video is refused with "Nur Links von YouTube oder Vimeo.".
  - The dev manager changed a price, a package row and a partner on venue 31; the audit rows say `portal_user`.
- **Pending human verification:** a look in real Chrome and a screen-reader pass.
