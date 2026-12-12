import csv, json, math
RAW='.rpi-tracking/research/2026-12-12/subagents/raw'
LAT0=47.6; KX=111320*math.cos(math.radians(LAT0)); KY=111320
def proj(lon,lat): return (lon*KX, lat*KY)
def hav(lat1,lon1,lat2,lon2):
    R=6371.0088
    p1,p2=math.radians(lat1),math.radians(lat2)
    a=math.sin((p2-p1)/2)**2+math.cos(p1)*math.cos(p2)*math.sin(math.radians(lon2-lon1)/2)**2
    return 2*R*math.asin(math.sqrt(a))
def towns():
    with open('data/geo/towns.csv',encoding='utf-8',newline='') as f:
        rows=list(csv.DictReader(f))
    for r in rows:
        r['bfs']=int(r['bfs_number']); r['lat']=float(r['lat']); r['lng']=float(r['lng'])
    return rows
def snapshot():
    rows=list(csv.DictReader(open(RAW+'/agvch/snapshot-2026-09-01.csv',encoding='utf-8-sig')))
    by={r['HistoricalCode']:r for r in rows}
    out=[]
    for r in rows:
        if r['Level']!='3': continue
        d=by[r['Parent']]; c=by[d['Parent']]
        out.append({'bfs':int(r['BfsCode']),'name':r['Name'],'district':d['Name'],'district_bfs':d['BfsCode'],'canton':c['ShortName'],'valid_to':r['ValidTo']})
    return out
def rhine_points(step=25.0):
    d=json.load(open(RAW+'/osm-rhein/rhein_ways.json'))
    pts=[]
    for w in d['elements']:
        g=[(p['lon'],p['lat']) for p in w['geometry']]
        for (a,b) in zip(g,g[1:]):
            ax,ay=proj(*a); bx,by=proj(*b)
            L=math.hypot(bx-ax,by-ay); n=max(1,int(L/step))
            for i in range(n):
                t=i/n; pts.append((a[0]+(b[0]-a[0])*t, a[1]+(b[1]-a[1])*t))
        pts.append(g[-1])
    return pts
