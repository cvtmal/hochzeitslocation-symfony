# `landing/seed.json`: source note

The 53 landing pages of the site: one per row of the page-structure sheet (Seitenstruktur) that has a literal URL, and `zentralschweiz`. `seed.json` is the source the migrations that seed `landing_pages` were written from; `LandingPageSeedTest` compares the migrated rows with it. Nothing imports the file at run time.

## Source

The tab «Seitenstruktur» of the project's Google workbook, as snapshot in `docs/harness/workbook/Seitenstruktur.csv` (read on 2026-12-12). Row numbers below are 1-based with the header as row 1; a cell with line breaks counts as one row.

A row is seeded when its type (column B) is Region (Hub), Teilgebiet, Art, Modifier or Kombi Region × Art and its URL (column D) is a literal path. That gives 52 of 56 rows. The 53rd page, `zentralschweiz`, is not in the sheet: it comes from R-58 (GH-24) and was seeded by the migration of #93.

## Fields

| Field | From | Rule |
|---|---|---|
| `slug` | D, URL | The path without its leading slash; the combination keeps its one inner slash (`zuerich/hochzeitssaal`). |
| `name` | C, Seite | As written. |
| `type` | B, Typ | Region (Hub) and Teilgebiet → `region`; Art → `kind` (all 11, also those that are a setting or an amenity and no venue kind); Modifier → `modifier`; Kombi Region × Art → `combo`. |
| `region` | D | The slug of the page's region in `data/geo/regions/seed.json`: a `region` page's own slug, the combination's first segment, otherwise `null`. |
| `parent` | J, Übergeordnet | The slug of the page named there. For a `region` page that is the page of its region's parent, the same 26 pairs as in `data/geo/regions/seed.json`; `am-rhein` says "mehrere" and has none. The combination hangs below `zuerich`. Kind and modifier pages have none. |
| `main_keyword` | E, Hauptkeyword | As written. |
| `criteria` | K, Regel / Inhalt | The rule as a search query of `/locations`, in the form the search writes it: a list for a parameter that takes several values, a string for a single value. A `region` page has `{}`, its region is the filter. |

Columns F to I, L and M are not seeded.

## Criteria

| Page | Rule in the sheet | `criteria` | Note |
|---|---|---|---|
| `hochzeitssaal` | Art = Saal/Eventhalle, Kapazität ≥ 80 | `{"kind": ["hall"], "capacity_min": "80"}` | A hall for fewer than 80 guests is on no kind page. |
| `bauernhof-scheune`, `schloss`, `restaurant`, `weingut`, `villa`, `schiff` | Art = … | `{"kind": ["farm_barn"]}`, `castle`, `restaurant`, `winery`, `villa`, `ship` | The main kind or a further kind. |
| `am-see` | Location hat einen See erfasst oder Merkmal Seeblick | `{"setting": ["lake"]}` | The feature "Seeblick" is not read. |
| `berge` | Lage = In den Bergen | `{"setting": ["mountains"]}` | |
| `im-freien` | Merkmal Garten/Essen im Freien | `{"amenity": ["outdoor_dining"]}` | |
| `mit-uebernachtung` | Merkmal Übernachtung | `{"amenity": ["overnight"]}` | |
| `guenstig` | Preisklasse = moderat | `{"price": ["moderate"]}` | |
| `kleine-hochzeit` | Kapazität ≤ 50 | `{"guests": "50"}` | The guest band up to 50. |
| `besondere-locations` | Redaktionelle Auswahl + Art «Besondere» | `{"kind": ["special"]}` | There is no editorial selection yet. |
| `zuerich/hochzeitssaal` | Region Zürich + Art Saal | as `hochzeitssaal`, with `region` `zuerich` | The 80 guests carry over. |

## Not seeded

| Row | Type | Seite | URL | Why |
|---|---|---|---|---|
| 74 | Teilgebiet | Nidwalden / Obwalden / Uri / Glarus | `nur Filter` | No page of their own; the venues show under Vierwaldstättersee and Ostschweiz. |
| 76 | Kombi Region × Art | Hochzeitssaal Ostschweiz / Solothurn / St. Gallen / Winterthur / Baselland | `/<region>/hochzeitssaal` | A pattern, no literal URL. |
| 77 | Kombi Region × Art | Scheune Ostschweiz, Bauernhof Aargau, Zürich am See | `/<region>/<art>` | A pattern, for later. |
| 78 | Modifier | Ausland | `/ausland/<land>` | A pattern, for a later phase. |

## Check figures

53 pages: 38 `region`, 11 `kind`, 3 `modifier`, 1 `combo`; 27 with a parent; 39 with a region.
