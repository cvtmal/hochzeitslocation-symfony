import json, sys, subprocess, urllib.parse, math
src, outprefix = sys.argv[1], sys.argv[2]
ring = json.load(open(src, encoding='utf-8'))['results'][0]['geometry']['rings'][0][:181]
def dist(a, b):
    return math.hypot((a[0]-b[0])*111320*math.cos(math.radians(a[1])), (a[1]-b[1])*110540)
tot = 0
for i in range(0, 180, 6):
    seg = ring[i:i+7]
    xs = [p[0] for p in seg]; ys = [p[1] for p in seg]
    geom = json.dumps({'paths': [[[round(x, 6), round(y, 6)] for x, y in seg]]}, separators=(',', ':'))
    params = {'geometry': geom, 'geometryType': 'esriGeometryPolyline', 'layers': 'all:ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill',
              'tolerance': '0', 'mapExtent': f"{min(xs)},{min(ys)},{max(xs)},{max(ys)}", 'imageDisplay': '1000,1000,96',
              'returnGeometry': 'false', 'sr': '4326', 'limit': '50', 'timeInstant': '2026'}
    url = 'https://api3.geo.admin.ch/rest/services/api/MapServer/identify?' + urllib.parse.urlencode(params)
    out = f"{outprefix}-{i:03d}.json"
    subprocess.run(['curl', '-sS', '-m', '60', '-A', 'research-client', '-o', out, url], capture_output=True, text=True)
    names = sorted({f['attributes']['gemname'] for f in json.load(open(out, encoding='utf-8'))['results']})
    ln = sum(dist(seg[k], seg[k+1]) for k in range(len(seg)-1))
    if 'Gordola' in names:
        tot += ln
        print(i, round(ln), names, [round(seg[0][0],5), round(seg[0][1],5)], [round(seg[-1][0],5), round(seg[-1][1],5)])
print('shore length in segments touching Gordola (upper bound, m):', round(tot))
