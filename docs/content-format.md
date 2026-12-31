# Venue content format

Real venues reach the site through content folders (S8): one folder per venue with a
`venue.yaml` and its photos and PDFs. `app:venues:import` validates the folders and writes
them into the database. Staff can also edit a venue in the back office (CMS, #24); the
import then keeps that venue as it is until told otherwise (see
[After a CMS edit](#after-a-cms-edit)). This page is the reference for
writing folders by hand and for the CSV export (#21, #32), which generates them.

The machine-readable definition is the JSON Schema
[`content-format.schema.json`](content-format.schema.json) (draft-07). The import validates
every `venue.yaml` against it, so this page and the schema cannot disagree for long: a test
validates the example below against the schema.

## Where the folders live

The content root is `CONTENT_ROOT` (`.env`, default `<project>/content`). It is git-ignored:
**venue content is never committed**. The import reads `<CONTENT_ROOT>/venues/`; a different
root can be passed as the command's argument.

```
<CONTENT_ROOT>/venues/<key>/
  venue.yaml                     the venue (required)
  photos/<file>                  gallery photos, listed under photos:
  hosts/<file>                   the one photo of the hosts, named in contact.hosts_photo
  rooms/<room-key>/photos/<file> room photos, listed under that room's photos:
  documents/<file>.pdf           PDFs, listed under documents:
```

### The key

The folder name is the venue's **key**: lower-case letters and digits in words joined by
single hyphens (`schloss-beispiel`, at most 100 characters). The key identifies the venue
across imports and **never changes**. It is not the URL: the URL slug comes from the name.

- Renaming the venue: change `name:` and keep the folder. The old URL redirects to the new one.
- Renaming the folder makes a new venue; the old one disappears only with `--prune`.
- Generated folders use `<ascii-name-slug>-<first 8 of the Wix id>`, e.g.
  `schloss-beispiel-1a2b3c4d`. The name keeps it readable; the id keeps it unique. A later
  export finds the folder by its last 8 characters, so a changed name does not make a new
  folder.

Room keys (`rooms[].key`) follow the same rules, are unique within the venue and never
change either: they keep a room's photos attached to it when rooms are reordered.

## Example

Every field, with fictional values. Only `name`, `capacity.max` and
`translations.de.summary` are required. A venue may have no address at all.

```yaml
# yaml-language-server: $schema=../../../docs/content-format.schema.json
name: Schloss Beispiel                # ≤ 150 characters, not translated; the URL slug comes from it
package: premium                      # optional: free | standard | premium; missing = free for a new venue, no change for an existing one
award: empfehlung                     # optional: empfehlung | beliebte_location; missing = none for a new venue, no change for an existing one
main_kind: castle                     # optional in a file, required for a published venue; one of the 13 kinds below
status: published                     # optional: published (default) or unpublished
price_level: medium                   # optional: moderate | medium | exclusive; used only without prices.menu_from
prices:                               # optional, whole CHF; each field optional
  room_rent_from: 1500                # Saalmiete from, 0–10000000
  room_rent_to: 3500                  # Saalmiete to, 0–10000000; needs room_rent_from, at least it
  menu_from: 135                      # Menü ab per guest, 0–10000; sets price_level (here medium)
  minimum_spend: 8000                 # Mindestumsatz, 0–10000000
  external_caterer_fee: 500           # Gebühr für externen Caterer, 0–10000000
  corkage: 15                         # Zapfengeld per bottle, 0–10000000; needs corkage under terms.amenity
apero_location: true                  # optional: true or false (default)
capacity:
  min: 20                             # optional, 1–50000, at most max
  ideal_min: 60                       # optional, «Ideal für» from; comes with ideal_max, at least min
  ideal_max: 90                       # optional, «Ideal für» to; at most max; null for both = none
  max: 180                            # required, 1–50000
  standing: 180                       # optional, 1–50000, guests at a standing reception
address:                              # optional
  street: Seestrasse 1                # optional, ≤ 150, needs zip and town
  zip: '8001'                         # optional, four digits, quoted; zip and town come together
  town: Zürich                        # optional, official town name (Ortschaft)
  canton: zh                          # optional; the venue's canton, alone or to tell two towns apart
geo:                                  # optional, both or neither
  lat: 47.3723                        # 45.8–47.9
  lng: 8.5423                         # 5.9–10.6
distances:                            # each optional; km 0–500 with at most one decimal
  station: {km: 0.9, name: Bahnhof Beispiel}
  highway: {km: 3.2, name: A1}
  airport: {km: 12.0, name: Flughafen Zürich}
overnight:                            # optional
  hotel_nearby_km: 1.5                # hotel nearby, km 0–500 with at most one decimal
  rooms: 12                           # rooms to sleep in at the venue, 1–5000; needs overnight under terms.amenity
contact:                              # all optional
  phone: '+41441234567'               # E.164, quoted
  inquiry_email: anfragen@example.ch  # receives the inquiries
  website: https://example.ch         # starts with http:// or https://
  contact_person: Anna Muster
  salutation: ms                      # ms | mr, internal; missing = no change for an existing venue, null = none
  hosts_photo: gastgeber.jpg          # the photo of the hosts, a file in hosts/; missing and null as for salutation
  instagram: https://www.instagram.com/schloss.beispiel   # starts with https://
billing:                              # optional, internal: never shown on the site
  legal_name: Schloss Beispiel AG     # Firmenname, ≤ 150
  address: "Schloss Beispiel AG\nSeestrasse 1\n8001 Zürich"   # Rechnungsadresse, ≤ 500
catering: in_house_or_own             # optional: in_house | in_house_or_own | own_only | fixed_partner; missing = unknown
parking:                              # optional; each field needs parking under terms.amenity
  spaces: 40                          # number of parking spaces, 1–100000
  free: true                          # parking is free of charge
party:                                # optional; missing = unknown; its fields may be null
  allowed: limited                    # 'yes' | limited | 'no', quote yes and no
  has_curfew: true                    # false = no curfew
  curfew_at: '02:00'                  # HH:MM 00:00–23:59, quoted; needs has_curfew: true
  curfew_extendable: true             # the curfew can be extended; needs has_curfew: true
offer:                                # optional; the text is translations.<locale>.offer
  from: '2027-01-01'                  # first day, 'YYYY-MM-DD', quoted
  until: '2027-03-31'                 # last day, 'YYYY-MM-DD', quoted; not before from
terms:                                # lists of codes per group (see the table below)
  setting: [lake, countryside]
  kind: [hotel, restaurant]           # further kinds: at most three, never the main_kind
  style: [romantic, historic]
  infrastructure: [wifi, stage, cloakroom]
  technology: [sound_system, projector_screen, microphone]
  surroundings: [garden, terrace, outdoor_apero]
  ceremony: [free_ceremony, free_ceremony_outdoor, rain_alternative]
  amenity: [overnight, dance_floor, parking, corkage, dogs_allowed]
  dining: [vegetarian, vegan, drinks_flat_rate]
  usage: [exclusive]                  # at most one code
  language: [de, en, fr]
  table_shape: [round_tables, long_table]
  rules: [candles, confetti]
  service: [changing_room, coordinator, furniture_included]
main_terms:                           # optional; the code must be listed under terms
  setting: lake
translations:
  de:                                 # required
    summary: Fiktives Schloss am See für Hochzeiten bis 180 Gäste.   # required, ≤ 160
    description: |                    # optional
      Ein erfundenes Schloss mit Park und Blick auf den See.
      Zwei Säle, ein Gewölbekeller und eine Terrasse.
    meta_description: Fiktives Schloss Beispiel am See, Hochzeiten bis 180 Gäste.   # optional, ≤ 160
    parking_text: 40 Parkplätze direkt beim Schloss.   # optional, ≤ 250
    ambience: Romantisch mit Seesicht   # optional, ≤ 60, verbatim
    party_note: Musik bis 2 Uhr, danach Ausklang im Keller.   # optional, ≤ 250
    languages_other: Rätoromanisch    # optional, ≤ 120: languages beside terms.language; missing = no change, null = none
    custom_kind: null                 # optional, ≤ 60: the venue's own kind, only with main_kind special; missing = no change, null = none
    region: Seeland                   # optional, ≤ 60, verbatim; where the venue is when it has no canton
    answer_unique: Der Blick vom Turm über den ganzen See.   # optional, ≤ 500: what makes the venue unique
    answer_photo_spot: Die Lindenallee im Park bei Abendlicht.   # optional, ≤ 500: the best photo spot
    answer_tip: Den Apéro auf der Terrasse planen.   # optional, ≤ 500: a tip for couples
    offer: Im Winter 10 % Rabatt auf die Saalmiete.   # optional, ≤ 160: the current offer
photos:                               # gallery, in display order; files in photos/
  - file: aussen.jpg
    alt: {de: Schloss Beispiel vom See aus}   # optional, ≤ 700
  - file: park.webp
rooms:                                # in display order
  - key: rittersaal
    translations:
      de: {name: Rittersaal, description: Der grosse Saal mit Kronleuchtern.}   # name ≤ 100
    area_m2: 180                      # optional, 1–50000
    daylight: true                    # optional: the room has daylight
    seating:                          # optional: banquet (min, max) | apero (max only)
      banquet: {min: 20, max: 100}
      apero: {max: 150}
    photos:                           # files in rooms/rittersaal/photos/
      - file: saal.jpg
        alt: {de: Gedeckte Tafel im Rittersaal}
  - key: gewoelbekeller
    translations:
      de: {name: Gewölbekeller}
    area_m2: 60
    seating:
      apero: {max: 60}
documents:                            # in display order; files in documents/
  - file: preisliste.pdf
    title: {de: Preisliste}           # required, ≤ 200
video: https://youtu.be/AbCdEfGhIj0   # optional, YouTube or Vimeo only, ≤ 500; stored as https://www.youtube.com/watch?v=AbCdEfGhIj0
wedding_packages:                     # optional, at most 20, in display order
  - title: Apéro und Dinner           # required, ≤ 120
    price: 145                        # required, whole CHF; per guest at most 10000, flat at most 10000000
    price_unit: per_guest             # required: per_guest | flat
    content: Apéro, Vier-Gang-Menü und Weinbegleitung.   # optional, ≤ 2000
    min_guests: 40                    # optional, 1–5000
  - title: Saal exklusiv
    price: 4500
    price_unit: flat
partners:                             # optional, at most 30, in display order
  - category: photography             # required, see the codes below
    name: Fotostudio Beispiel         # required, ≤ 120
    website: https://foto.example.ch  # optional, starts with http:// or https://, ≤ 500
  - category: dj
    name: DJ Muster
faq_entries:                          # optional, at most 20, in display order
  - question: Dürfen wir unseren Hund mitbringen?   # required, ≤ 200
    answer: Ja, Hunde sind im Garten willkommen.    # required, ≤ 1000, line breaks kept
```

## Field reference

| Field | Type and limits | Notes |
|---|---|---|
| `name` | text ≤ 150, required | Proper noun, not translated. Changing it changes the URL slug; the old slug redirects. |
| `package` | code | `free`, `standard`, `premium` (S19: sets the listing order and what the profile shows). Missing: a new venue is `free`, an existing venue keeps its package. |
| `award` | code | `empfehlung`, `beliebte_location` (S19, given by staff). Missing: a new venue has none, an existing venue keeps its award. Null is not allowed. |
| `main_kind` | code | The main kind (Haupt-Art), one of the 13 `kind` codes of the vocabulary below. A venue with `status: published` (the default) needs one; an unpublished venue may have none. It must not be repeated under `terms.kind`. |
| `status` | code | `published` (default) or `unpublished` (hidden, kept). |
| `price_level` | code | `moderate`, `medium`, `exclusive`. The fallback: with `prices.menu_from` the level is computed and this key is ignored. |
| `prices.room_rent_from`, `prices.room_rent_to` | whole CHF 0–10000000 | Saalmiete. `room_rent_to` needs `room_rent_from` and is not lower than it. |
| `prices.menu_from` | whole CHF 0–10000 | Menü ab, per guest. Sets the price level: below 120 `moderate`, 120–200 `medium`, above 200 `exclusive`. |
| `prices.minimum_spend` | whole CHF 0–10000000 | Mindestumsatz. |
| `prices.external_caterer_fee` | whole CHF 0–10000000 | Gebühr für externen Caterer. |
| `prices.corkage` | whole CHF 0–10000000 | Zapfengeld per bottle. Needs `corkage` under `terms.amenity`. |
| `apero_location` | true, false | Apéro-Location. Missing means `false`. |
| `capacity.min`, `capacity.max` | 1–50000 | `max` required; `min` ≤ `max`. |
| `capacity.ideal_min`, `capacity.ideal_max` | 1–50000 or null | «Ideal für». Both or neither; `min` ≤ `ideal_min` ≤ `ideal_max` ≤ `max`. Missing keeps the stored range, null for both clears it. |
| `capacity.standing` | 1–50000 | The venue's own number; not compared with `max`. |
| `address.street` | text ≤ 150 | Needs `zip` and `town`. |
| `address.zip` | `'NNNN'` | Quote it. Any ZIP of the town works, not only the lowest. `zip` and `town` come together. |
| `address.town` | text | Official town name; matched exactly after folding case and umlauts (`Zürich` = `ZÜRICH` = `Zuerich`, but not `Zurich`). |
| `address.canton` | one of the 27 codes (the 26 cantons `zh`, `be`, … and `li` for Liechtenstein) | The venue's canton when there is no town, or to tell two towns apart (the import then says so). With a town it must match the town's canton; a mismatch fails the venue as an unknown town. |
| `geo.lat`, `geo.lng` | decimal degrees | Inside Switzerland or Liechtenstein. Optional, both or neither. |
| `distances.<station\|highway\|airport>` | `km` 0–500 (one decimal), `name` ≤ 150 | A name needs its km. |
| `overnight.hotel_nearby_km` | km 0–500 (one decimal) | Hotel in der Nähe. |
| `overnight.rooms` | 1–5000 | Rooms to sleep in at the venue (Zimmer vor Ort). Needs `overnight` under `terms.amenity`. |
| `contact.phone` | E.164 (`'+41…'`) | Quote it. |
| `contact.inquiry_email` | e-mail ≤ 254 | |
| `contact.website` | URL ≤ 500 | `http://` or `https://`. |
| `contact.contact_person` | text ≤ 150 | |
| `contact.salutation` | `ms`, `mr`, null | Anrede of the contact person. Internal: never shown on the site. Missing keeps the stored one, null clears it. |
| `contact.hosts_photo` | file name (jpg, jpeg, png, webp) or null | The one photo of the hosts, a file in `hosts/`; the profile shows it beside the contact for every package. Missing keeps the stored photo, null removes it. |
| `contact.instagram` | URL ≤ 500 | `https://` only. |
| `billing.legal_name` | text ≤ 150 | Firmenname for invoices. Internal: never shown on the site. |
| `billing.address` | text ≤ 500 | Rechnungsadresse, several lines allowed. Internal: never shown on the site. |
| `catering` | `in_house`, `in_house_or_own`, `own_only`, `fixed_partner` | Who caters: only the house, the house or the couple's own caterer, only an own caterer, a fixed partner caterer. Missing means unknown. |
| `parking.spaces` | 1–100000 | Number of parking spaces. Needs `parking` under `terms.amenity`. |
| `parking.free` | true, false | Whether parking is free of charge. Needs `parking` under `terms.amenity`. The wording stays `translations.<locale>.parking_text`. |
| `party.allowed` | `'yes'`, `limited`, `'no'`, null | Quote yes and no. |
| `party.has_curfew` | true, false, null | `false` means no curfew, null unknown. |
| `party.curfew_at` | `'HH:MM'` `00:00`–`23:59`, null | Quote it. Needs `has_curfew: true`. Midnight is `'00:00'`. |
| `party.curfew_extendable` | true, false, null | Whether the curfew can be extended. Needs `has_curfew: true`. |
| `offer.from`, `offer.until` | `'YYYY-MM-DD'` | Quote them. Both optional; `until` is not before `from`. The text is `translations.<locale>.offer`. |
| `terms.<group>` | list of codes | See the vocabulary below. `terms.usage` takes at most one code. |
| `main_terms.setting` | one code | Must also be listed under `terms`. The main kind is `main_kind`, not a main term. |
| `translations.<locale>` | `summary` ≤ 160 (required), `description`, `meta_description` ≤ 160, `parking_text` ≤ 250, `ambience` ≤ 60, `party_note` ≤ 250, `region` ≤ 60, `answer_unique`, `answer_photo_spot`, `answer_tip` ≤ 500, `offer` ≤ 160 | `de` is required; other locales only once the site serves them (today only `de`). |
| `translations.<locale>.custom_kind` | text ≤ 60 or null | The venue's own name for its kind, shown in place of «Besondere Location». Only with `main_kind: special`, else the venue fails. Missing keeps the stored text, null clears it. |
| `translations.<locale>.languages_other` | text ≤ 120 or null | Languages of the team beside `terms.language`, in the venue's words. Missing keeps the stored text, null clears it. |
| `photos[]` | `file`, `alt.<locale>` ≤ 700 | Order = display order. |
| `rooms[]` | `key`, `translations.<locale>.name` ≤ 100 (+ `description`), `area_m2` 1–50000, `daylight` (true, false), `seating` (`banquet` with `min` and/or `max`, `apero` with `max` only), `photos` | Order = display order. A banquet entry needs `min` or `max`. |
| `documents[]` | `file` (`.pdf`), `title.<locale>` ≤ 200 | `title.de` is required. |
| `video` | URL ≤ 500 | YouTube (`youtube.com/watch?v=`, `youtu.be/`, `/embed/`, `/shorts/`) or Vimeo (`vimeo.com/<number>`, `player.vimeo.com/video/<number>`) only, `http://` or `https://`; another host fails the venue. Stored as `https://www.youtube.com/watch?v=<id>` or `https://vimeo.com/<id>`. |
| `wedding_packages[]` | at most 20; `title` ≤ 120, `price` whole CHF, `price_unit` (`per_guest`, `flat`) required; `content` ≤ 2000, `min_guests` 1–5000 | Order = display order. A per-guest price is at most 10000, a flat one at most 10000000. |
| `partners[]` | at most 30; `category`, `name` ≤ 120 required; `website` ≤ 500 | Order = display order. Categories: `flowers_decor`, `photography`, `videography`, `officiant`, `dj`, `musicians`, `wedding_planner`, `furniture`. `website` starts with `http://` or `https://`. |
| `faq_entries[]` | at most 20; `question` ≤ 200 and `answer` ≤ 1000 required | Order = display order. Plain text, not blank; the profile shows them after the generated questions of «Häufige Fragen» (Standard and Premium only). Not translated. |

The wedding facts (`price_level`, `capacity.standing`, `party`,
`contact.instagram`, the term groups `ceremony` to `language` and the two texts `ambience`
and `party_note`) are all optional. A missing one is unknown
and the detail page shows nothing for it. Nothing is inferred: set a fact only when the
venue stated it. The import applies a folder as a whole, so a field omitted on an update
resets to unknown (exceptions: `package`, `award`, the ideal guest range and the four keys of
#96, see below).

The prices, the video, the three answers and the two lists (#70) follow the same rule:
omitted means empty, so a field missing on an update is cleared and a missing
`wedding_packages` or `partners` removes every row. `price_level` is the fallback for a
venue without `prices.menu_from`: when the menu price is there, it sets the level and the
key is ignored. `wedding_packages`, `partners` and `faq_entries` are replaced as a whole on
every import that applies the folder, and a missing `faq_entries` removes every row; their
order is the display order. Which of them the profile shows
depends on the package (S19); the import stores them all.

The fields of #79 follow it too: `prices.external_caterer_fee`, `overnight`, `billing`,
`offer`, `party.curfew_extendable`, `translations.<locale>.offer` and the term groups
`table_shape`, `rules` and `service`. A key missing on an update clears its field. So do the
fields of #83: `catering`, `prices.corkage`, `overnight.rooms`, `parking` and
`rooms[].daylight`. The three numbers and `parking.free` detail an amenity tick, so the
folder lists the tick as well (`corkage`, `overnight`, `parking` under `terms.amenity`);
without it the venue fails, e.g. `/parking/spaces: needs parking under terms.amenity`.

The ideal guest range (`capacity.ideal_min`, `capacity.ideal_max`, #90) is an exception: a
folder without the two keys keeps the stored range of an existing venue, also with
`--overwrite-cms-edits` or `--force`; `null` for both clears it. When the kept range does not
fit the folder's `min` and `max`, that folder fails and nothing of the venue changes: state
the two keys, or null for both.

The four keys of #96 (`contact.salutation`, `contact.hosts_photo`,
`translations.<locale>.custom_kind` and `translations.<locale>.languages_other`) are an
exception of the same kind: a folder without the key keeps what the venue has, also with
`--overwrite-cms-edits` or `--force`, and `null` clears it. One thing is not kept: when the
folder's `main_kind` is not `special`, a stored custom kind goes. An unchanged file in
`hosts/` keeps its picture and its URLs. The manager's note to our team («Hinweis ans Team»,
written in `/konto`) is not part of the format, and no import changes it.

`package` and `award` are the last exception (#65): the import changes them only when the
key is in the file, each on its own. A new venue without the keys is `free` and has no
award. An existing venue without them keeps its package and its award, also with
`--overwrite-cms-edits`, so a paid package never falls back to Gratis through an import.
Neither key takes null, like `main_kind` and `price_level`: `award: null` fails the schema,
so a folder cannot take an award away; do that in the CMS card "Paket". The import is not a
sale: whatever package it sets, it creates no invoice task and no CRM entry.

The key `tier` left the format with #65, so a folder that still holds `tier:` fails the
schema (`/: Unknown properties: tier`) until the line is removed, for example with
`sed -i '' '/^tier:/d' <folder>/venue.yaml`.

#83 (form cleanup) removed these keys and codes; a folder that still holds one fails the
schema until it is removed or moved (the runbook "Form cleanup (#83)" in
`docs/operations.md` gives the commands for the real folders; `app:owner:export-content`
removes the ones it wrote itself, see [Generated folders](#generated-folders)):

| Removed in #83 | Error | Instead |
|---|---|---|
| `faq` (`own_catering`, `daylight`) | `/: Unknown properties: faq` | `catering` (`allowed` → `in_house_or_own` or `own_only`, `fixed_caterer` → `fixed_partner`); `rooms[].daylight` per room |
| `capacity.seated` | `/capacity: Unknown properties: seated` | `capacity.max` (the seated number is the banquet maximum) |
| `translations.<locale>.opening_hours`, `.capacity_note` | `/translations/de: Unknown properties: …` | the text at the end of `description` |
| `terms.suitable_for`, `terms.furniture`, `terms.vendor`, `main_terms.suitable_for` | `/terms: Unknown properties: …` | none (`furniture.chairs`, `.tables` and `vendor.furniture` → `service.furniture_included`; vendors → `partners`) |
| `rooms[].capacity`, `rooms[].height_m`, `rooms[].floor_material`, `rooms[].seating.seminar`, `.concert`, `seating.apero.min` | `/rooms/0: Unknown properties: …` | `rooms[].seating.banquet` |
| codes `infrastructure` `shower`, `heating_ventilation`, `kitchen`, `backstage_rooms`, `lectern`; `technology` `interpreting_system`, `tv_screens`; `surroundings` `spa_wellness`, `golf`; `dining` `anything_possible`; `language` `es`, `pt`, `nl`, `cs`, `ru`, `hu`, `ro` | `"<code>" is not an allowed value` | none |
| codes `surroundings.barbecue`, `amenity.parking_area` | the same | `dining.grill`, `amenity.parking` |
| codes `amenity.own_kitchen`, `catering_available`, `external_caterers` | the same | `catering` |
| a second `terms.usage` code | `/terms/usage:` | one code |
| a `summary` over 160 characters | `/translations/de/summary:` | a shorter summary (the database keeps longer old ones until their next save) |

### Vocabulary

| Group | Codes |
|---|---|
| `setting` | `river`, `lake`, `countryside`, `mountains`, `city`, `forest` |
| `kind` (at most three, without the `main_kind`; the same codes are the values of `main_kind`) | `hall`, `restaurant`, `hotel`, `castle`, `farm_barn`, `winery`, `villa`, `ship`, `industrial_loft`, `garden_pavilion`, `mountain_lodge`, `monastery_chapel`, `special` |
| `style` | `romantic`, `rustic`, `elegant`, `modern`, `industrial`, `historic`, `natural`, `boho`, `vintage` |
| `infrastructure` | `wifi`, `air_conditioning`, `stage`, `cloakroom`, `own_kitchen` |
| `technology` | `sound_system`, `projector_screen`, `lighting_system`, `microphone` |
| `surroundings` | `garden`, `terrace`, `playground`, `outdoor_apero` |
| `ceremony` | `civil_ceremony`, `free_ceremony`, `church_nearby`, `rain_alternative`, `registry_office`, `chapel`, `free_ceremony_outdoor` |
| `amenity` | `overnight`, `panorama`, `lake_view`, `dance_floor`, `kids_room`, `outdoor_dining`, `parking`, `corkage`, `wheelchair_access`, `tent`, `dogs_allowed`, `wedding_suite`, `childcare`, `shuttle` |
| `dining` | `vegetarian`, `vegan`, `gluten_free`, `allergy_friendly`, `halal`, `kosher`, `kids_menu`, `wedding_cake`, `buffet`, `grill`, `drinks_flat_rate`, `lactose_free`, `organic`, `diabetic`, `no_pork`, `regional_seasonal`, `flying_dinner`, `midnight_snack`, `next_day_brunch` |
| `usage` (at most one) | `exclusive`, `multiple_weddings`, `wedding_and_regular` |
| `language` | `de`, `en`, `fr`, `it`, `gsw` |
| `table_shape` | `round_tables`, `square_tables`, `long_table` |
| `rules` | `live_band`, `candles`, `fireworks`, `confetti` |
| `service` | `changing_room`, `coordinator`, `decoration_included`, `furniture_included` |

An unknown code fails the venue with its position, e.g. `/terms/kind/0: "palace" is not an allowed value`.

### YAML pitfalls

- Quote the ZIP (`'8001'`) and the phone (`'+41441234567'`).
  Unquoted, YAML reads numbers (and full dates as timestamps) and the schema rejects them.
- Quote `'yes'` and `'no'` under `party.allowed`, the curfew (`'02:00'`) and the offer days
  (`'2027-01-01'`).
- Midnight is `'00:00'`. `24:00` is rejected, because the database time would come back as
  `00:00` of the next day.
- Unknown fields are errors, at every level (a typo like `sumary:` is reported, not ignored).
- Decimals use a dot (`6.5`), never a comma.

## Files

- Photos: `.jpg`, `.jpeg`, `.png`, `.webp` (any case). The import checks the bytes, not only
  the extension; GIF, AVIF and other formats fail. A generated folder never holds an AVIF
  photo: the export leaves it out and reports it.
- Documents: PDF only (the file must start with `%PDF-`).
- Every file in `photos/`, `rooms/<key>/photos/` and `documents/` must be listed in
  `venue.yaml`, and every listed file must exist. Files starting with a dot (`.DS_Store`)
  are ignored. A `rooms/<key>/` folder needs a room with that key.
- The same image twice in one list fails; the same image in the gallery and in a room is fine.
- Symbolic links are not allowed (for the venue folder, `venue.yaml`, the sub-folders and
  every listed file).
- A photo is identified by its bytes, not its name: renaming or reordering files keeps the
  photo (its id, its generated sizes and its URLs). Changed bytes make a new photo; the old
  one's files are deleted.

## What the import does

```
make sf c="app:venues:import [path] [--dry-run] [--only=key] [--prune] [--force] [--overwrite-cms-edits]"
```

1. Reads every folder under `venues/` (in name order), validates it against the schema and
   the rules above. A folder with problems fails **alone**, with every problem listed; the
   others are imported. One folder is one transaction.
2. A venue edited or deleted in the CMS since its last import is kept as it is and listed
   as `cms_edited` (see [After a CMS edit](#after-a-cms-edit)). A folder whose content
   (fields and file bytes) is unchanged since the last import is skipped: running the
   import twice changes nothing.
3. Creates or updates the venue by key. The venue number (used in saved favourites) never
   changes. Rooms keep their identity by key, photos and documents by their bytes.
4. Slugs: the name's slug; when another venue has it (also as an old slug), the town, if
   there is one, is appended (`schloss-beispiel-zuerich`), then a counter (`-2`, `-3`). Old
   slugs are kept so their URLs redirect; renaming back takes the old slug back.
5. When a folder names a town, it is resolved by ZIP and name; no match or several fail the
   venue.
6. Originals are copied to `MEDIA_ROOT/content/<key>/<sha256>.<ext>`; the web sizes are
   generated only for new photos. Files of removed photos and documents are deleted after
   the database commit.
7. Each run (except a dry run) is recorded in the `content_imports` table with its counts
   and errors. The pages of every created, updated or unpublished venue are purged from the
   HTTP cache after its commit, and the listings once per run that changed something.

| Option | Effect |
|---|---|
| `path` | Content root that contains `venues/` (default `CONTENT_ROOT`). |
| `--dry-run` | Validates and reports what would be created, updated, unchanged, failed, kept because of a CMS edit (and unpublished with `--prune`); writes nothing, records nothing. |
| `--only=<key>` | Imports one folder. |
| `--prune` | Unpublishes content venues whose folder is gone (files kept; the folder coming back publishes an unedited venue again). A folder that exists but is invalid is not pruned. A venue edited in the CMS is kept published and listed, unless `--overwrite-cms-edits` is given too. Not combinable with `--only`. |
| `--force` | Applies every folder even when unchanged (photos are still not regenerated). It never overwrites a venue edited in the CMS. |
| `--overwrite-cms-edits` | Also applies the folders of venues edited in the CMS since their last import, even when the folder is unchanged, and recreates venues deleted in the CMS (with a new number). **Every CMS edit of those venues is lost** (except the package, the award, the ideal guest range and the four keys of #96, when the folder does not state them), including photos, rooms and documents added by hand. With `--prune` it also unpublishes edited venues whose folder is gone. |
| `-v` | Also lists the unchanged venues. |

The exit code is `1` when any folder failed (the message lists `<key>: <problem>` for each),
otherwise `0`. Venues kept because of a CMS edit are listed after the summary and do not
change the exit code. To hide a venue by hand, set `status: unpublished`.

Run one import at a time; there is no lock between two imports. A CMS save and the import
of the same venue do not interleave: the import locks the venue's row before it checks the
guard.

### After a CMS edit

Every save in the CMS marks the venue (`venues.cms_edited_at`). While the mark is set, the
import does not apply that venue's folder, not with `--force` and not with `--prune`; it
lists the venue as `cms_edited` instead. The guard is per venue, not per field: a folder
change to a field the CMS never touched is not applied either.

- To take the folder's content again, run the import with `--overwrite-cms-edits` (with
  `--only=<key>` for one venue). The folder then replaces the venue as a whole (its package,
  its award, the ideal guest range and the four keys of #96 only when the folder has the key) and the mark is cleared; a later import applies the folder as usual.
- To keep the CMS version for good, leave it: the folder is skipped on every run. Changes
  to it belong in the CMS from then on, or in the folder followed by an overwrite.
- A venue deleted in the CMS keeps its key in `venue_deleted_content_keys`, so its folder
  does not bring it back. `--overwrite-cms-edits` recreates it with a new number, and old
  Merkliste entries of it do not return.

The import (and `app:media:regenerate`) raises PHP's `memory_limit` to `512M` for the run,
never lowering a higher one, and warns when it cannot: rendering the web sizes of a photo
above about 40 MP needs more than the stock 256M (a 60 MP photo peaks at about 310 MiB). The
owner export leaves out photos above 100 MP, so a generated folder stays within that limit.
Run a full import with `--no-debug` in dev: with debug on, Doctrine keeps every query and
its backtrace for the whole command (about 2.5 KB each), and the 243 owner venues then peak
at about 505 MiB of the 512M.

## Editor support

Point the YAML language server (VS Code "YAML" extension, PhpStorm) at the schema with a
first line comment; the path is relative to the `venue.yaml`:

```
# yaml-language-server: $schema=<path to the checkout>/docs/content-format.schema.json
```

The editor then completes codes (`package`, `main_kind`, `terms.kind`, …) and shows each field's limits.

## Generated folders

`app:legacy:export-content <csv> [path] [--dry-run]` turns the owner's Wix CSV into these
folders; `app:venues:import` then loads them. The CSV stays under the git-ignored
`content/owner/`.

The export owns exactly these paths and keeps every other key, so another tool or a hand can
add to a generated file:

- `name`, `capacity.max`, `address.canton`
- `contact.phone`, `contact.inquiry_email`, `contact.website`
- `translations.de.summary`, `translations.de.description`, `translations.de.region`

A value the CSV no longer holds removes its path. `package` and `award` are never written,
so a pair set by hand survives a re-export, and neither are `prices`, `video`,
`wedding_packages`, `partners`, `faq_entries` or the `answer_*` texts. Comments do not survive a re-export that
changes the file. The export removes no folder: one the CSV no longer has is reported as
stale. `photos/`, `rooms/` and `documents/` are never touched.

`app:owner:export-content <csv> [path] [--dry-run]` then adds the owner's wedding facts and
the Wix photos to the same folders. It writes folders only, never the database, and needs
the folder of each row, so the run order is:

```
make sf c="app:legacy:export-content content/owner/<export>.csv"
make sf c="app:owner:export-content content/owner/<export>.csv"
make sf c="--no-debug app:venues:import"
```

It owns exactly these paths and keeps every other key, including the paths above:

- `main_kind`, `price_level`, `capacity.standing`, `party` (the whole
  block, so a hand-written `party.curfew_extendable` goes too: the CSV has no such field),
  `catering`
- `terms.setting`, `terms.kind`, `terms.infrastructure`,
  `terms.technology`, `terms.surroundings`, `terms.ceremony`, `terms.amenity`,
  `terms.dining`, `terms.usage`, `terms.language`
- `main_terms.setting`
- `translations.de.ambience`, `translations.de.party_note`, `translations.de.parking_text`
- `photos` and the files in `photos/`

Since #83 it also deletes, on every run, the paths it wrote before #83 that left the format:
`capacity.seated`, `faq.own_catering`, `terms.suitable_for`, `terms.vendor`,
`main_terms.suitable_for`, `translations.de.capacity_note` and `translations.de.opening_hours`
(the CSV's seated number, opening hours and capacity wording are no longer exported). Its
catering answers (`Externe Caterer erlaubt`, `Catering möglich`, `Eigene Küche`) give
`catering` in the migration's order: own and in-house together `in_house_or_own`, else
`own_only` or `in_house`; `Parkbereich` gives `amenity.parking`. The answers of the struck
codes and of the vendor sections go to the report as unmapped. Of several `Nutzung` codes
it keeps the first (`exclusive`, `multiple_weddings`, `wedding_and_regular`) and notes it.

It never touches `package`, `award`, `apero_location`, `terms.style`,
`rooms`, `documents`, `contact.instagram`, `prices`, `video`, `wedding_packages`, `partners`,
`faq_entries` or the `translations.*.answer_*` texts, nor the #79 keys `billing`, `offer`, `overnight`,
`prices.external_caterer_fee`, `translations.*.offer` and the groups `terms.table_shape`,
`terms.rules`, `terms.service`, nor the #83 keys `parking`, `prices.corkage`, `overnight.rooms`
and `rooms[].daylight`. A hand-written `faq.daylight` or `terms.furniture` it leaves alone,
so such a folder fails the import until the runbook's fix removes it. The groups it owns are replaced as a whole, so a #79 code
written by hand into one of them (`amenity.dogs_allowed`, `ceremony.free_ceremony_outdoor`, …)
goes as well. `main_kind` is the first kind of the CSV's `Typ`
and `terms.kind` its further kinds; an empty `Typ`, or one no table holds, gives
`main_kind: special` and is reported, so the folder stays importable while it is published. A value the CSV no longer
holds removes its path, and a
section left empty goes with it; the codes in a group are sorted, so running either export
again, in either order, leaves the file byte-identical. Facts come only from the CSV's
fixed columns and its form answers, matched whole against fixed tables; anything else goes
to a `*_note` field or to the report, never into a code.

Photos are the cover (`Anzeigebild`) followed by the images in the text, in order, without
repeats. They are downloaded one at a time into `content/owner/photos/` (a cache: a second
run downloads nothing, and a failed download is retried on the next run) and linked or
copied into the folder's `photos/`; files there that are no longer listed are deleted. A
photo is left out and reported, never failing its venue, when it is AVIF, not a JPEG, PNG or
WebP, above 100 megapixels, not decodable, or the same image as an earlier one; the next
photo then becomes the cover.

The console prints counts and `<key>: <reason>` only. The details (unmapped answers, photos
left out, notes cut to 250 characters) go to `content/owner/export-report.md`, which
`--dry-run` also writes; a dry run writes nothing else and downloads nothing. The exit code is
`1` when a row has no folder or a download failed, otherwise `0`.

## What is not in the format

The format holds every venue column of the site and nothing else. Barrier-free access is
an `amenity` code (`wheelchair_access`), not a field of its own; parking is the `amenity`
code `parking` with its details under `parking` (#83).

`rating` and `reviews` were removed in #53 (the site shows the Google rating instead, set in
the CMS); a `venue.yaml` that still has them is refused.
