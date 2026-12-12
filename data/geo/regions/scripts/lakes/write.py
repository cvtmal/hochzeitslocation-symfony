import json
res=json.load(open('result.json'))
OUT='./.rpi-tracking/research/2026-12-12/subagents/region-municipalities-lakes.md'
API='https://api3.geo.admin.ch/rest/services/api/MapServer'
LAYER='ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill'
WIKI={'vierwaldstaettersee':'https://de.wikipedia.org/wiki/Vierwaldstättersee','sempachersee':'https://de.wikipedia.org/wiki/Sempachersee','hallwilersee':'https://de.wikipedia.org/wiki/Hallwilersee','zuerichsee':'https://de.wikipedia.org/wiki/Zürichsee','bodensee':'https://de.wikipedia.org/wiki/Bodensee'}
OUTLINE={
 'vierwaldstaettersee':'lake outline = features `10248-2015` (LU), `10247-2015` (UR), `10246-2015` (SZ), `10245-2015` (OW), `10244-2015` (NW), the last year the lake was a separate object; today its water is divided among the municipalities',
 'sempachersee':'lake outline = feature `10270-2015`, the last year the lake was a separate object; today its water is divided among the municipalities',
 'hallwilersee':'lake outline = features `10253-2015` (LU) and `10252-2015` (AG), the last year the lake was a separate object',
 'zuerichsee':'lake outline = current feature `9051` Zürichsee (ZH) plus `10265-2015` (SZ) and `10264-2015` (SG); the SZ and SG water is divided among the municipalities today',
 'bodensee':'lake outline = current features `9329` Bodensee (TG) and `9328` Bodensee (SG); `9329` reaches west to E 2706991 (Stein am Rhein) and contains the Swiss half of the Seerhein',
}
NOTES={
'vierwaldstaettersee':"""Wikipedia (Schiffländen table and infobox, first 100 000 characters read) names places in 19 of the 23: it has no entry for Emmetten, Ennetmoos (Alpnachersee, Rotzloch), Morschach (Urnersee) and Isenthal (Isleten, 0.76 km), which have no boat landing. The federal geometry gives each of them land on the shore and water in the lake.
- No miss: all 23 numbers are in towns.csv, cantons match.
- Bauen merged into Seedorf UR on 2021-01-01; towns.csv already has the locality Bauen under 1214.
- No shore, checked against the geometry: Kriens (1059), Stans (1509), Altdorf UR (1201), Schwyz (1372), Sarnen (1407), Ebikon, Adligenswil, Udligenswil.
- Küssnacht (1331) also holds Immensee, which lies on the Zugersee (4 km from this lake). Alpnach holds Pilatus Kulm, Weggis holds Rigi Kaltbad, Gersau holds Rigi Scheidegg, Morschach holds Stoos: mountain localities of shore municipalities.
- Largest distance of a municipality's nearest locality to the lake: Isenthal 3.58 km. All pass the 6 km check.""",
'sempachersee':"""Wikipedia names the same seven ("Sursee, Sempach, Oberkirch, Nottwil, Eich, Schenkon und Neuenkirch", section "Der See und seine Landschaft").
- No miss, no doubt. Neuenkirch (1.75 km of shore at Sempach Station) also holds Hellbühl, 5 km from the lake.""",
'hallwilersee':"""Wikipedia's list is the boat landings only: Seengen, Boniswil, Meisterschwanden, Birrwil, Beinwil am See, Aesch LU, Mosen (= Hitzkirch since 2009). It says Hallwil has no shore, which the geometry confirms.
- No miss: all 9 numbers are in towns.csv.
- Added by the federal geometry: Fahrwangen (4196), 0.53 km of shore between Meisterschwanden and Aesch; confirmed by https://de.wikipedia.org/wiki/Fahrwangen ("rund 500 Meter langen Uferstreifen am Hallwilersee").
- DOUBT, Beromünster (1081): 0.45 km of shore on the south-west bank between Beinwil am See and Mosen (E 2659150-2659294, N 1233414-1233750), the strip of the former municipality Schwarzenbach LU (merged 2004). Wikipedia does not mention it, but lists Aesch LU and Beinwil am See as neighbours, which fits. Its locality Schwarzenbach LU is 1.7 km from the lake, but Beromünster village, Gunzwil and Neudorf (7.6 km) are not lake places. A BFS rule with 1081 pulls all of Beromünster into the region. Without it the list is [1021, 1030, 4131, 4132, 4192, 4196, 4202, 4208].
- Hitzkirch (1030) has the same effect on a smaller scale: 8 localities, the shore is Mosen only (0.79 km); all are within 6 km.""",
'zuerichsee':"""Wikipedia's list "Gemeinden am Zürichsee" (section "Besiedlung und Bevölkerung") is the same 25: ZH 17, SZ 6, SG 2.
- No miss: all 25 numbers are in towns.csv. Horgen is 295 (since the merger with Hirzel, 2018) and Wädenswil 293 (since 2019); the old numbers 133 and 142 are not used.
- Not on the lake: Uznach (3339), Eschenbach SG (3342), Benken, Oetwil am See, Feusisberg.
- Smallest shore: Wollerau 0.91 km.
- 6 km check: every municipality passes. Zürich (261) has 24 rows; 9 of them (8037, 8046, 8048, 8049, 8050, 8051, 8052, 8057, 8064) are 6.1 to 8.8 km from the lake. Horgen holds Hirzel, Sihlbrugg Station and Sihlwald, Wädenswil holds Hütten and Schönenberg ZH, Richterswil holds Samstagern: hill localities, all within 6 km.""",
'bodensee':"""Wikipedia's infobox "Orte am Ufer" names only Rorschach, Arbon, Romanshorn, Kreuzlingen, Steckborn, so the list rests on the federal geometry.
- No miss: every number is in towns.csv.
- DOUBT, Seerhein: the federal lake object contains the Swiss half of the Seerhein. Tägerwilen (4696, 1.43 km, E 2727768-2728979) touches the Seerhein only. Gottlieben (4651, 1.92 km, E 2726076-2727721) lies "am linken Ufer des Seerheins" (https://de.wikipedia.org/wiki/Gottlieben) at its mouth into the Untersee. By the rule "not the Seerhein" both are left out of the BFS list above. With both: [3213, 3215, 3216, 3217, 3237, 4401, 4411, 4421, 4426, 4436, 4441, 4451, 4641, 4643, 4646, 4651, 4656, 4671, 4691, 4696, 4801, 4806, 4826, 4851, 4864] (25).
- Eschenz (4806) is kept: 3.78 km of shore from E 2709424 down to the end of the lake object at Stein am Rhein. Wagenhausen (4871) is on the Rhine below and does not touch the lake object. Stein am Rhein (2964, SH) touches it and is left out because of the canton.
- No shore: Tübach (3218), Rheineck, St. Margrethen (Alter Rhein), Dozwil, Roggwil TG.
- Smallest shore: Salmsach 0.45 km. All pass the 6 km check (largest nearest-locality distance: Altnau 1.25 km).""",
}
EXCL={'bodensee':{2964,4651,4696}}
order=['vierwaldstaettersee','sempachersee','hallwilersee','zuerichsee','bodensee']
L=[]
L.append('# Shore municipalities of five lakes, as BFS numbers in data/geo/towns.csv\n')
L.append('Checked 2026-12-12. Research only, no code changed.\n')
L.append('## Method\n')
L.append(f'- Primary source: swisstopo swissBOUNDARIES3D, layer `{LAYER}` (Gemeindegrenzen), read through `{API}/identify` with `timeInstant=2026`, `sr=2056`, `geometryFormat=geojson`. Map view: https://map.geo.admin.ch/?layers={LAYER} . `gde_nr` of a feature is the BFS-Gemeindenummer, state 2026.')
L.append('- A municipality is a shore municipality when its polygon lies on the land side of the lake outline. The outline was sampled every 50 m; the point 40 m outside decides the municipality, the point 40 m inside decides who owns the water. "shore km" is the sum of the samples, so it is an estimate, not a survey figure. For the divided lakes the land figure and the water figure agree within 0.3 km for every municipality, so none of the entries is a sliver of two misaligned datasets.')
L.append('- The number of each municipality was then looked up in `data/geo/towns.csv`; the canton of the rows was compared with the canton of the feature (all equal).')
L.append('- Distance check: towns.csv coordinates converted to LV95 (swisstopo approximate formulas, about 1 m), distance to the nearest shore sample. "min km" is the nearest locality of the municipality.')
L.append('- Second source per lake: the German Wikipedia lake article (WebFetch, read by a small model, so it is a cross-check and not the base of a list).\n')
for lake in order:
    rows=[r for r in res[lake] if r['bfs'] not in EXCL.get(lake,set())]
    rows.sort(key=lambda r:r['bfs'])
    L.append(f'## {lake}')
    L.append(f'Source: {API}/identify?layers=all:{LAYER}&timeInstant=2026 (checked 2026-12-12); {OUTLINE[lake]}. Second source: {WIKI[lake]} (checked 2026-12-12).\n')
    L.append('| bfs | municipality | canton | towns.csv localities (count) | shore km | min km |')
    L.append('|---|---|---|---|---|---|')
    for r in rows:
        L.append(f"| {r['bfs']} | {r['name']} | {r['kt']} | {', '.join(r['locs'])} ({r['n']}) | {r['out']/1000:.2f} | {r['dmin_km']:.2f} |")
    L.append('')
    L.append(f"BFS list: [{', '.join(str(r['bfs']) for r in rows)}]   ({len(rows)} numbers)")
    cant={}
    for r in rows: cant.setdefault(r['kt'],[]).append(r['bfs'])
    L.append('By canton: '+'; '.join(f"{k} [{', '.join(map(str,v))}]" for k,v in sorted(cant.items())))
    if lake=='vierwaldstaettersee': L.append(f"LU sub-list: [{', '.join(map(str,cant['LU']))}]")
    L.append('')
    L.append('Misses / doubts: '+NOTES[lake])
    L.append('')
