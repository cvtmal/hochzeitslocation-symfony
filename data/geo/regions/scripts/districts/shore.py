import json, sys, subprocess, urllib.parse
src, out, step, tol, latmin = sys.argv[1], sys.argv[2], int(sys.argv[3]), sys.argv[4], float(sys.argv[5])
d = json.load(open(src, encoding='utf-8'))
ring = d['results'][0]['geometry']['rings'][0]
pts = [p for p in ring if p[1] >= latmin][::step]
pts.append(pts[0])
xs = [p[0] for p in pts]; ys = [p[1] for p in pts]
geom = json.dumps({'rings': [[[round(x, 5), round(y, 5)] for x, y in pts]]}, separators=(',', ':'))
ext = f"{min(xs)},{min(ys)},{max(xs)},{max(ys)}"
params = {'geometry': geom, 'geometryType': 'esriGeometryPolygon', 'layers': 'all:ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill',
          'tolerance': tol, 'mapExtent': ext, 'imageDisplay': '1000,1000,96', 'returnGeometry': 'false', 'sr': '4326', 'limit': '200', 'timeInstant': sys.argv[6]}
url = 'https://api3.geo.admin.ch/rest/services/api/MapServer/identify?' + urllib.parse.urlencode(params)
print('points', len(pts), 'url length', len(url))
r = subprocess.run(['curl', '-sS', '-m', '90', '-A', 'research-client', '-o', out, '-w', '%{http_code} %{size_download}', url], capture_output=True, text=True)
print(r.stdout, r.stderr[:300])
try:
    res = json.load(open(out, encoding='utf-8'))
except Exception as e:
    print('not json', e); sys.exit(0)
if 'results' not in res:
    print(str(res)[:500]); sys.exit(0)
seen = {}
for f in res['results']:
    a = f.get('attributes', {})
    if a.get('is_current_jahr'):
        seen[(a.get('gde_nr'), a.get('gemname'), a.get('kanton'))] = (a.get('jahr'), a.get('objektart_lookup'))
print('features', len(res['results']), 'current', len(seen))
for k in sorted(seen, key=str): print(' ', k, seen[k])
if not seen and res['results']:
    print(json.dumps(res['results'][0].get('attributes'), ensure_ascii=False)[:1200])
