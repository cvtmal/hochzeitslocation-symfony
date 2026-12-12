import sys, json
sys.path.insert(0,'./scripts')
from common import *
T=towns(); S=snapshot(); R=rhine_points(100)
tb={}
for t in T: tb.setdefault(t['bfs'],[]).append(t)
sb={m['bfs']:m for m in S}
dist={r['bfs']:r for r in json.load(open('./dist.json'))}
SNAP='https://www.agvchapp.bfs.admin.ch/api/communes/snapshot?date=01-09-2026'
out=[]; summary=[]
def locs(b):
    l=tb.get(b,[])
    names=sorted({t['name'] for t in l})
    return f"{', '.join(names)} ({len(l)})" if l else 'NONE (0)'
def namefit(m):
    l=tb.get(m['bfs'],[])
    base=m['name'].split(' (')[0]
    return any(t['name']==base or t['name'].startswith(base+' ') or t['name']==m['name'] for t in l)
def bfslist(ms): return '['+', '.join(str(b) for b in sorted({m['bfs'] for m in ms}))+']'
def district_section(title, parts, note=''):
    """parts: list of (label, canton, district name, in_main)"""
    out.append(f'## {title}')
    out.append(f'Source: {SNAP} (checked 2026-12-12; BFS «Amtliches Gemeindeverzeichnis der Schweiz», state 01.09.2026; raw copy `raw/agvch/snapshot-2026-09-01.csv`, lists derived by script from `Level`/`Parent`)')
    if note: out.append(''); out.append(note)
    main=[]; misses=[]; differ=[]
    for label,canton,dname,in_main in parts:
        ms=sorted([m for m in S if m['canton']==canton and m['district']==dname],key=lambda m:m['bfs'])
        out.append(''); out.append(f'### {label} ({len(ms)} municipalities, district BFS no. {ms[0]["district_bfs"]})'); out.append('')
        out.append('| bfs | municipality | canton | towns.csv localities (count) |'); out.append('|---|---|---|---|')
        for m in ms:
            out.append(f"| {m['bfs']} | {m['name']} | {canton} | {locs(m['bfs'])} |")
            if m['bfs'] not in tb: misses.append(m)
            elif not namefit(m): differ.append(m)
        out.append(''); out.append(f'BFS list ({label}): {bfslist(ms)}')
        if in_main: main+=ms
        summary.append((title,label,len(ms)))
    out.append(''); out.append(f'BFS list: {bfslist(main)}   ({len(main)} numbers, sorted ascending, unique)')
    md='Misses / doubts: '
    md+=('official numbers absent from towns.csv: '+', '.join(f"{m['bfs']} {m['name']}" for m in misses)) if misses else 'no misses; every official number occurs in towns.csv.'
    if differ: md+=' Municipality name not among its locality names (number still correct, localities are its villages): '+'; '.join(f"{m['bfs']} {m['name']} → {locs(m['bfs'])}" for m in differ)+'.'
    out.append(md); out.append('')
    summary.append((title,'MAIN',len(main),len(misses)))
    return main

