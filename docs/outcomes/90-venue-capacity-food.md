# #90 venue-capacity-food — outcome (2026-12-31)

## Delivered

A venue has an ideal guest range («Ideal für 60 bis 90 Gäste») beside its minimum and maximum, eight more food options with a button «Alles möglich» that ticks the ten diets, «Eigene Küche» under Infrastruktur, and the partner category «Mobiliar». All of it is in the database, in both editors (`/admin/locations/<n>`, `/konto/locations/<n>`), on the profile and its `.md` twin, in the content format with its import, and in the demo data. `/konto` now asks the minimum too. There is no new search filter (S31).

## Interfaces

- **Database** (`migrations/Version20261231131938.php`): `venues.capacity_ideal_min`, `capacity_ideal_max`, with `chk_venues_capacity_ideal` (both or none, inside minimum and maximum); `taxonomy_terms` rows `dining.{lactose_free,organic,diabetic,no_pork,regional_seasonal,flying_dinner,midnight_snack,next_day_brunch}` and `infrastructure.own_kitchen`; `furniture` in `chk_venue_partners_category`.
- **Venues:** `CapacityRange::check()` is the one rule; `Venue::changeCapacity($max, $min, $idealMin, $idealMax)`; the commands `ChangeVenueBasics` and `ChangeVenueCapacity` carry the pair; `VenueDetail::$capacityIdealMin`, `$capacityIdealMax`; `PartnerCategory::Furniture`.
- **Content format:** `capacity.ideal_min` and `capacity.ideal_max`, always together (`docs/content-format.md` and its schema).
- **Back-office kit:** `assets/js/admin/tick-values.js`; a button with `data-tick-values="a b"` ticks these checkboxes in its `.field`.
- **Catalogue keys:** `venues`: `detail.head.ideal`, `detail.head.ideal_one`, `term.*`, `partner_category.furniture`; `cms`: `wedding.dining_all`, `basics.field.capacity_ideal_*`; `portal`: `capacity_*`.

## How to use it

- #100 (wizard) reuses `App\Cms\Form\VenueWeddingData::DIET_CODES` and the block `_venue_wedding_dining_widget` in `templates/admin/cms/venue/_form_theme.html.twig` for «Alles möglich».
- A write that changes a capacity calls `CapacityRange::check()` before it touches the entity.
- Tests get the new terms and a Mobiliar partner from `DetailVenues::withFoodAndFurniture()`.

## Decisions

- **D1 (CTO). Import keeps.** A folder without the two keys leaves a stored range alone, with `--overwrite-cms-edits` or `--force` too; `null` for both clears it. Undo: treat absent as null in `ImportVenueContentHandler`.
- **D1a.** The two keys come together; one alone fails the folder.
- **D1b.** A kept range that does not fit the folder's new minimum or maximum fails that folder with a message, and the venue stays as it was. Otherwise the CHECK would stop the run.
- **D2.** The range is a pair: one number alone is refused, equal numbers are allowed («Ideal für 80 Gäste»).
- **D3.** Range and new terms show on every package.
- **D4.** `own_kitchen` touches neither `venues.catering` nor the FAQ.
- **D5.** `/konto` refuses a minimum above the maximum; it no longer clears it silently.
- **D6.** The struck-field tests let `organic` and `diabetic` go (R-68); `anything_possible`, `amenity.own_kitchen` and `infrastructure.kitchen` stay struck.
- **D7.** The six new rows went into `tests/Fixtures/Cms/ausstattung.csv` only.
- **D8.** In `/konto` the labels are the issue's words, and «Höchstens» has the help «Gäste am Bankett, sitzend.»

## Deviations

- No `VenueFactory::idealFor()`: the demo story and the tests call `changeCapacity()`, so it had no user (plan step 6.1 allows this).
- A gap between «Alles möglich» and the chips was added after the browser check.

## Carried forward

- **CTO:** `docs/harness/workbook/Ausstattung.csv` lacks the six new rows.
- **CTO, `docs/product.md`:** both editors ask minimum, ideal range and maximum; the profile shows the range; Essen has 19 options; partners can be «Mobiliar».
- **#97, #104:** the `/konto` wizard and «Neue Location» still ask the maximum only.
- **#96:** the other half of GH-43.
- The count beside «Essen» («nichts ausgewählt») comes from the server and follows a tick only after saving. This was so before; not scheduled.
- Minor review finding: the import computes the kept range twice per folder; not scheduled.

## Verification

- `make lint`: pass. PHPUnit, whole suite: 8381 tests, pass. Vitest: pass. `make perf-check`: 27 tests, pass.
- The gap between the button and the chips (one SCSS rule) came after the whole suite; after it `make perf-check` and `AdminAssetBudgetTest` ran again: pass. The whole suite did not run again.
- `make db-fresh && make seed`: pass; twelve published venues have a range, in all three packages.
- Pages at 1440 px and 390 px on `:8003`, in a scripted headless Chrome with the dev auto-login (the browser extension waited for a choice between two browsers): `/admin/locations/46`, `/konto/locations/43`, `/location/zunftsaal-erlenhof`. In both editors 30 / 60–90 / 150 saves and survives a reload, 100–90 and 10–200 are refused with the sentence at the field; «Alles möglich» ticks the ten diets, keeps the other ticks, marks the form unsaved, and the ticks are there after saving. No sideways scrolling.
- Review, on `:8003`: `make lint` and Vitest pass. Lighthouse on `/location/zunftsaal-eichholz`: performance 99, accessibility 100, best practices 100, LCP 1.8 s, CLS 0.001 (SEO 69, because the dev stack sends `noindex`); accessibility 100 on `/admin/locations/46` and `/konto/locations/43`. `make validate-html` on the three: no errors. «Alles möglich» works with the space bar. Not done: a keyboard walkthrough of the whole pages.
- Twin and page with a Mobiliar partner: checked with `curl` on `/location/remise-rebhalde`.
- Pending for a human: a look on a real phone.
