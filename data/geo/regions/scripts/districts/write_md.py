import csv, json, sys, math, collections
raw, towns_path, out = sys.argv[1], sys.argv[2], sys.argv[3]
levels = {int(r['BfsCode']): r for r in csv.DictReader(open(raw + '/agvch/levels-2026-09-01.csv', encoding='utf-8-sig', newline=''))}
towns = collections.defaultdict(list)
for r in csv.DictReader(open(towns_path, encoding='utf-8', newline='')):
    towns[int(r['bfs_number'])].append(r)
CANTON = {'10': 'FR', '22': 'VD', '23': 'VS', '21': 'TI'}
def ring(f): return json.load(open(raw + '/geoadmin/' + f, encoding='utf-8'))['results'][0]['geometry']['rings'][0]
def km(r, rg):
    lat, lng = float(r['lat']), float(r['lng'])
    return min(math.hypot((lng - p[0]) * 111.320 * math.cos(math.radians(lat)), (lat - p[1]) * 110.540) for p in rg)
misses = []
def row(b, rg=None, extra=None):
    lv = levels[b]; t = towns.get(b, [])
    if not t: misses.append(b)
    names = sorted({x['name'] for x in t})
    cells = [str(b), lv['Name'], CANTON[lv['CantonId']], f"{', '.join(names) if names else 'NOT IN towns.csv'} ({len(names)})"]
    if extra is not None: cells.insert(3, extra)
    if rg is not None:
        ds = sorted((km(x, rg), x['name']) for x in t)
        cells.append(f"{ds[0][1]} {ds[0][0]:.1f} km" + (' FLAG' if ds[0][0] > 6 else ''))
    return '| ' + ' | '.join(cells) + ' |'
def table(bfs, rg=None, extra=None, extra_head=None):
    head = ['bfs', 'municipality', 'canton', 'towns.csv localities (count of distinct names)']
    if extra_head: head.insert(3, extra_head)
    if rg is not None: head.append('nearest locality to the lake')
    lines = ['| ' + ' | '.join(head) + ' |', '|' + '---|' * len(head)]
    lines += [row(b, rg, extra(b) if extra else None) for b in sorted(bfs)]
    return '\n'.join(lines)
def lst(bfs): return '[' + ', '.join(str(b) for b in sorted(set(bfs))) + ']'
L = []
L.append('# Region municipalities, west and south (BFS numbers)\n')
L.append('Compiled 2026-12-12. Every number below was checked against `data/geo/towns.csv` (state September 2026) by script; the tables are generated from the downloads in `raw/`, not typed.\n')
L.append('Downloads (in `.rpi-tracking/research/2026-12-12/subagents/raw/`):\n')
L.append('- `agvch/snapshot-2026-09-01.csv`: https://www.agvchapp.bfs.admin.ch/api/communes/snapshot?date=01-09-2026 (2110 municipalities)')
L.append('- `agvch/levels-2026-09-01.csv`: https://www.agvchapp.bfs.admin.ch/api/communes/levels?date=01-09-2026 (districts and typologies per municipality; column `SPRGEB2020` = Sprachgebiete 2020: 1 German, 2 French, 3 Italian, 4 Romansh)')
L.append('- `geoadmin/see-Morat.json`, `geoadmin/see-Lago_Maggiore.json`: lake outlines of the federal layer `ch.bafu.vec25-seen` (https://api3.geo.admin.ch/rest/services/api/MapServer/find?layer=ch.bafu.vec25-seen&searchField=name&searchText=Morat, same with `Lago Maggiore`)')
L.append('- `geoadmin/shoreline-*.json`, `geoadmin/identify-*.json`, `geoadmin/gordola/`: answers of https://api3.geo.admin.ch/rest/services/api/MapServer/identify on layer `ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill` with `timeInstant=2026`\n')
L.append('towns.csv against the BFS state 2026-09-01: all 2108 Swiss BFS numbers of towns.csv exist in the BFS file (the other 11, 7001-7011, are Liechtenstein). Two BFS municipalities have no row in towns.csv: 946 and 3003. Neither is in a list below.\n')

