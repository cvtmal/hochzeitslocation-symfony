import csv, sys, json, math, collections, re, unicodedata
snap, towns, gb, gt, out = sys.argv[1:6]
rows = list(csv.DictReader(open(snap, encoding='utf-8-sig', newline='')))
canton_of = {}
hist = {r['HistoricalCode']: r for r in rows}
def canton(r):
    while r['Level'] != '1': r = hist[r['Parent']]
    return r['ShortName']
muni = {int(r['BfsCode']): r for r in rows if r['Level'] == '3'}
dist = {r['Name']: r for r in rows if r['Level'] == '2'}
def members(dname):
    d = dist[dname]
    return sorted(int(r['BfsCode']) for r in rows if r['Level'] == '3' and r['Parent'] == d['HistoricalCode'])
def district_of(b): return hist[muni[b]['Parent']]['Name']
t = collections.defaultdict(list)
for r in csv.DictReader(open(towns, encoding='utf-8', newline='')):
    t[int(r['bfs_number'])].append(r)
def norm(s):
    s = unicodedata.normalize('NFKD', s.lower()); s = ''.join(c for c in s if not unicodedata.combining(c))
    return re.sub(r'[^a-z]+', ' ', s).strip()
namediff = []
def loc(b, expect_canton):
    rs = t.get(b, [])
    if not rs: return 'MISS (0)'
    names = []
    for r in rs:
        if r['name'] not in names: names.append(r['name'])
    wrong = sorted({r['canton_code'] for r in rs} - {expect_canton})
    first = norm(muni[b]['Name']).split(' ')[0]
    if not any(first in norm(n) for n in names): namediff.append((b, muni[b]['Name'], names))
    s = ', '.join(names) + ' (%d)' % len(rs)
    if wrong: s += ' [canton in towns.csv: %s]' % ','.join(wrong)
    return s
def shore(path):
    def key(p): return (round(p[0], 1), round(p[1], 1))
    def edges(rings):
        o = {}
        for r in rings:
            for a, b in zip(r, r[1:]):
                if key(a) != key(b): o[frozenset((key(a), key(b)))] = math.dist(a, b)
        return o
    d = json.load(open(path)); le = {}
    for f in d['results']:
        if f['attributes']['gde_nr'] >= 9000:
            for k, v in edges(f['geometry']['rings']).items():
                if k in le: del le[k]
                else: le[k] = v
    res = {}
    for f in d['results']:
        a = f['attributes']
        if a['gde_nr'] >= 9000: continue
        m = sum(v for k, v in edges(f['geometry']['rings']).items() if k in le)
        if m: res[a['gde_nr']] = (a['gemname'], a['kanton'], round(m))
    return res, round(sum(le.values()))
SNAP = 'https://www.agvchapp.bfs.admin.ch/api/communes/snapshot?date=01-09-2026'
GEO = 'https://api3.geo.admin.ch/rest/services/api/MapServer/identify?geometryType=esriGeometryEnvelope&geometry=%s&layers=all:ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill&tolerance=0&returnGeometry=true&sr=2056&timeInstant=2026&limit=200&imageDisplay=0,0,0&mapExtent=0,0,0,0'
L = []; counts = {}
def table(bs, extra=None, head=''):
    L.append('| bfs | municipality | canton | towns.csv localities (count) |' + head)
    L.append('|---|---|---|---|' + ('---|' * head.count('|')))
    for b in bs:
        c = canton(muni[b])
        L.append('| %d | %s | %s | %s |%s' % (b, muni[b]['Name'], c, loc(b, c), extra(b) if extra else ''))
def bfslist(bs, label='BFS list'):
    present = [b for b in sorted(set(bs)) if b in t]
    L.append(''); L.append('%s: [%s]' % (label, ', '.join(map(str, present)))); L.append('')
    return present
def misses(bs):
    return [b for b in sorted(set(bs)) if b not in t]
