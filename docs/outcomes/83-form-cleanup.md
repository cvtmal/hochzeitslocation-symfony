# #83 form-cleanup — outcome (2026-12-13)

## Delivered
Every field the form tab lists under «Gestrichen» (CSV lines 100–114) is gone from schema, editor, import, exporters, public pages, search and demo data, and its stored data was deleted, re-keyed or merged by one migration (M1) with a runbook. Grill, Party, Mobiliar, Catering and Parkplätze each exist once. Rows 14, 16, 17, 20, 33, 39, 41, 45, 46, 54, 60 and 80 have the tab's shape (Kurztext 160, catering as one choice, Zapfengeld / Zimmer / Parkplätze as tick + number, Tageslicht per room, usage single choice). Row 96 «Häufige Fragen» is a free list of up to 20 question/answer entries (M2), edited on /admin and /konto, shown after the generated FAQ on Standard/Premium profiles and in FAQPage JSON-LD and the Markdown twin. `FormAreas::PENDING` holds only #85's rows.

## Interfaces
- Migrations: M1 `migrations/Version20261213180346.php` (prints 89 `#83 pre:` lines, DO $$ postconditions, `down()` restores positions and dropped columns, not deleted data); M2 `migrations/Version20261213201510.php` (`venue_faq_entries`).
- Columns: `venues.catering` VARCHAR (4 values, `chk_venues_catering`), `venues.corkage_rappen` BIGINT, `venues.overnight_rooms` INT, `venues.parking_spaces` INT, `venues.parking_free` BOOL, `rooms.daylight` BOOL. Dropped: rooms' own min/max and apéro-min capacity, seminar/concert seating, `height_m`, `floor_material`, `venues.max_room_height_m`, the struck term codes and groups `suitable_for`, `furniture`, `vendor`.
- Table `venue_faq_entries` (venue_id FK CASCADE, position 1–20 unique per venue, question ≤200, answer ≤1000, not blank).
- Venues: entity `VenueFaqEntry`, `FaqEntrySet` (max 20, replaces the list), command `ChangeVenueFaqEntries` + handler (audited), `VenueRows::faqEntries()`, `VenueRuleViolation::{parkingFreeWithoutParking,moreThanOneUsage,tooManyFaqEntries,faqEntryIncomplete}`; read model `DetailFaqEntry`, `VenueDetail::$faqEntries`, `VenueDetail::daylight()`.
- Editor: card `faq` (`VenueCard::Faq`, `LocationCard::Faq`, anchor `haeufige-fragen`, routes `admin_locations_faq`, `portal_location_faq`, forms `VenueFaqEntriesType`/`VenueFaqEntryRowType`, template `admin/cms/venue/_card_faq.html.twig`); wedding card fields `catering`, `corkageChf`, `overnightRooms`, `parkingSpaces`, `parkingFree` (radio); usage radio via `TermChoices::add(…, multiple: false)`; rooms island: Tageslicht yes/no/unknown, removed keys answer 422.
- Search: `SearchCriteria::ALIAS_CODES` keeps `amenity[]=external_caterers` (→ `catering IN ('in_house_or_own','own_only')`).
- Content format: removed `faq`, `capacity.seated`, `opening_hours`, `capacity_note`, `terms.{suitable_for,furniture,vendor}`, room height/floor/seminar/concert keys; new `catering`, `rooms[].daylight`, `prices.corkage`, `overnight.rooms`, `parking.{spaces,free}`, `faq_entries` (list, max 20); `terms.usage` maxItems 1.
- Runbook: `docs/operations.md` § Form cleanup (#83) (count queries labelled as M1's pre lines, Neon branch before the deploy); #83 named in the deploy step's non-additive exceptions.

## How to use it
- New editor field: add a `FormAreas` row (`src/Cms/ValueObject/FormAreas.php`) or `FormAreasTest`/`StruckFieldsTest` fail; `PENDING` now only names #85.
- Own FAQ entries reach every FAQ consumer through `venue_faq()` (`VenueFaqExtension`); extend there, not in a template.
- Catering checks go through `Catering::allowsOwnCaterer()` (pinned to `ListingSql::OWN_CATERER` by ListingQueryTest).

## Decisions
- P-1…P-11 of the plan stand (`.rpi-tracking/plans/2026-12-13/form-cleanup-plan.md`); research G1 (tab wins), G2 (tick stays, number added), G3 (lengths shrink for new input only).
- `parkingFree` is a Ja/Nein/Keine Angabe radio, not a checkbox: a checkbox turns a stored false into unknown on every save.
- Import refuses a corkage/overnight/parking number without its amenity tick (the CMS card ticks automatically instead).
- Daylight is a detail row from rooms, outside `venue_faq()`/FAQPage; corkage is Standard-gated like its tick.
- FAQ list: no locale column (packages and partners have none); stored whatever the package, shown only where `Package::showsFaq()`; the card reuses the `_package_notice` faq branch and `package_notice.faq`. A content folder without `faq_entries` empties the list (as packages). Exporters do not write `faq_entries` (they do not export packages either).
- Wix «Mobiliar» is not mapped to `service.furniture_included` (the owner export does not own `terms.service`); it goes to the report.
- Undo: M1/M2 `down()` restore the schema; deleted data only from the owner's Neon branch.

## Deviations
- Plan P-8 said checkbox for `parkingFree` (see Decisions). M1: apéro CHECK re-added for max only; NULL `capacity_min` stays NULL; `crm_companies` added to LOCKED.
- Room cards show the first seating range; capacity row label «Kapazität».
- Answers on the detail page now render line breaks (`nl2br`), generated answers included.

## Carried forward
- Owner: run the runbook's read-only counts and make the Neon branch before deploying (M1 is not additive).
- Owner: a later content import overwrites what M1 carried (appended description paragraphs, seated→max, CRM legal_name) for folders that changed and are not `cms_edited`; the runbook names it.
- The runbook's count queries were never run against production-shaped data; `FormCleanupMigrationTest` covers M1 on fixtures.
- Rows 7, 83, 84 and `amenity.public_transport` → #85. Rows 94/95 → CTO/owner. Parsing parking numbers out of `parking_text` → not scheduled.
- Review minors (not scheduled): FAQ card no-op save audits; FaqCardTest lacks over-long and /konto saves; md twin blank line after Parkplätze; owner mapper never yields `service.furniture_included`/`fixed_partner`; number keys need the export-owned tick; StruckFieldsTest/FormAreasTest gaps (empty card list, RoomType, stale ALLOWLIST); M1 `btrim` spaces only, `down()` position >1000 for unknown codes; runbook lists without slugs.
- The demo seed grants the dev manager no venue, so `make lighthouse PORTAL=1` on a /konto edit page needs a hand-made `portal_venue_access` row → not scheduled.

## Verification
- `make cs-fix` 0, `make lint` 0 (PHPStan 0), `make perf-check` 0; `make db-fresh && make seed` 0; `/health` OK on :8001.
- `make test` exit 0: PHPUnit OK (7890 tests, 103163 assertions), Vitest 494 passed.
- `make validate-html` 0 errors on /location/gasthof-sonnmatt, /location/schlossgut-lindenegg, /admin/locations/3 (ADMIN=1), /konto/locations/3 (PORTAL=1). `make lighthouse`: detail page and /admin editor 100/100/100 (perf, a11y, best practices); SEO 69/58 only from `is-crawlable` (dev noindex).
- Headless Chrome (DevTools protocol, 390 and 1440 px): /admin/locations/3 (FAQ card, Hochzeit card with catering/corkage/parking fields), /konto/locations/3 (FAQ card), /location/gasthof-sonnmatt (Standard: own entries after generated ones, in JSON-LD, Tageslicht), /location/schlossgut-lindenegg (Gratis: no FAQ, no catering, no corkage), `/locations?amenity[]=external_caterers` (10 results). No page-level horizontal scroll at either width.
- Review: the runbook's step-1 query and «Vendors» list read `venue_partners` only through `to_regclass`, so they run on a production without #70; checked in the lane below M1 (with and without the table): its 89 counts equal M1's 89 `#83 pre:` lines.
- Pending human: S11 keyboard pass of the changed cards; a look on a real phone.