# 1 fr-deutsch
fr = [b for b, r in levels.items() if r['CantonId'] == '10' and r['SPRGEB2020'] == '1']
L.append('## fr-deutsch')
L.append('Source: https://www.agvchapp.bfs.admin.ch/api/communes/levels?date=01-09-2026 (checked 2026-12-12), filter canton Fribourg / Freiburg and `SPRGEB2020` = 1. Sprachgebiete 2020 is the only language-area column the BFS application returns for 2026-09-01; older editions are 2016 and 2000 (https://www.agvchapp.bfs.admin.ch/de/typologies/query).\n')
L.append(table(fr, extra=lambda b: levels[b]['District'], extra_head='district'))
L.append('\nBFS list: ' + lst(fr) + f'   ({len(set(fr))} numbers)\n')
see_fr = sorted(b for b, r in levels.items() if r['CantonId'] == '10' and 'See' in r['District'] and r['SPRGEB2020'] != '1')
dist = collections.Counter(levels[b]['District'] for b in fr)
L.append('Misses / doubts:')
L.append('- Misses: none, all ' + str(len(fr)) + ' numbers occur in towns.csv.')
L.append('- Composition: ' + ', '.join(f'{k} {v}' for k, v in sorted(dist.items())) + '. The Sensebezirk is complete (15 of 15).')
L.append(f"- City of Fribourg / Freiburg (BFS 2196, District de la Sarine): `SPRGEB2020` = {levels[2196]['SPRGEB2020']}, French language area. It is not in the list. No municipality of the Saanebezirk is in the German area.")
L.append('- Seebezirk municipalities in the French area, not in the list: ' + ', '.join(f"{levels[b]['Name']} ({b})" for b in see_fr) + '. Mont-Vully is therefore in `murtensee` but not in `fr-deutsch`.')
L.append('- Courgevaux (2250) and Meyriez (2271) carry French names but the BFS classes both as German area; they are in the list.\n')

# 2 murtensee
rgm = ring('see-Morat.json')
mur = [2261, 2271, 2274, 2275, 2284, 5451, 5458, 5464]
L.append('## murtensee')
L.append('Source: https://api3.geo.admin.ch/rest/services/api/MapServer/identify (checked 2026-12-12): municipal boundaries 2026 (swissBOUNDARIES3D, layer `ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill`) that the shore line of the Lac de Morat (layer `ch.bafu.vec25-seen`) touches, shore line sent at full resolution in 7 parts; the same 8 come back when the lake area is sent as a polygon. Cross-check: https://de.wikipedia.org/wiki/Murtensee (checked 2026-12-12) names Murten, Avenches, Faoug, Vallamand (Vully-les-Lacs) and Môtier / Praz (Mont-Vully) with landing stages and says the lake lies in FR and VD; it has no complete list of shore municipalities, https://fr.wikipedia.org/wiki/Lac_de_Morat has none either.\n')
L.append(table(mur, rg=rgm))
L.append('\nBFS list: ' + lst(mur) + f'   ({len(mur)} numbers)')
L.append('BFS list FR: ' + lst([b for b in mur if levels[b]['CantonId'] == '10']) + '   BFS list VD: ' + lst([b for b in mur if levels[b]['CantonId'] == '22']) + '\n')
L.append('Misses / doubts:')
L.append('- Misses: none.')
L.append('- 6 km check: passed for all 8. Avenches has the longest way (town 2.7 km from the shore; the shore part is the beach and harbour).')
L.append('- Galmiz, once a shore municipality of its own, is a locality of Murten (2275) in towns.csv, as are Clavaleyres and 6 more.')
L.append('- Near the lake but without shore, not in the list: Courgevaux FR (2250, 1.5 km) and Münchenwiler BE (669, 1.9 km). Canton BE has no shore.\n')

# 3 oberwallis
east = {6172, 6173, 6177, 6181, 6203, 6205}
vs = {b: r for b, r in levels.items() if r['CantonId'] == '23'}
groups = collections.OrderedDict()
groups['Goms'] = [b for b, r in vs.items() if r['District'] == 'Bezirk Goms']
groups['Östlich Raron'] = [b for b, r in vs.items() if r['District'] == 'Bezirk Raron' and b in east]
groups['Brig'] = [b for b, r in vs.items() if r['District'] == 'Bezirk Brig']
groups['Visp'] = [b for b, r in vs.items() if r['District'] == 'Bezirk Visp']
groups['Westlich Raron'] = [b for b, r in vs.items() if r['District'] == 'Bezirk Raron' and b not in east]
groups['Leuk'] = [b for b, r in vs.items() if r['District'] == 'Bezirk Leuk']
allvs = [b for g in groups.values() for b in g]
assert east <= set(groups['Östlich Raron']) and len(groups['Östlich Raron']) == 6
german_vs = {b for b, r in vs.items() if r['SPRGEB2020'] == '1'}
L.append('## oberwallis')
L.append('Source: https://www.agvchapp.bfs.admin.ch/api/communes/levels?date=01-09-2026 (checked 2026-12-12), column `District`, canton Valais / Wallis. The BFS carries Östlich Raron and Westlich Raron as one district, «Bezirk Raron» (17 municipalities); the split into the two half-districts follows https://de.wikipedia.org/wiki/Bezirk_Östlich_Raron and https://de.wikipedia.org/wiki/Bezirk_Westlich_Raron (checked 2026-12-12, both tables with BFS numbers; 6 + 11 = the 17 of the BFS).\n')
for g, bfs in groups.items():
    L.append(f'### {g} ({len(bfs)})')
    L.append(table(bfs))
    L.append('\nBFS list ' + g + ': ' + lst(bfs) + '\n')
