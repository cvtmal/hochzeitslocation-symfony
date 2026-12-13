# #79 form-ausstattung — outcome (2026-12-13)

## Delivered
The venue editor on /admin and /konto now has every field of the «Ausstattung» tab that #79 owns (R-14). The work only adds fields and renames labels; no stored value changes (D1). There are 20 new fields: 18 term codes in three new groups and five existing ones, 8 venue columns and an offer text per locale. They come with two new cards, Rechnung and Angebot, and extensions to the Hochzeit and Preise cards. They are in the content format, in imports and in the demo data. A registry, `FormAreas`, maps the tab's 15 areas to the editor's cards. It drives a collapsible «Felder nach Bereich» index at the top of both editors, and `FormAreasTest` compares it area by area with a fixture copy of the tab. On the public profile and its Markdown twin, the new fields appear in the Hochzeit facts, the Preise section and a new «Aktuelles Angebot» section. `Package::showsStandardFields()` gates the Standard fields. The listing gets the filters «Freie Trauung draussen» and «Hund erlaubt» (R-16), and «freie Trauung möglich» now matches both drinnen and draussen.

## Interfaces
- **Migration** `Version20261213150938` (additive, with down()):
  - `venues`: `legal_name VARCHAR(150)`, `billing_address VARCHAR(500)`, `curfew_extendable BOOLEAN` (TRUE only with `has_curfew`), `external_caterer_fee_rappen BIGINT`, `hotel_nearby_km NUMERIC` (0–500), `offer_from DATE`, `offer_until DATE` (from ≤ until).
  - `venue_translations`: `offer_text VARCHAR(160)`.
  - CHECKs named `chk_venues_*` and `chk_venue_translations_*`; 18 new terms; `chk_taxonomy_terms_term_group` widened.
- **Terms:** `TermGroup` cases `TableShape`, `Rules`, `Service` (D9), and the codes `ceremony.free_ceremony_outdoor`, `amenity.{dogs_allowed,wedding_suite,childcare,shuttle}`, `dining.drinks_flat_rate`, `surroundings.outdoor_apero`, `technology.microphone`.
- **Commands:** new `ChangeVenueBilling` and `ChangeVenueOffer`. `ChangeVenueWeddingFacts` takes curfew_extendable and hotel_nearby_km as its last arguments; `ChangeVenuePrices` takes the caterer fee last.
- **Cards:** `VenueCard::Billing` (`billing`, anchor `rechnung`) and `VenueCard::Offer` (`offer`, anchor `angebot`), plus the matching `LocationCard` cases. Templates: `templates/admin/cms/venue/_card_billing`, `_card_offer`, `_areas.html.twig`.
- **Registry:** `src/Cms/ValueObject/FormAreas.php` (`AREAS`, `FIELDS`, `PENDING`, `index()`); `tests/Integration/Cms/FormAreasTest.php` with the fixture `tests/Fixtures/Cms/ausstattung.csv`.
- **Read model:**
  - `VenueDetailQuery`: `STANDARD_FIELD_GROUPS` adds TableShape; `STANDARD_FIELD_TERMS` adds rules.candles, fireworks, confetti and dining.drinks_flat_rate.
  - `DetailWedding` gains `tableShapes`, `rules`, `services`, `curfewExtendable`, `hotelNearbyKm`; `DetailPrices` gains `externalCatererFee`.
  - New `DetailOffer` (text, from, until) and `templates/venues/detail/_offer.html.twig`.
- **Search:**
  - `SearchCriteria::FILTER_CODES` adds `free_ceremony_outdoor` and `dogs_allowed`.
  - `ListingSql::FREE_CEREMONY` is the D14 OR check; `FilterDataQuery` shows the free_ceremony chip when a venue has either code.
  - `FilterSet` has two new entries; `MISSING` is now only «Angebot Nebensaison / Freitag».
- **Content keys (D13):** `billing.legal_name`, `billing.address`, `party.curfew_extendable`, `prices.external_caterer_fee`, `overnight.hotel_nearby_km`, `offer.from`, `offer.until`, `translations.<locale>.offer`, and the new groups under `terms`. Documented in `docs/content-format.md` and its schema.

## How to use it
- To add or remove a tab field, edit `FormAreas::FIELDS`, or `PENDING` while another cycle owns the field. `FormAreasTest` fails until the registry and the fixture agree. #83 empties `PENDING`.
- To gate a new public field to Standard, add it to `STANDARD_FIELD_GROUPS` or `STANDARD_FIELD_TERMS` in `src/Venues/ReadModel/VenueDetailQuery.php`.
- To add a filter, follow `free_ceremony`: an entry in `SearchCriteria::FILTER_CODES`, a check in `ListingSql`, a row in `FilterSet`.

