# #71 profile-by-package — outcome (2026-12-13)

## Delivered

The public profile shows only what the venue's package allows (S19, R-8). This covers the HTML, the JSON-LD, the `.md` twin, the phone endpoint, the list-card photos and the image sitemap. The data is cut once, in `Venues\ReadModel\VenueDetailQuery`, and every rule is a call to `Venues\ValueObject\Package`. Hidden data is not loaded, so it cannot leak into the JSON-LD or the twin.

| | Gratis | Standard | Premium |
|---|---|---|---|
| Photos | 1 | 25 | all |
| PDFs | 0 | 3 | all |
| Contact (phone, e-mail, website, Instagram, contact person) | hidden | shown | shown |
| Rooms, FAQ, Google stars, team languages, corkage | hidden | shown | shown |
| "Ähnliche Locations" | shown | hidden | hidden |

The inquiry form stays on every profile. From Standard on, the website link has no `nofollow`. The back office and `/konto` still show everything. A one-line notice on the cards and pages tells staff and managers what the package hides. Three demo venues show each package, and a test proves that a package change reaches the cached profile.

## Interfaces

- `VenueDetail`: `bool $acceptsInquiries` and `?string $email` replace `inquiryEmail`; there is also `hasContact()`. `VenueDetailQuery` has the private constants `STANDARD_FIELD_GROUPS` (Language) and `STANDARD_FIELD_TERMS` (`amenity.corkage`). `phone()` returns null for a package without contact, so the endpoint answers 404.
- `Search\ReadModel\ListingQuery::photos()` takes a limit per venue (`unnest` of ids and limits). Only numbers from `Package` reach the SQL.
- `Venues\ReadModel\VenueSitemapQuery` lists gallery photos up to `photoLimit()`, and room photos only when `showsRooms()`.
- Partial `templates/admin/cms/venue/_package_notice.html.twig` (`package` may be null; subjects `photos`, `documents`, `rooms`, `contact`, `faq`, `google_rating`, `languages`) and the keys `cms` `package_notice.*`. It renders one `<p class="form-hint package-notice">`, and only when something is hidden or limited.
- `Cms\Form\VenueCardType::buildView()` sets `form.vars.package` on every editor card. Cards with a line: Hochzeit (`languages`: the Language and Amenity groups live there), Kontakt, FAQ, Google.
- `src/Story/ProfilePackagesStory.php` (loaded by `AppStory`, after `RegionsStory`): `paketprobe-gratis|standard|premium` (numbers 62–64 after `make seed`).
- No migration, no route, no new package.

## How to use it

- A new visibility rule: add a method to `Package`, then cut the data in `VenueDetailQuery::detail()`. Never compare a package value in a template or in SQL.
- A new back-office notice: add a subject branch to `_package_notice.html.twig` and a `package_notice.<subject>` key. A card reads `form.vars.package`; a page passes `venue.package` (`VenueHeader`).
- Look at the rules: `/location/paketprobe-{gratis,standard,premium}` after `make seed`.

## Decisions

- D1–D16 from the research (`.rpi-tracking/research/2026-12-13/profile-by-package-research.md`):
  - The gate is in the read model (D1).
  - The photo limit counts gallery photos only; room photos follow their rooms (D2).
  - A hidden PDF can still be opened by its direct URL. The limits hide content and never delete it (D14).
  - Previews in the CMS and `/konto` show the package view (P3).
- **Merge rule with #70:** #70 has not landed, so #71 created `_package_notice.html.twig` with its own subjects. Whichever of #70 and #71 lands second merges the two subject lists in that file. The conflict is mechanical: keep both sets of branches and both sets of keys.
- S1-D1..D5 (changes log, session 1): `photos()` needs no flag; the Standard fields are two constants; the twin's inquiry line shows only with `acceptsInquiries`; tests of a now-hidden item point at another venue.
- S2-D1: `buildView()` is on the abstract `VenueCardType`, not on three subclasses. To undo, move it to the card types.
- S2-D2: the showcase story loads after `RegionsStory`, so every existing demo number stays the same. It assigns regions to its own venues.
- S2-D3: the cache test dispatches `ChangeVenuePackage` instead of posting the card. `VenuePackageCardTest` already covers the card POST.
- S2-D4: added a `faq` notice on the "Häufige Fragen" card, which the plan did not list. The UI check showed that Gratis hides the FAQ and the card said nothing about it.
- Rework (review F-m4): the `.md` twin shows the Kontakt heading when the venue takes inquiries, so a Gratis twin's inquiry link sits under Kontakt, not under Standort.

## Deviations

- The plan named six notice subjects; there are seven (S2-D4).
- `buildView()` is on the base class, not on three types (S2-D1).
- One `sed` edit was made under `.claude/rules/`, against L-3. It changed one word in the #71 note of `module-cms.md`.
- Session 2 put the `languages` line on the Merkmale card on a false premise; the rework moved it to Hochzeit, as plan Step 7.3 said (review F-M1).

## Carried forward

- Whether paid packages show the contact person: product owner.
- New «Ausstattung» Standard fields get their gate in #79. Prices and wedding packages are #77; map pins are #73.
- D14: a hidden PDF can still be opened by its direct URL (accepted).
- Minor, not scheduled: the Gratis hero still shows "Bilder ansehen", which opens a gallery with one photo.
- Not covered by an automated test: the notice on the `/konto` photos page. It renders the same partial, and the `/konto` contact card is tested.
- Not scheduled (review notes): search filters on rooms/area/height still match Gratis venues, so hidden room facts can be guessed from results; a Gratis home hero may use a non-cover photo.

## Verification

- Session 2:
  - `make cs-fix` 0, `make lint` 0, `make test` 0 (PHPUnit OK, 6716 tests; Vitest 34 files), `make perf-check` 0 (24 tests).
  - After the `faq` notice: affected tests OK (38), and `make lint` 0.
- Rework (session 3, review F-M1, F-m1, F-m2, F-m4): `make cs-fix` 0, `make lint` 0, `make test` 0 (PHPUnit OK 6716 tests, Vitest 34 files), `make perf-check` 0 (OK 24).
- Session 1 gates: see `.rpi-tracking/reports/c71-impl.md`.
- `make db-fresh && make seed` 0. The curl counts match the table above.
- Headless Chrome (CDP, exact viewport) at 390 and 1440 px:
  - The three Paketprobe profiles, `alpstube-seeblick` and `/locations?q=Paketprobe`: no layout break and no horizontal overflow.
  - Back office at 1440: `/admin/locations/62` shows 4 notices (Hochzeit, Kontakt, FAQ, Google; `VenuePackageNoticeTest` reads them per card), and `/fotos`, `/raeume`, `/dokumente` one each. Premium: none.
  - Screenshots: `.rpi-tracking/impl/ui/`; notes: `.rpi-tracking/impl/phase-10.md`.
- `make validate-html`: 0 errors on the three profiles, `/admin/locations/62` and `/admin/locations/62/fotos`.
- `make lighthouse URL=/location/paketprobe-gratis`: Performance 99, Accessibility 100, Best Practices 100, SEO 69. The SEO score is low only because dev sends `X-Robots-Tag: noindex` on every page. LCP 1.6 s, CLS 0.
- Pending for a human: the `/konto` notices on a real screen; the back office at phone width; a keyboard walkthrough.