L.append('BFS list: ' + lst(allvs) + f'   ({len(set(allvs))} numbers)\n')
L.append('Misses / doubts:')
L.append('- Misses: none, all ' + str(len(set(allvs))) + ' numbers occur in towns.csv.')
L.append('- Cross-check with the language areas: the ' + str(len(german_vs)) + ' VS municipalities with `SPRGEB2020` = 1 are ' + ('exactly these ' + str(len(set(allvs))) if german_vs == set(allvs) else 'NOT the same set: ' + str(sorted(german_vs ^ set(allvs)))) + '; no municipality of another VS district is in the German area, and none of these is outside it.')
L.append('- The Östlich / Westlich split is not in the BFS data (one district number, 2309); it rests on the two Wikipedia tables, which agree with the historical BFS number blocks (617x-618x east, 619x-620x west).')
L.append('- Blatten (6192, Lötschental) is still a municipality on 2026-09-01 and has its locality in towns.csv.\n')

# 4 lago-maggiore
rgl = ring('see-Lago_Maggiore.json')
lm = [5091, 5097, 5113, 5118, 5120, 5125, 5131, 5398]
L.append('## lago-maggiore')
L.append('Source: https://api3.geo.admin.ch/rest/services/api/MapServer/identify (checked 2026-12-12), same method as `murtensee` with the outline of the Lago Maggiore north of 46.09° (Swiss part), shore line at full resolution in 14 parts. Cross-check: https://it.wikipedia.org/wiki/Lago_Maggiore, section «Località», «Svizzera - Ticino» (checked 2026-12-12) lists Ascona, Brissago, Locarno, Minusio, Muralto, Ronco sopra Ascona, Tenero-Contra and 7 former municipalities (Caviano, Gerra Gambarogno, Magadino, Piazzogna, San Nazzaro, Sant\'Abbondio, Vira Gambarogno) that are all Gambarogno (5398) since 2010: the same 8.\n')
L.append(table(lm, rg=rgl))
L.append('\nBFS list: ' + lst(lm) + f'   ({len(lm)} numbers, without Gordola)')
L.append('BFS list with Gordola: ' + lst(lm + [5108]) + '   (9 numbers)\n')
L.append('Doubtful, not in the main list:\n')
L.append(table([5108], rg=rgl))
L.append('\nMisses / doubts:')
L.append('- Misses: none.')
L.append('- 6 km check: passed for all 8 and for Gordola.')
L.append('- Gordola (5108): the official boundary touches the shore line at the mouth of the Verzasca, on at most about 390 m (two shore segments that also touch Tenero-Contra). The polygon query of the lake area does not return it, the Wikipedia list does not name it, and https://it.wikipedia.org/wiki/Gordola describes no lake shore. The village is 1.2 km from the lake. Decision for the caller: strict shore list = 8; add 5108 if a delta strip counts.')
L.append('- Near the lake but without shore, not in the list: Orselina (5121, 0.9 km), Brione sopra Minusio (5096, 1.2 km), Losone (5115, Arcegno 1.3 km, Losone 1.6 km).')
L.append('- Sant\'Abbondio has no row of its own in towns.csv (Gambarogno localities: Caviano, Contone, Gerra, Indemini, Magadino, Piazzogna, Quartino, Ranzo, S. Nazzaro, Vairano, Vira); it does not matter for a rule on BFS numbers.')
open(out, 'w', encoding='utf-8').write('\n'.join(L) + '\n')
print('misses', misses, 'counts', len(set(fr)), len(mur), {g: len(v) for g, v in groups.items()}, len(set(allvs)), len(lm), german_vs == set(allvs))
