# `regions/seed.json`: source note

The 38 regions of the site (11 hubs, 27 areas) with the rule that decides which venues belong to each. `seed.json` is the source the migrations that seed `regions` were written from; `RegionSeedTest` compares the migrated rows with it. Nothing imports the file at run time.

## Sources

| Key | Source | Gives | URL |
|---|---|---|---|
| BFS-S | Bundesamt für Statistik (BFS), **Amtliches Gemeindeverzeichnis der Schweiz**, snapshot of 01-09-2026 | Every municipality with its district (Bezirk, Verwaltungskreis, Wahlkreis) | https://www.agvchapp.bfs.admin.ch/api/communes/snapshot?date=01-09-2026 |
| BFS-L | The same directory, levels of 01-09-2026 | District and typologies per municipality; column `SPRGEB2020` = Sprachgebiete 2020 (1 = German) | https://www.agvchapp.bfs.admin.ch/api/communes/levels?date=01-09-2026 |
| TOPO | swisstopo, **swissBOUNDARIES3D** 2026, layer `ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill` (municipal areas), through api3.geo.admin.ch with `timeInstant=2026` | Municipality polygons; the lake polygons of the same layer | https://api3.geo.admin.ch/rest/services/api/MapServer/identify and `…/MapServer/ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill/<number>?geometryFormat=geojson&sr=4326` |
| SEEN | Federal layer `ch.bafu.vec25-seen`, through api3.geo.admin.ch | Outlines of Murtensee and Lago Maggiore | https://api3.geo.admin.ch/rest/services/api/MapServer/find?layer=ch.bafu.vec25-seen&searchField=name |
| OSM | OpenStreetMap, ways `waterway=river`, `name=Rhein`, through the Overpass API | Centre line of the Rhine from Stein am Rhein to the border below Basel | https://overpass-api.de/api/interpreter |
| WIKI | Wikipedia articles of the lakes, the Hochrhein and the two Raron half-districts | Cross-check only; the split of the BFS district Raron into Östlich and Westlich Raron | https://de.wikipedia.org/wiki/Hochrhein, https://de.wikipedia.org/wiki/Bezirk_Östlich_Raron, https://de.wikipedia.org/wiki/Bezirk_Westlich_Raron and the lake articles |

Attribution: **Quelle: Bundesamt für Statistik (BFS), Amtliches Gemeindeverzeichnis; swisstopo, swissBOUNDARIES3D; © OpenStreetMap contributors**

All sources were read on 2026-12-12. Every number of every list has a row in `data/geo/towns.csv` (state September 2026).

## Municipality lists