# ---------- am-rhein
out.append('# Region municipality lists: Rhine and districts')
out.append('')
out.append('Research 2026-12-12. All BFS numbers are checked against `data/geo/towns.csv` (state September 2026, 4,070 rows). District lists come from the BFS municipality directory snapshot of 01.09.2026 (2,110 municipalities; only 946 Wachseldorn BE and 3003 Schönengrund AR have no row in towns.csv, neither is in a list here). No municipality of any list below carries an end date (`ValidTo`) in the snapshot, so none is part of a merger on 01.01.2027.')
out.append('')
out.append('Raw files: `.rpi-tracking/research/2026-12-12/subagents/raw/` (`agvch/` directory snapshot, `osm-rhein/` river centre line, `geoadmin-gemeinde/` 149 municipality polygons).')
out.append('')
out.append('## am-rhein')
out.append('Source: municipality areas swissBOUNDARIES3D 2026 from https://api3.geo.admin.ch/rest/services/api/MapServer/ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill/<bfs>?geometryFormat=geojson&sr=4326 (the layer shown on https://map.geo.admin.ch, checked 2026-12-12), intersected with the OpenStreetMap centre line of the Rhine (`waterway=river`, `name=Rhein`, bbox 47.45,7.55,47.75,8.90, 58 ways, via https://overpass-api.de/api/interpreter, checked 2026-12-12). Cross-check: https://de.wikipedia.org/wiki/Hochrhein (checked 2026-12-12), section «Städte und Landschaften»: all 14 Swiss places named there are covered (Kaiserstuhl and Bad Zurzach are now in 4324 Zurzach).')
out.append('')
out.append('Method: 149 candidate municipalities of SH, ZH, TG, AG, BL, BS (a towns.csv locality within 8 km of the centre line). A municipality is "on the Rhine" when the centre line runs inside its polygon or within 10 m of it (the boundary is mid-river where the Rhine is a border). Result: 49 municipalities at 0–9 m; the next one is at 230 m (Rorbas), so the cut is unambiguous. For every municipality from 230 m to 900 m the script checked what lies between it and the river: always another Swiss municipality (or Germany for Wasterkingen).')
out.append('')
out.append('Stretch: the OSM river line runs from the Stein am Rhein bridge (lon 8.859, outflow of the Untersee) to the border below Basel (lon 7.585). **TG cut:** only municipalities on that river line count, which gives Wagenhausen, Diessenhofen and Schlatt. Eschenz is cut off (its shore is the Untersee and the Werd islands above the river line; Stein am Rhein\'s part south of the river lies between), and so are Mammern, Steckborn and every other Untersee municipality.')
out.append('')
rh=[m for m in S if m['bfs'] in dist and dist[m['bfs']]['dmin'] is not None and dist[m['bfs']]['dmin']<=10]
flags=[]
for canton in ['SH','ZH','TG','AG','BL','BS']:
    ms=sorted([m for m in rh if m['canton']==canton],key=lambda m:m['bfs'])
    out.append(f'### {canton} ({len(ms)})'); out.append('')
    out.append('| bfs | municipality | canton | towns.csv localities (count) | polygon to centre line (m) | river frontage (m, approx.) | nearest locality to river (km) |'); out.append('|---|---|---|---|---|---|---|')
    for m in ms:
        d=dist[m['bfs']]
        near=min(hav(t['lat'],t['lng'],p[1],p[0]) for t in tb[m['bfs']] for p in R)
        out.append(f"| {m['bfs']} | {m['name']} | {canton} | {locs(m['bfs'])} | {d['dmin']} | {d['front_m']} | {near:.1f} |")
        if near>5: flags.append(f"{m['bfs']} {m['name']} nearest locality {near:.1f} km")
        m['_near']=near
    out.append(''); out.append(f'BFS list ({canton}): {bfslist(ms)}'); out.append('')
    summary.append(('am-rhein',canton,len(ms)))
out.append(f'BFS list: {bfslist(rh)}   ({len(rh)} numbers, sorted ascending, unique)')
out.append('')
out.append('Misses / doubts:')
out.append('- No misses: all 49 numbers occur in towns.csv.')
out.append('- 5 km sanity check: '+('flagged: '+'; '.join(flags) if flags else f"passed for all 49; the largest distance from a municipality's nearest locality to the centre line is {max(m['_near'] for m in rh):.1f} km ({max(rh,key=lambda m:m['_near'])['name']})."))
out.append('- **4536 Basadingen-Schlattingen (TG) is NOT in the list**, although the task named it as an example. Its polygon ends 441 m from the centre line; the strip along the river there belongs to Diessenhofen. Its localities are 2.4 km (Basadingen) and 1.6 km (Schlattingen) from the river. Add 4536 by hand if the region should include it as "near the Rhine".')
out.append('- **4806 Eschenz (TG) is NOT in the list** (cut above). It lies opposite Stein am Rhein at the outflow of the Untersee, 457 m from the east end of the river line. Add 4806 if the outflow should count.')
out.append('- **2703 Riehen (BS)** is in the list on a technicality: its polygon reaches the middle of the river at the Hörnli over roughly 0.1–0.2 km (9 m to the centre line, the line never runs inside it). The towns.csv locality Riehen is 2.1 km from the river. Drop 2703 if only real riverside municipalities are wanted.')
out.append('- **4161 Eiken (AG)** touches the river over roughly 0.2 km only (Sisslerfeld); the village is 2.3 km inland. Kept, because the territory does touch.')
out.append('- Not on the river, although close (polygon to centre line): Rorbas 230 m, Klingnau 324 m (Aare), Obermumpf 327 m, Bülach 384 m, Benken ZH 641 m, Münchwilen AG 657 m, Zeiningen 724 m, Wasterkingen 738 m, Olsberg 820 m, Zuzgen 867 m, Bettingen 1007 m.')
out.append('- Municipality names that differ from their towns.csv localities: 4324 Zurzach (localities Bad Zurzach, Kaiserstuhl AG, Rekingen AG, Rietheim, Rümikon AG and others), 4184 Mettauertal (Etzgen, Mettau and others), 34 Laufen-Uhwiesen (Nohl, Uhwiesen), 57 Freienstein-Teufen (Freienstein, Teufen ZH). The numbers are right.')
out.append('- The frontage column is an estimate (centre-line points within 60 m of the polygon, 25 m steps), good for telling a corner from a real bank, not for more.')
out.append('- Büsingen am Hochrhein (German exclave) is not Swiss and has no Swiss BFS municipality number in this list.')
out.append('')
summary.append(('am-rhein','MAIN',len(rh),0))

