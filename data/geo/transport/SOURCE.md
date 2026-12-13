# `transport_points.csv`: source note

Train stops, motorway exits and the three national airports with WGS84 coordinates, used to compute each venue's nearest station, motorway exit and airport. Imported by `app:geo:import-transport-points` (run by the deploy after the towns import, and by the demo story). The file is `data/geo/transport_points.csv`; the scripts that build it are in `scripts/` beside this note.

## Sources

All three were found through the STAC API of data.geo.admin.ch (`https://data.geo.admin.ch/api/stac/v0.9/collections/<collection>/items`) and downloaded on **2026-12-13**.

| Kind | Source | Collection (STAC) | Asset downloaded | Item updated | Licence |
|---|---|---|---|---|---|
| `station` | Bundesamt für Verkehr (BAV), **öV-Haltestellen** (Betriebspunkte), file `Betriebspunkt.csv` | `ch.bav.haltestellen-oev` | https://data.geo.admin.ch/ch.bav.haltestellen-oev/haltestellen-oev/haltestellen-oev_2056_de.csv.zip | 2026-12-09 (data state `Gueltigkeit_Stand` 20261208) | **terms_by** (https://opendata.swiss/terms-of-use/#terms_by); release notes: "Nutzung frei unter Angabe der Datenquelle: öV-Haltestellen Bundesamt für Verkehr BAV (O-BY)" |
| `motorway_exit` | Bundesamt für Strassen (ASTRA), **Nationalstrassenachsen**, INTERLIS 2.3 (`Axis_LV95_V1_1`) | `ch.astra.nationalstrassenachsen` | https://data.geo.admin.ch/ch.astra.nationalstrassenachsen/nationalstrassenachsen/nationalstrassenachsen_2056.xtf.zip | 2026-12-01 | STAC says `proprietary` with a link to http://disclaimer.admin.ch; not classified as terms_open or terms_by, so it is **credited anyway** |
| `airport` | Bundesamt für Zivilluftfahrt (BAZL), **Flugplätze und Heliports** | `ch.bazl.flugplaetze-heliports` | https://data.geo.admin.ch/ch.bazl.flugplaetze-heliports/flugplaetze-heliports/flugplaetze-heliports_2056.gpkg | 2026-03-18 | **terms_by** (https://opendata.swiss/en/terms-of-use/#terms_by) |

Attribution: **Datenquellen: öV-Haltestellen Bundesamt für Verkehr BAV; Bundesamt für Strassen ASTRA; Bundesamt für Zivilluftfahrt BAZL**

| Download | Bytes | SHA-256 |
|---|---|---|
| `haltestellen-oev_2056_de.csv.zip` | 2,781,933 | `7fc012e5caf6d3425979a3a52aaa8f0c2f5cf9e7d094d782482631c01682756f` |
| `nationalstrassenachsen_2056.xtf.zip` | 6,722,429 | `1a0fe425e4d7b226bb71e815e79e6e06a14baf28e78661e10c748e8b9ca115a2` |
| `flugplaetze-heliports_2056.gpkg` | 118,784 | `06fa549d0f0c95936989435574319b0a8119dc6efa69b7a5ba07ff18819c9c37` |

The downloads are not checked in.

## Transform rules

All coordinates are LV95 (EPSG:2056) and are converted to WGS84 with swisstopo's official approximation formulas (about 1 m), the same as for `towns.csv`.