def be_count(bs): return sum(1 for b in set(bs) if b in t and any(r['canton_code'] == 'BE' for r in t[b]))
WACH = ('946 Wachseldorn (Verwaltungskreis Thun) has no row in towns.csv. Its only postal locality, 3618 Süderen, '
        'is in towns.csv under bfs 904 (Röthenbach im Emmental, Verwaltungskreis Emmental), because the PLZ 3618 spans both municipalities. '
        'No merger: 946 is valid in the snapshot (no ValidTo). 946 is left out of the BFS list; a venue geocoded to 3618 Süderen resolves to 904 and so to `emmental`, not to `berner-oberland`.')
L.append('# Region municipalities, canton Bern (BFS numbers checked against data/geo/towns.csv)')
L.append('')
L.append('Compiled 2026-12-12 by script from two downloads, saved under `.rpi-tracking/research/2026-12-12/subagents/raw/`:')
L.append('')
L.append('- `agvch/snapshot-2026-09-01.csv`: BFS «Amtliches Gemeindeverzeichnis der Schweiz», snapshot of 1 September 2026 (%d municipalities, 334 in BE). District = the level-2 parent of each municipality.' % len(muni))
L.append('- `geoadmin/identify-<lake>-2026.json`: swisstopo swissBOUNDARIES3D municipal areas, year 2026, through the geo.admin.ch API. Both lakes are their own polygons there (Bielersee BE 9149, NE 9150; Thunersee 9073), so a shore municipality is one whose boundary shares edges with the lake polygon; the shared length is given in metres and the municipalities found cover 100 % of each lake outline.')
L.append('- `wikipedia/<lake>.wikitext`: German Wikipedia articles, used as a cross-check only; neither has a list of Anliegergemeinden.')
L.append('')
L.append('towns.csv has 333 BFS numbers in canton BE; the snapshot has 334. The one difference is 946 Wachseldorn (see `berner-oberland`). Every BFS list below contains only numbers that occur in towns.csv.')
L.append('')
# 1
em = members('Verwaltungskreis Emmental')
L.append('## emmental'); L.append('Source: %s (checked 2026-12-12), Verwaltungskreis Emmental (district 245)' % SNAP); L.append('')
table(em); p = bfslist(em); counts['emmental'] = (len(p), be_count(em))
L.append('Misses / doubts: %s. 904 Röthenbach im Emmental also carries the locality 3618 Süderen, which is the village of Wachseldorn (Verwaltungskreis Thun); see `berner-oberland`.' % ('none' if not misses(em) else misses(em)))
L.append('')
# 2
se = members('Verwaltungskreis Seeland'); bi = members('Verwaltungskreis Biel/Bienne')
L.append('## seeland-vk'); L.append('Source: %s (checked 2026-12-12), districts 243 and 242' % SNAP); L.append('')
L.append('### Verwaltungskreis Seeland'); L.append(''); table(se); ps = bfslist(se)
L.append('### Verwaltungskreis Biel/Bienne'); L.append(''); table(bi); pb = bfslist(bi)
pall = bfslist(se + bi, 'BFS list (both, Verwaltungsregion Seeland)'); counts['seeland-vk'] = (len(pall), be_count(se + bi), len(ps), len(pb))
L.append('Misses / doubts: %s.' % ('none' if not misses(se + bi) else misses(se + bi)))
L.append('')
# 3
sb, lenb = shore(gb)
L.append('## bielersee'); L.append('Source: %s (checked 2026-12-12), lake outline %d m; cross-check https://de.wikipedia.org/wiki/Bielersee (section Uferorte, checked 2026-12-12)' % (GEO % '2571900,1209400,2584900,1220700', lenb)); L.append('')
inl2 = lambda b: ' %s | %d |' % (('yes (VK Seeland)' if b in se else 'yes (VK Biel/Bienne)' if b in bi else 'no (%s)' % district_of(b)), sb[b][2])
table(sorted(sb), inl2, ' in seeland-vk | shore m |'); p = bfslist(list(sb)); counts['bielersee'] = (len(p), be_count(list(sb)))
notin = [b for b in sorted(sb) if b not in se and b not in bi]
L.append('BFS list, canton BE only: [%s]' % ', '.join(str(b) for b in sorted(sb) if canton(muni[b]) == 'BE' and b in t))
L.append('BFS list, not in seeland-vk: [%s]' % ', '.join(map(str, notin))); L.append('')
L.append('Misses / doubts: %s. Not in seeland-vk: 723 La Neuveville (BE, Arrondissement administratif Jura bernois) and 6455 Le Landeron (NE). 494 Gals (1.8 km of shore between Erlach and the Zihlkanal) and 736 Hagneck (0.4 km at the Hagneckkanal mouth) have a shore by the official boundaries; the Wikipedia list of Uferorte names Hagneck but not Gals. The St. Petersinsel is split between 756 Twann-Tüscherz and 492 Erlach, both already in the list.' % ('none' if not misses(list(sb)) else misses(list(sb))))
L.append('')
# 4
st, lent = shore(gt)
L.append('## thunersee'); L.append('Source: %s (checked 2026-12-12), lake outline %d m; cross-check https://de.wikipedia.org/wiki/Thunersee (checked 2026-12-12, no list of shore municipalities)' % (GEO % '2614000,1166800,2630400,1177500', lent)); L.append('')
table(sorted(st), lambda b: ' %s | %d |' % (district_of(b).replace('Verwaltungskreis ', ''), st[b][2]), ' Verwaltungskreis | shore m |'); p = bfslist(list(st)); counts['thunersee'] = (len(p), be_count(list(st)))
L.append('Misses / doubts: %s. 581 Interlaken touches the lake polygon for only 422 m (the strip at the mouth of the Aare and the ship canal at the east end); it is in the list because the official boundary says so, but it is not commonly called a Thunersee municipality. All eleven are also in `berner-oberland`.' % ('none' if not misses(list(st)) else misses(list(st))))
L.append('')
# 5
L.append('## berner-oberland'); L.append('Source: %s (checked 2026-12-12), districts 247, 250, 249, 248 (Verwaltungsregion Oberland)' % SNAP); L.append('')
allo = []; sub = {}
for dn in ['Verwaltungskreis Thun', 'Verwaltungskreis Interlaken-Oberhasli', 'Verwaltungskreis Frutigen-Niedersimmental', 'Verwaltungskreis Obersimmental-Saanen']:
    ms = members(dn); allo += ms
    L.append('### ' + dn); L.append(''); table(ms); sub[dn] = len(bfslist(ms))
