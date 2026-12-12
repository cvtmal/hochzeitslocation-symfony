import csv, json, sys, math, collections
geo, towns_path = sys.argv[1], sys.argv[2]
towns = collections.defaultdict(list)
for r in csv.DictReader(open(towns_path, encoding='utf-8', newline='')):
    towns[int(r['bfs_number'])].append(r)
def ring(f): return json.load(open(geo + '/' + f, encoding='utf-8'))['results'][0]['geometry']['rings'][0]
def d(lat, lng, p):
    return math.hypot((lng - p[0]) * 111.320 * math.cos(math.radians(lat)), (lat - p[1]) * 110.540)
def mind(r, rg): return min(d(float(r['lat']), float(r['lng']), p) for p in rg)
lakes = {'murtensee': (ring('see-Morat.json'), [2261, 2271, 2274, 2275, 2284, 5451, 5458, 5464], ('FR', 'VD', 'BE')),
         'lago-maggiore': ([p for p in ring('see-Lago_Maggiore.json')], [5091, 5097, 5108, 5113, 5118, 5120, 5125, 5131, 5398], ('TI',))}
for name, (rg, lst, cantons) in lakes.items():
    print('==', name)
    for b in lst:
        t = towns.get(b, [])
        ds = sorted((round(mind(r, rg), 2), r['name']) for r in t)
        print(' ', b, len(t), 'nearest', ds[0] if ds else 'MISSING', 'farthest', ds[-1] if ds else '', 'FLAG >6km' if not ds or ds[0][0] > 6 else '', '|', ', '.join(sorted({r['name'] for r in t})))
    print('  other municipalities with a locality within 2 km:')
    near = {}
    for b, t in towns.items():
        if b in lst: continue
        for r in t:
            if r['canton_code'] in cantons:
                x = mind(r, rg)
                if x <= 2.0: near.setdefault(b, []).append((round(x, 2), r['name'], r['canton_code']))
    for b in sorted(near): print('   ', b, sorted(near[b]))