district_section('fricktal',[('Bezirk Rheinfelden','AG','Bezirk Rheinfelden',True),('Bezirk Laufenburg','AG','Bezirk Laufenburg',True)])
district_section('zuercher-oberland',[('Bezirk Hinwil','ZH','Bezirk Hinwil',True),('Bezirk Uster','ZH','Bezirk Uster',True),('Bezirk Pfäffikon','ZH','Bezirk Pfäffikon',True)])
district_section('rheintal',[('Wahlkreis Rheintal (the main list)','SG','Wahlkreis Rheintal',True),('Wahlkreis Werdenberg (SEPARATE, not part of the main list)','SG','Wahlkreis Werdenberg',False)],
  note='The main `BFS list` below holds the Wahlkreis Rheintal only. Werdenberg is given for a later decision and is not in it.')

# ---------- circles
out.append('## Circle centres')
out.append('Source: `data/geo/towns.csv` (checked 2026-12-12). Distances are haversine (R = 6371.0088 km) from the centre row to every row of towns.csv; the count is the number of distinct `bfs_number` values with at least one locality inside the circle (the centre municipality included).')
out.append('')
out.append('| centre | zip | name | canton | bfs | lat | lng | radius (km) | distinct BFS in circle | localities in circle | rows with this name |'); out.append('|---|---|---|---|---|---|---|---|---|---|---|')
C=[('Winterthur','Winterthur','ZH',20),('Thun','Thun','BE',15),('St. Gallen','St. Gallen','SG',15),('Aarau','Aarau','AG',15),('Interlaken','Interlaken','BE',20),('Rapperswil SG (municipality Rapperswil-Jona)','Rapperswil SG','SG',10),('Chur','Chur','GR',20)]
cen={}
for label,name,canton,rad in C:
    rows=sorted([t for t in T if t['name']==name and t['canton_code']==canton],key=lambda t:int(t['zip']))
    c=rows[0]; cen[name]=c
    ins=[t for t in T if hav(c['lat'],c['lng'],t['lat'],t['lng'])<=rad]
    nb=len({t['bfs'] for t in ins}); li=sum(1 for t in ins if t['canton_code']=='LI')
    zs=', '.join(t['zip'] for t in rows)
    out.append(f"| {label} | {c['zip']} | {c['name']} | {c['canton_code']} | {c['bfs']} | {c['lat']:.6f} | {c['lng']:.6f} | {rad} | {nb} | {len(ins)} | {len(rows)} ({zs}){'; lowest ZIP taken' if len(rows)>1 else ''} |")
    summary.append(('circle',name,rad,nb,len(ins),li, sorted({t['canton_code'] for t in ins})))
d=hav(cen['Thun']['lat'],cen['Thun']['lng'],cen['Interlaken']['lat'],cen['Interlaken']['lng'])
out.append('')
out.append(f'Straight-line distance Thun (3600) – Interlaken (3800): **{d:.1f} km**. The Thun circle (15 km) and the Interlaken circle (20 km) therefore overlap ({15+20} km of radii against {d:.1f} km), and the row `3600 Thun` itself lies inside the Interlaken circle of 20 km (not the other way round: Interlaken is outside Thun\'s 15 km).')
out.append('')
out.append('Notes:')
out.append('- Winterthur, Thun, St. Gallen and Aarau have several rows with the same name (one per ZIP); the lowest ZIP is taken, which is also the row the import keeps as the town (collapse rule in `data/geo/SOURCE.md`). `Aarau Rohr` (5032) is a different name and not a candidate.')
out.append('- Rapperswil: the SG locality is the row `8640 Rapperswil SG` (BFS 3340 = Rapperswil-Jona); `3255 Rapperswil BE` is another place.')
out.append('- The Interlaken circle reaches two rows outside BE: `3801 Jungfraujoch` (canton VS in towns.csv, 18.0 km) and `6196 Marbach LU` (19.7 km).')
out.append('- No circle contains a Liechtenstein row.' if not any(s[0]=='circle' and s[5] for s in summary) else '- Liechtenstein rows inside a circle: '+', '.join(f"{s[1]} {s[5]}" for s in summary if s[0]=='circle' and s[5]))
out.append('')
open('.rpi-tracking/research/2026-12-12/subagents/region-municipalities-rhein-districts.md','w',encoding='utf-8').write('\n'.join(out))
for s in summary: print(s)
print('Thun-Interlaken',round(d,2),'flags',flags)