1. **Stations** (`scripts/stations.py`, 29,034 rows in `Betriebspunkt.csv`): `Verkehrsmittel_Code` contains `B` (Zug; mixed codes such as `AB`, `BC`, `BF` count), `Betriebspunkttyp_Code` is `VP` (Haltestelle) or `VPG` (Haltestelle und Bedienpunkt), `Gemeinde_Nummer` is not 9998 ("(Ausland)": Jestetten, Lottstetten, Tirano dropped), and `Gueltigkeit_EndeGueltigkeit` is empty or not before the as-of date (20261213). The three rows with an end date (Distelberg, Binzenhof: 20271211; Trübbach: 20290819) end in the future and are kept. Liechtenstein rows are kept (Schaan-Vaduz, Forst (FL) Hilti, Nendeln, Schaanwald). Bus, tram and cable-car stops are not stations. `ref` = `Nummer` (the BAV stop number), `name` = `Name`.
2. **Motorway exits** (`scripts/exits.py`, 1,113 axes in the XTF): axes of type SRAMPE (ramp) in status "In Betrieb" whose `AxisNameLong` starts with an exit number (`^\d+[a-z]?\s`) and does not contain "Verzw" (rest areas, roundabouts and interchanges drop out). Ramps are grouped by (road of `AxisName`, `AxisNameLong`); the point is the mean of all ramp vertices. `ref` = `AxisNameLong` ("33 Cham"), `name` = the label without the leading number ("Cham"). No label occurs on two roads (the script fails if one does).
3. **Airports** (`scripts/airports.py`, 87 rows in the GeoPackage): the rows with ICAO `LSZH`, `LSGG`, `LFSB`; the point is the aerodrome reference point `ARP_EAST`/`ARP_NORTH`. Names are fixed in the script: "Flughafen Zürich", "Flughafen Genf", "EuroAirport Basel-Mulhouse". LFSB is in the BAZL file (location "Frankreich"), so the script's fallback ARP (47.5896, 7.5295) was not used.
4. **Build** (`scripts/build.py`): concatenates the three, rounds lat/lng to 6 decimals, sorts by kind then ref (string order), and fails on a duplicate `(kind, ref)`, an empty ref or name, or a point outside lat 45.0–48.5 / lng 5.0–11.0.

Spot checks: station `8516351` Kriens Mattenhof 47.026566, 8.302343; exit `33 Cham` 47.190029, 8.447089; airport `LSZH` 47.458190, 8.548003.

## Format

- Header `kind,ref,name,lat,lng`; **2,167** data rows: **1,714** `station`, **450** `motorway_exit`, **3** `airport`. `(kind, ref)` is unique.
- Comma-separated, minimal quoting (6 station names contain a comma and are quoted, e.g. `"Zürich, Balgrist"`); UTF-8 without BOM; LF line endings.
- Extent: lat 45.832171–47.745621, lng 5.999977–10.286808.
- 107,614 bytes, SHA-256 `11a03a58eb0a9b356779f561edccfc406d3bb8f2e4245e40d4b32829afb92597`.

## Rebuild

Stdlib Python 3 only. Download into a fresh empty directory outside the repository and pass the paths as arguments; the scripts only read the downloads (zip, XML, SQLite read-only), never run anything from them.

```sh
D=$(mktemp -d)
for u in \
  https://data.geo.admin.ch/ch.bav.haltestellen-oev/haltestellen-oev/haltestellen-oev_2056_de.csv.zip \
  https://data.geo.admin.ch/ch.astra.nationalstrassenachsen/nationalstrassenachsen/nationalstrassenachsen_2056.xtf.zip \
  https://data.geo.admin.ch/ch.bazl.flugplaetze-heliports/flugplaetze-heliports/flugplaetze-heliports_2056.gpkg
do curl -sSf -o "$D/$(basename "$u")" "$u"; done
shasum -a 256 "$D"/*
python3 -I data/geo/transport/scripts/build.py \
  "$D/haltestellen-oev_2056_de.csv.zip" \
  "$D/nationalstrassenachsen_2056.xtf.zip" \
  "$D/flugplaetze-heliports_2056.gpkg" \
  data/geo/transport_points.csv --as-of 20261213
```

`build.py` runs the three kind scripts with `python3 -I` from its own directory; each can also run alone and prints its rows to stdout. Without `--as-of` the station filter uses today's date. The asset URLs are stable per collection, but each holds only the latest state: a later download gives a newer file, so check the hashes above, and update this note's counts and hashes with the new file.