p = bfslist(allo, 'BFS list (all four)'); counts['berner-oberland'] = (len(p), be_count(allo), sub)
L.append('Misses / doubts: ' + WACH); L.append('')
# counts
L.append('## Plausibility counts'); L.append('')
L.append('| list | official municipalities | BFS numbers present in towns.csv | of these with canton BE in towns.csv |'); L.append('|---|---|---|---|')
for name, bs in [('emmental', em), ('seeland-vk', se + bi), ('seeland-vk / VK Seeland', se), ('seeland-vk / VK Biel/Bienne', bi), ('bielersee', list(sb)), ('thunersee', list(st)), ('berner-oberland', allo)] + [('berner-oberland / ' + k.replace('Verwaltungskreis ', 'VK '), members(k)) for k in sub]:
    L.append('| %s | %d | %d | %d |' % (name, len(set(bs)), sum(1 for b in set(bs) if b in t), be_count(bs)))
L.append('')
L.append('towns.csv BFS numbers of canton BE in total: 333. Not in any list above: Arrondissement administratif Jura bernois (39, of which 723 La Neuveville is in `bielersee`), Verwaltungskreis Oberaargau (43), Verwaltungskreis Bern-Mittelland (74).')
L.append('')
L.append('## Municipalities whose name occurs in none of their towns.csv locality names'); L.append('')
L.append('For information; the BFS number is right, the postal locality just has another name.'); L.append('')
seen = set()
for b, n, names in namediff:
    if b in seen: continue
    seen.add(b); L.append('- %d %s: %s' % (b, n, ', '.join(names)))
open(out, 'w', encoding='utf-8').write('\n'.join(L) + '\n')
print(counts); print('namediff', len(seen)); print('misses', misses(em + se + bi + list(sb) + list(st) + allo))
