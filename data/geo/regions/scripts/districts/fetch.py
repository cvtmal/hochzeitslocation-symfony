import sys, json, os, time, urllib.request
sys.path.insert(0,'./scripts')
from common import RAW
c=json.load(open('./cand.json'))
ids=sorted(int(k) for k in c['cand'])
ok=0; bad=[]
for b in ids:
    p=f'{RAW}/geoadmin-gemeinde/{b}.json'
    if os.path.exists(p) and os.path.getsize(p)>200: ok+=1; continue
    url=f'https://api3.geo.admin.ch/rest/services/api/MapServer/ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill/{b}?geometryFormat=geojson&sr=4326'
    try:
        data=urllib.request.urlopen(urllib.request.Request(url,headers={'User-Agent':'research-client'}),timeout=60).read()
        json.loads(data)
        open(p,'wb').write(data); ok+=1
    except Exception as e:
        bad.append((b,str(e)[:80]))
    time.sleep(0.15)
print('ok',ok,'bad',bad)
