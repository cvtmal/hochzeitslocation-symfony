import json, sys, subprocess, urllib.parse, collections
src, outprefix, latmin, chunk = sys.argv[1], sys.argv[2], float(sys.argv[3]), int(sys.argv[4])
ring = json.load(open(src, encoding='utf-8'))['results'][0]['geometry']['rings'][0]
found = collections.Counter(); n = 0
i = 0
while i < len(ring) - 1:
    seg = ring[i:i + chunk + 1]; i += chunk
    seg = [p for p in seg if p[1] >= latmin]
    if len(seg) < 2: continue
    xs = [p[0] for p in seg]; ys = [p[1] for p in seg]
    geom = json.dumps({'paths': [[[round(x, 5), round(y, 5)] for x, y in seg]]}, separators=(',', ':'))
    params = {'geometry': geom, 'geometryType': 'esriGeometryPolyline', 'layers': 'all:ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill',
              'tolerance': '0', 'mapExtent': f"{min(xs)},{min(ys)},{max(xs)},{max(ys)}", 'imageDisplay': '1000,1000,96',
              'returnGeometry': 'false', 'sr': '4326', 'limit': '200', 'timeInstant': '2026'}
    url = 'https://api3.geo.admin.ch/rest/services/api/MapServer/identify?' + urllib.parse.urlencode(params)
    out = f"{outprefix}-{n:02d}.json"; n += 1
    r = subprocess.run(['curl', '-sS', '-m', '90', '-A', 'research-client', '-o', out, '-w', '%{http_code}', url], capture_output=True, text=True)
    try:
        res = json.load(open(out, encoding='utf-8'))['results']
    except Exception as e:
        print('chunk', n, 'failed', r.stdout, e); continue
    names = sorted({(f['attributes']['gde_nr'], f['attributes']['gemname'], f['attributes']['kanton']) for f in res})
    for k in names: found[k] += 1
    print(n, len(seg), r.stdout, [k[1] for k in names])
print('ALL:')
for k in sorted(found): print(' ', k, found[k])
