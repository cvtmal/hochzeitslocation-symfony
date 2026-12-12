import json, math, csv
exec(open('analyse.py').read().split("STEP=50.0")[0])
res=json.load(open('result.json'))
def hav(a,b,c,d):
    R=6371.0088; p1,p2=math.radians(a),math.radians(c); dl=math.radians(d-b)
    h=math.sin((p2-p1)/2)**2+math.cos(p1)*math.cos(p2)*math.sin(dl/2)**2
    return 2*R*math.asin(math.sqrt(h))
# shoreline samples again per lake (cheap variant: lake part ring vertices densified, no filtering of inner cantonal borders for hist parts is acceptable for distance upper bounds? no -> use ring vertices of all parts)
far={}
for lake,(hist,cur) in CFG.items():
    area=load_area(lake); parts=[load_hist(h) for h in hist]+[a for a in area if a.id in cur]
    def inlake(x,y): return any(p.has(x,y) for p in parts)
    pts=[]
    for p in parts:
        for r in p.rings:
            for i in range(len(r)-1):
                (x0,y0),(x1,y1)=r[i],r[i+1]; L=math.hypot(x1-x0,y1-y0); n=max(1,int(L/100))
                for k in range(n): pts.append((x0+(x1-x0)*k/n,y0+(y1-y0)*k/n))
    for s in res[lake]:
        for r in towns.get(str(s['bfs']),[]):
            E,N=lv95(float(r['lat']),float(r['lng']))
            d=0.0 if inlake(E,N) else min(math.hypot(E-x,N-y) for x,y in pts)/1000
            r['_d']=d
            if d>6: far.setdefault(lake,[]).append(f"{s['bfs']} {s['name']}: {r['zip']} {r['name']} {d:.1f} km")
        s['locs_detail']=sorted({(r['name']) for r in towns.get(str(s['bfs']),[])})
for k,v in far.items(): print('FAR',k,v)
print('--- LU rows')
K=(47.032340,8.281898)
for b in ('1056','1058','1061','1063','1068','1069'):
    for r in towns[b]:
        print(b,r['zip'],r['name'],r['lat'],r['lng'],r['population'],'km_to_Kriens=%.2f'%hav(float(r['lat']),float(r['lng']),*K))