L.append('## Circle centres (LU shore)')
L.append('One towns.csv row per LU shore municipality of the Vierwaldstättersee. Distance to Kriens (towns.csv `6010,Kriens,LU,1059,47.032340,8.281898`) by haversine, R = 6371.0088 km.\n')
L.append('| bfs | towns.csv row (zip, name) | lat | lng | km to Kriens | Kriens inside 10 km |')
L.append('|---|---|---|---|---|---|')
for b,z,n,la,ln,km in [(1056,'6404','Greppen','47.054945','8.430581',11.54),(1058,'6048','Horw','47.018818','8.312267',2.75),(1061,'6003','Luzern','47.048255','8.301126',2.29),(1063,'6045','Meggen','47.048205','8.371864',7.04),(1068,'6354','Vitznau','47.012668','8.482961',15.40),(1069,'6353','Weggis','47.033003','8.433912',11.52)]:
    L.append(f"| {b} | {z} {n} | {la} | {ln} | {km:.2f} | {'yes' if km<10 else 'no'} |")
L.append('')
L.append('- Kriens lies inside three circles: Luzern (2.29 km), Horw (2.75 km), Meggen (7.04 km).')
L.append('- Luzern has six rows, all named "Luzern" (6003, 6004, 6005, 6006, 6014, 6015); 6003 is the one nearest the station and old town. Kriens is 2.29 to 4.51 km from any of the six, so the choice does not change the result.')
L.append('- Horw: row 6048 Horw is the main locality; the other two rows are St. Niklausen LU (6005) and Kastanienbaum (6047). Weggis: row 6353 Weggis; the other row is Rigi Kaltbad (6356).')
open(OUT,'w',encoding='utf-8').write('\n'.join(L)+'\n')
for lake in order:
    rows=[r for r in res[lake] if r['bfs'] not in EXCL.get(lake,set())]
    print(lake,len(rows))
