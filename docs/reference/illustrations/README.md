# Illustrationen (Ablage)

Die Illustrationen von Junus für hochzeitslocation.ch, als Quelle abgelegt. Nichts in diesem Ordner wird von der Seite geladen; was die Seite zeigt, liegt in `assets/images/`.

| Ordner | Inhalt | Anzahl |
|---|---|---|
| `01-lage/` | Am See, In den Bergen, Im Wald, Am Fluss, In der Stadt, Auf dem Land | 6 |
| `02-themen/` | Freie Trauung, Draussen, Mit Übernachtung | 3 |
| `03-gebaeudearten/` | die 13 Arten und «Alle Locations» | 14 |
| `04-regionen/` | alle Regionen und Unterregionen der Seite, Dateiname = Slug der Region | 37 |
| `05-funktionen/` | Hochzeitstipps, Locations in der Nähe | 2 |
| `06-alternativen/` | zweite Fassungen und freie Motive | 40 |
| `07-funktionen-svg/` | Karte, Hochzeitstipps, Merkliste, Location-Empfehlung als SVG, animiert und `statisch/` | 8 |
| `08-eintragen-animiert/` | die drei Kapitelbilder für das Eintragen im Konto: Location entdecken, Location präsentieren, Prüfen und veröffentlichen. SVG animiert, dazu `webp/` (animiert) und `statisch/` | 9 |

## Format

- PNG, 256 × 256 Pixel, quadratisch. Das Motiv steht auf einem beigen Grund (rund `#feede0`) mit leicht abgerundeten Ecken; ausserhalb der Ecken durchsichtig.
- Die Motive sind aus grösseren Rastern geschnitten, nicht einzeln in voller Grösse erzeugt. Für eine Darstellung über etwa 130 Pixel Breite sind sie auf scharfen Bildschirmen zu klein.
- Die SVG in `07-funktionen-svg/` bewegen sich alle 5,5 Sekunden kurz und stehen still, wenn «Bewegung reduzieren» eingestellt ist (steht im SVG selbst).
- `08-eintragen-animiert/`: 480 × 480 Pixel, weisser Grund, ohne Text, Schleife von 4 Sekunden. Die SVG tragen ihr Grundbild als eingebettetes WebP und die Bewegung als Vektor darüber, ohne Skript und ohne fremde Adressen (25 bis 35 KB); mit «Bewegung reduzieren» ruhen sie. Die animierten WebP sind verlustfrei und schwerer (130 bis 610 KB).

## Wo welche schon eingesetzt sind

- Startseite, Reihen «Nach Lage suchen» und «Kategorien durchsuchen»: `01-lage`, `03-gebaeudearten` und «Locations in der Nähe», als WebP ohne den beigen Grund in `assets/images/settings/` und `assets/images/kinds/`.
- Startseite, die drei Kacheln zwischen den Reihen: bis Ende 2026 die animierten `07-funktionen-svg` (Karte, Hochzeitstipps, Merkliste); seither ruhende Illustrationen im plastischen Stil als WebP in `assets/images/teasers/`.
- Location-Seite, Badge «Von Profis empfohlen»: `07-funktionen-svg/statisch/profi-empfehlung.svg` in `assets/images/badges/`.
- Noch nirgends: `02-themen`, `04-regionen`, `06-alternativen`, `08-eintragen-animiert` (gedacht für die Zwischenseiten des Eintragens, siehe das Issue zum Eintragen in drei Kapiteln).

## Herkunft

Mit einem KI-Bildgenerator erzeugt und von Junus zusammengestellt (Dezember 2026). Für die Seite gemacht, keine fremden Vorlagen.
