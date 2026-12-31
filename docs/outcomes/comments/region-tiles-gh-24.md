Hoi Junus

Deine Regionen-Bilder sind jetzt auf der Startseite zu sehen, nicht mehr nur auf der jeweiligen Regionsseite.

- **Neu:** «Hochzeitslocations nach Region» ist eine Reihe mit Bildkacheln, gleich wie «Kategorien durchsuchen»: Bild, Name, Link zur Region, alphabetisch, mit Pfeilen am Desktop und zum Wischen am Handy. Sie steht nach der neunten Location-Reihe. Die Text-Links ganz unten sind weg.
- **Welche Regionen:** die elf Hauptregionen immer, jede andere, sobald sie eine veröffentlichte Location hat. Zentralschweiz zeigt das Bild vom Vierwaldstättersee. Eine Region ohne Bild bekommt das Kartenbild von «Finde Locations in deiner Nähe».
- **Anschauen:** `/#regionen`, der Link «Regionen» im Footer führt auch dorthin.
- **Vorlage und Stil:** `templates/search/home.html.twig` (Block `region_tiles`), `assets/styles/search/_home.scss` (`.card--tile`, `.home-row__list--eight`). Offene Pull Requests zur Startseite brauchen einen Rebase, `landing.html.twig` hat nur im Kopf geändert.
- **Texte:** `home.regions.*` in `translations/search+intl-icu.de.yaml`. Die Bilder liegen in `assets/images/regions/`.