## Decisions
- **Research D1–D6** (logged as D-038):
  - D1: #79 adds and renames; #83 owns every data change.
  - D2: checkboxes are term codes.
  - D3: `free_ceremony` is relabelled «drinnen», and the filter matches drinnen OR draussen.
  - D4: Firmenname and Rechnungsadresse are stored on the venue, not read from the CRM.
  - D5: row 53 is stored and shown on the profile only.
  - D6: a registry plus a `PENDING` map.
- **D7:** the editor gets a registry-driven area index and the cards stay unchanged, because cards span several areas. Undo: delete `_areas` and its include. **D8:** no reverse check; that is #83's.
- **D9–D13:** the codes, columns, cards, the offer rule (shown from Standard while `offer_until` is NULL or today or later) and the content keys, as listed above.
- **D14:** the free-ceremony filter, as described under Search.
- **D15:** label renames only: Ambiente in einem Satz, Gäste Bankett max., Gäste Apéro max., Freie Trauung drinnen, Kapelle / Kirche vor Ort, Eigene Hochzeitstorte erlaubt, Platz für ein Zelt.
- **Storage:** offer texts are stored only for locales that have a translation row. The content format refuses `curfew_extendable` without `has_curfew`, while the form's «Nein» stores NULL.
- **Profile:**
  - The curfew reads «Sperrstunde 02:00 Uhr, verlängerbar / nicht verlängerbar», and only when there is a curfew.
  - The hotel is its own row, «Übernachtung», after Ausstattung.
  - A fee of 0 shows «Keine Gebühr».
  - An offer whose start date is still ahead is shown, with «vom … bis …», «ab …» or «bis …».
- **Chip order** follows the vocabulary, so «Freie Trauung draussen» comes after Kapelle. Moving it means changing the term's position.

## Deviations
- D7 departs from research, which proposed cards grouped under area headings; the cards stay and an index is added above them.
- `VenueKindsMigrationTest` changed: its setUp deletes the 18 new rows before #59 M2 runs down and up.

## Carried forward
- **#83:**
  - empty `PENDING`: rows 14, 16, 20, 33, 39, 41, 46, 54, 60, 80, 96;
  - merge `capacity_seated` into «Gäste Bankett max.» (row 17);
  - reconcile Firmenname with the CRM's `legal_name` (row 5);
  - remove the `surroundings.barbecue` duplicate (row 45);
  - add the reverse check (D8);
  - the owner and legacy exporters rewrite older term groups and would drop a hand-written `curfew_extendable` or a #79 code (documented in `content-format.md`).
- **#85:** `PENDING` rows 7, 83, 84 (automatic geo). **CTO or owner:** product question on rows 94 and 95. The tab marks them «intern»; today they are public on paid profiles.
- **/konto:** the index shows «Gäste Bankett max.» as plain text, although /konto's Gäste card edits it.
- **UI minors (not scheduled):**
  - «Gebühr für eigenen Caterer» wraps at 1440 px;
  - «freie Trauung möglich» (lower case) sits next to «Freie Trauung draussen»;
  - the «Hotel in der Nähe (km)» input is full width;
  - the opened index is one long column; review minor: the ceremony FAQ (`VenueFaqExtension::CEREMONY_SENTENCES`) ignores `free_ceremony_outdoor`.

## Verification
- **Segment 1:** `make test` green at 8a20bcb. Phases 5–6 targeted runs green: Venues 842, Seo 135, Search 824, budget 24.
- **Segment 2:** `make lint` exit 0; `make test` green (PHPUnit OK 7615 tests, Vitest 36 files); `make perf-check` OK (24).
- **UI, headless Chrome at 390 and 1440 px** after `make seed`:
  - /admin editor (index opened; Rechnung, Angebot, Hochzeit, Preise) and /konto edit (dev manager);
  - profiles: Standard landgut-lindenegg, Premium waldhaus-muehlerain, Gratis alpstube-seeblick (Standard fields hidden);
  - listings: `ceremony[]=free_ceremony_outdoor` 8 and `amenity[]=dogs_allowed` 10, both equal to the database counts; `free_ceremony` 17;
  - nothing overflows at 390 px.
- **validate-html** 0 errors on 7 pages; **Lighthouse** Perf 99–100, A11y 100, BP 100, CLS 0, LCP ≤ 1.8 s. SEO is 54–69 only because dev sends `noindex` (as in #71–#73). Listing HTML is 47.6 KB of 60 KB gzip.
- **Pending for a human:** the S11 keyboard pass: open the index `<summary>`, follow its links to #rechnung and #angebot, and tab through the new chip groups.