One row per region whose rule has a municipality part. "Decision" is what the cycle that added the regions decided where the rule text of the page-structure sheet (Seitenstruktur) left a choice (W-numbers are that cycle's own); "Count" is the number of entries in `rule.municipalities`.

| Region (`slug`) | List | Source | Date | Method | Decision applied | Count |
|---|---|---|---|---|---|---|
| `vierwaldstaettersee` | Shore municipalities of the Vierwaldstättersee | TOPO, WIKI | 2026-12-12 | A municipality counts when its polygon lies on the land side of the lake outline, sampled every 50 m. | None for the list. W2: the sheet's "Umkreis 10 km" is a circle around each LU shore municipality (see Circle centres). | 23 |
| `sempachersee` | Shore municipalities of the Sempachersee | TOPO, WIKI | 2026-12-12 | As `vierwaldstaettersee`. | None. | 7 |
| `hallwilersee` | Shore municipalities of the Hallwilersee | TOPO, WIKI | 2026-12-12 | As `vierwaldstaettersee`. | W19: without Beromünster, which touches the lake only with a boundary strip of 0.45 km. | 8 |
| `zuerichsee` | Shore municipalities of the Zürichsee in ZH, SZ and SG | TOPO, WIKI | 2026-12-12 | As `vierwaldstaettersee`. | None. | 25 |
| `bodensee` | Shore municipalities of the Bodensee in TG and SG | TOPO, WIKI | 2026-12-12 | As `vierwaldstaettersee`; the federal lake object contains the Swiss half of the Seerhein. | W18: with Gottlieben and Tägerwilen, which touch only the Seerhein. | 25 |
| `emmental` | Verwaltungskreis Emmental | BFS-S | 2026-12-12 | Every municipality whose district in the snapshot is the Verwaltungskreis Emmental. | None. | 39 |
| `seeland` | Verwaltungsregion Seeland (Verwaltungskreise Seeland and Biel/Bienne) plus the Bielersee shore | BFS-S, TOPO, WIKI | 2026-12-12 | The two Verwaltungskreise from the snapshot; the Bielersee shore municipalities are those whose boundary shares edges with the lake polygon. | W9: plus La Neuveville, the one Bernese shore municipality outside the Verwaltungsregion; Le Landeron (NE) stays out. | 62 |
| `thun` | Shore municipalities of the Thunersee | TOPO, WIKI | 2026-12-12 | A municipality counts when its boundary shares edges with the lake polygon. | W5: the lake list widens the 15 km circle. W15: without Interlaken, which has 422 m of shore and is its own area. | 10 |
| `interlaken` | Verwaltungskreise Interlaken-Oberhasli, Frutigen-Niedersimmental and Obersimmental-Saanen | BFS-S | 2026-12-12 | Every municipality of the three Verwaltungskreise in the snapshot. | W6: "inkl. Berner Oberland" without the fourth Verwaltungskreis of the Oberland, Thun, which is left to `thun`. | 48 |
| `bern` | German-speaking municipalities of canton FR | BFS-L | 2026-12-12 | Canton Fribourg / Freiburg with `SPRGEB2020` = 1. | W3: "FR (deutschsprachig)" is this list, not the whole canton. | 26 |
| `murtensee` | Shore municipalities of the Murtensee in FR and VD | TOPO, SEEN, WIKI | 2026-12-12 | The municipal boundaries that the shore line of the lake touches. | W10: "(FR, VD-dt.)" is every shore municipality of both cantons. | 8 |
| `wallis` | Oberwallis: districts Goms, Östlich Raron, Brig, Visp, Westlich Raron and Leuk | BFS-L, WIKI | 2026-12-12 | Canton Valais / Wallis by the column `District`; the BFS carries the two Raron half-districts as one district. | W4: Wallis is the Oberwallis, as the sheet says, not the canton. | 63 |
| `lago-maggiore` | Shore municipalities of the Lago Maggiore in TI | TOPO, SEEN, WIKI | 2026-12-12 | As `murtensee`, with the Swiss part of the outline. | W17: without Gordola, whose boundary touches the lake on about 390 m at the Verzasca mouth. | 8 |
| `am-rhein` | Municipalities on the Rhine in SH, ZH, TG, AG, BL and BS | TOPO, OSM, WIKI | 2026-12-12 | A municipality counts when the centre line of the Rhine runs inside its polygon or within 10 m of it; the next candidate is 230 m away. | W20: the list as it is. Riehen is in; Eschenz (Untersee, above the river line) and Basadingen-Schlattingen are out. | 49 |
| `fricktal` | Bezirke Rheinfelden and Laufenburg | BFS-S | 2026-12-12 | Every municipality of the two districts in the snapshot. | None. | 31 |
| `zuercher-oberland` | Bezirke Hinwil, Uster and Pfäffikon | BFS-S | 2026-12-12 | Every municipality of the three districts in the snapshot. | None. | 31 |
| `rheintal` | Wahlkreis Rheintal (SG) | BFS-S | 2026-12-12 | Every municipality of the Wahlkreis in the snapshot. | W11: the Wahlkreis Rheintal only, not Werdenberg. | 13 |

Sum: **476** entries in 17 lists. A municipality may be in several lists (a shore municipality of the Thunersee is also in a Verwaltungskreis of `interlaken`).

Wachseldorn (Verwaltungskreis Thun) is the one municipality of these districts without a row in `towns.csv`: its only locality is filed under a neighbouring municipality (rule 2 of `../SOURCE.md`). It is in no list.

## Numbers, not town ids

`rule.municipalities` holds BFS municipality numbers (`towns.bfs_number`), not ids of `towns` rows. A venue matches a list through the BFS number of its town, so every locality of a municipality matches, and the seed needs no lookup by name. A circle matches through the venue's own coordinates, or else its town's. The numbers stand in `seed.json` only; this note names municipalities and never repeats a number.

## Circle centres

13 circles in 8 regions. A centre is one row of `data/geo/towns.csv`: `label` is that row's `name`, `lat` and `lng` are its coordinates unchanged, `km` is the radius of the sheet's rule. Where several rows carry the name, the row with the lowest ZIP is taken, the one the import keeps as the town (collapse rule in `../SOURCE.md`).

| Region | Centre row in `towns.csv` (ZIP, name) | Radius |
|---|---|---|
| `vierwaldstaettersee` | 6404 Greppen, 6048 Horw, 6003 Luzern, 6045 Meggen, 6354 Vitznau, 6353 Weggis: the main locality of each LU shore municipality | 10 km each |
| `winterthur` | 8400 Winterthur | 20 km |
| `thun` | 3600 Thun | 15 km |
| `aarau` | 5000 Aarau | 15 km |
| `interlaken` | 3800 Interlaken | 20 km |
| `st-gallen` | 9000 St. Gallen | 15 km |
| `rapperswil` | 8640 Rapperswil SG (municipality Rapperswil-Jona; not Rapperswil BE) | 10 km |
| `chur` | 7000 Chur | 20 km |

A circle ignores canton borders.

## Format

- `{"regions": [...]}`, 38 entries: the 11 hubs, then the 27 areas, each group in the order of the sheet. `zentralschweiz`, the last hub, is not in the sheet: it comes from R-58 (GH-24) and was seeded by the migration of #93. Each: `slug`, `name`, `type` (`hub` or `area`), `parent` (a slug or `null`), `main_keyword`, `is_lake`, `stated`, `rule`, `aliases` (further names for the home search, a list, mostly empty).
- `rule` always has three keys: `cantons` (lower-case codes, sorted), `municipalities` (BFS numbers, ascending, unique), `circles` (`label`, `lat`, `lng`, `km`; `km` an integer).
- UTF-8 without BOM, two-space indent, LF, final newline.
- Check figures: 38 regions, 11 hubs, 27 areas, 26 with a parent, 13 `stated`, 7 `is_lake`, 18 with cantons, 13 circles, 476 municipality entries, 49 of them in `am-rhein`.

The file was compiled by a script from the lists of the research session; no number in it was typed.

## `scripts/`

A record of how the lists were derived on 2026-12-12, kept as written, with the session's absolute paths replaced by `.`. No make target, test or command runs them, and they are not maintained.

- `scripts/lakes/` (6 files): the five lakes Vierwaldstättersee, Sempachersee, Hallwilersee, Zürichsee and Bodensee.
- `scripts/districts/` (13 files): canton Bern (districts, Bielersee, Thunersee), FR German-speaking, Murtensee, Oberwallis, Lago Maggiore, the Rhine, and the districts of Fricktal, Zürcher Oberland and Rheintal.

They call the URLs above and read and write their downloads in the working directory; the downloads and the tables of municipality names they produced are not in the repository.

## Yearly check

Municipalities merge on 1 January. After an update of `towns.csv`, run the tests: `RegionSeedTest` names every seeded number that no longer has a row in `towns` (a number that vanished in a merger). Replace it in `seed.json` by its successor from the BFS directory and write a migration that updates the rule of each region concerned.
