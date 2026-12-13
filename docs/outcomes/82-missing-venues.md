# #82 missing-venues — outcome (2026-12-13)

## Delivered

R-41 asked for three venues: Klostergarten Rheinau, Lenkerhof Gourmet Spa Resort and SILO Rooftop "Basel". Each one was checked against the content folders, the Wix export, the workbook «Location-Zuordnung» and the owner's CRM list (G11). One of them was really missing.

- **Lenkerhof Gourmet Spa Resort: exists.** It exists as a content folder, "Restaurant Bühlberg by Lenkerhof" (`restaurant-buehlberg-by-lenkerhof-61603794`); whether production holds it, the runbook's dry run shows. The Wix row's cover file is named after the resort. The workbook (line 374) gives its old Wix slug `lenkerhof-gourmet-spa-resort`, and the CRM import report matched it to the same venue. No folder written.
- **Klostergarten Rheinau: closed.** It is in neither the Wix export nor any folder. The owner's CRM row says "Absage, Betrieb wird eingestellt", and two press reports (bluewin.ch 2025-03-18, blick.ch) say the restaurant has been closed since summer 2024. No folder written.
- **SILO Rooftop: missing, now written.** It is in Kemptthal ZH, not Basel. The "Basel" came from the workbook's fallback URL `/basel`. The new folder is `content/venues/silo-rooftop-kemptthal/venue.yaml`, written from the workbook row (line 420) and the venue's own CRM row ("Zusage, möchte gelistet werden"). It has no photos, no description and no coordinates.

The folder is git-ignored and lives only in this lane. The production import runbook is `docs/operations.md` §Missing venues (#82).

## Interfaces

- No code, no route, no migration, no translation key, and no change to the format.
- New content folder (git-ignored): `content/venues/silo-rooftop-kemptthal/venue.yaml`. It has `name`, `tier: basic`, `main_kind: restaurant`, `price_level: medium`, capacity 200 (60 seated, 200 standing), address Kemptpark 12, 8310 Kemptthal ZH, contact (phone, inquiry e-mail, website, contact person, Instagram), terms kind `industrial_loft`, setting `city` (main), style `industrial`, and the `de` summary and ambience "Industriecharm".
- New runbook section: `docs/operations.md` §Missing venues (#82).

## How to use it

- After landing, the CTO copies `content/venues/silo-rooftop-kemptthal/` from this lane into the main checkout's `content/venues/`.
- The owner runs `docs/operations.md` §Missing venues (#82): first `sh bin/prod-import import-dry` (outcome A or B), then `sh bin/prod-import all`.

## Decisions

- D1: Lenkerhof is found, not written: the content folder "Restaurant Bühlberg by Lenkerhof" is the same business. Undo: none needed.
- D2: Klostergarten Rheinau gets no folder. The Wix export has no row for it, and the business is closed, so a page would send inquiries to a closed restaurant. Undo: write a folder from a new operator's data.
- D3: SILO is written from owner and staff data only (workbook row, CRM row). Texts and photos from eventlokale.ch are not copied (S14). The address agrees with public listings and is used as a fact only.
- D4: The name is "SILO Rooftop" (slug `silo-rooftop`) and the key `silo-rooftop-kemptthal`. The workbook's "BAR | EVENTS | GALLERY" is a tagline. Undo: change `name:` (the old slug redirects).
- D5: The folder has no coordinates, so the map stays empty. Undo: add `geo:`, or set a pin in the CMS.
- D6: SILO is published without photos (R-41 says "published"). The card shows its placeholder, and the detail page has no hero. Undo: `status: unpublished` until photos arrive.
- The contact person is the CRM row's first and last name. The phone number is turned into E.164. No contact value appears in a tracked file.

## Deviations

- The stack was stopped after `make lint` (Phase 4), not at Step 2.4, because `make lint` runs in the php container.
- In addition to the dry run, SILO was imported for real in the lane's own database, to check the page (the plan's optional manual check).

## Carried forward

- SILO photos and description: from the venue, through the CMS (owner or staff).
- SILO coordinates: a pin in the CMS or "Ortsmitte übernehmen" (owner, after the import).
- Workbook `docs/harness/workbook/Location-Zuordnung.csv`, lines 374 and 420: B and O still name the old Wix slugs, so #68's import reports both as unmatched. Set O to `/location/restaurant-buehlberg-by-lenkerhof` and `/location/silo-rooftop`, after checking the live slugs. Line 420's landing `/basel` is wrong, because Kemptthal is in canton Zürich (CTO).
- Redirect-Map rows 43, 172 and 251 point to these venues (#66).
- A slug-history entry, or a redirect, for the old Wix slug `lenkerhof-gourmet-spa-resort` (the redirect cycle, #66).
- The CTO copies the folder to the main checkout.

## Verification

- `make sf c="app:venues:import --dry-run --only=silo-rooftop-kemptthal"`: exit 0, `Dry run: Venues: 1 seen, 1 created, 0 updated, 0 unchanged, 0 failed, 0 unpublished. Photos: +0 −0. Documents: +0 −0.`
- Real import in the lane's database: `1 created`. `/location/silo-rooftop` answers 200 on :8004 and shows "Industriecharm", Kemptthal and Restaurant. `/hochzeitslocations?kanton=zh` lists "SILO Rooftop".
- Name check: the 248 folders against the 249 workbook rows. Only "Klostergarten Rheinau" is unmatched, after mapping "SILO Rooftop BAR | EVENTS | GALLERY" to "SILO Rooftop" (`.rpi-tracking/impl-crosscheck.py`).
- `make lint`: see the changes log. `make test` was skipped, because no PHP, Twig or translation file changed.
- Pending the owner: the production dry run and import, with the runbook.
