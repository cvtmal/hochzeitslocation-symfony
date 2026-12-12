import json, csv, math, sys, glob
ROOT='.'
def rings(geom):
    if geom['type']=='Polygon': return [r for r in geom['coordinates']]
    return [r for poly in geom['coordinates'] for r in poly]
class Poly:
    def __init__(s, geom, props, fid):
        s.rings=[[(p[0],p[1]) for p in r] for r in rings(geom)]; s.p=props; s.id=fid
        xs=[p[0] for r in s.rings for p in r]; ys=[p[1] for r in s.rings for p in r]
        s.bb=(min(xs),min(ys),max(xs),max(ys))
    def has(s,x,y):
        b=s.bb
        if x<b[0] or x>b[2] or y<b[1] or y>b[3]: return False
        c=False
        for r in s.rings:
            j=len(r)-1
            for i in range(len(r)):
                xi,yi=r[i]; xj,yj=r[j]
                if (yi>y)!=(yj>y) and x<(xj-xi)*(y-yi)/(yj-yi)+xi: c=not c
                j=i
        return c
def load_hist(i):
    d=json.load(open(glob.glob(f'geo/hist_{i}-*.json')[0])); f=d['feature']
    return Poly(f['geometry'],f.get('properties') or f.get('attributes'),str(f.get('id')))
def load_area(n):
    out=[]
    for f in json.load(open(f'geo/{n}.json')):
        out.append(Poly(f['geometry'],f.get('properties') or f.get('attributes'),str(f['id'])))
    return out
CFG={
 'sempachersee':(['10270'],[]),
 'hallwilersee':(['10253','10252'],[]),
 'vierwaldstaettersee':(['10244','10245','10246','10247','10248'],[]),
 'zuerichsee':(['10265','10264'],['9051']),
 'bodensee':([],['9329','9328']),
}
def lv95(lat,lng):
    p=(lat*3600-169028.66)/10000; l=(lng*3600-26782.5)/10000
    E=2600072.37+211455.93*l-10938.51*l*p-0.36*l*p*p-44.54*l**3
    N=1200147.07+308807.95*p+3745.25*l*l+76.63*p*p-194.56*l*l*p+119.79*p**3
    return E,N
towns={}
with open(ROOT+'/data/geo/towns.csv',newline='',encoding='utf-8') as fh:
    for r in csv.DictReader(fh):
        towns.setdefault(r['bfs_number'].strip(),[]).append(r)
STEP=50.0; OFF=40.0
res={}
for lake,(hist,cur) in CFG.items():
    if len(sys.argv)>1 and lake not in sys.argv[1:]: continue
    area=load_area(lake)
    munis=[a for a in area if a.p['objektart']==0]
    parts=[load_hist(h) for h in hist]+[a for a in area if a.id in cur]
    shore=[]; stat={}
    for part in parts:
        for r in part.rings:
            for i in range(len(r)-1):
                (x0,y0),(x1,y1)=r[i],r[i+1]; L=math.hypot(x1-x0,y1-y0)
                if L==0: continue
                n=max(1,int(round(L/STEP))); w=L/n
                nx,ny=-(y1-y0)/L,(x1-x0)/L
                for k in range(n):
                    t=(k+0.5)/n; x=x0+(x1-x0)*t; y=y0+(y1-y0)*t
                    a=(x+nx*OFF,y+ny*OFF); b=(x-nx*OFF,y-ny*OFF)
                    ia=part.has(*a); ib=part.has(*b)
                    if ia==ib: continue
                    inn,out=(a,b) if ia else (b,a)
                    if any(q.has(*out) for q in parts): continue
                    mo=next((m for m in munis if m.has(*out)),None)
                    mi=next((m for m in munis if m.has(*inn)),None)
                    if mo is None and mi is None: continue   # foreign / open-lake boundary
                    shore.append((x,y))
                    for m,key in ((mo,'out'),(mi,'in')):
                        if m is not None:
                            s=stat.setdefault(m.id,{'bfs':m.p['gde_nr'],'name':m.p['gemname'],'kt':m.p['kanton'],'out':0.0,'in':0.0})
                            s[key]+=w
    rows=[]
    for s in stat.values():
        t=towns.get(str(s['bfs']),[])
        dmin=None
        for r in t:
            E,N=lv95(float(r['lat']),float(r['lng']))
            d=min(math.hypot(E-x,N-y) for x,y in shore)
            dmin=d if dmin is None or d<dmin else dmin
        s['n']=len(t); s['locs']=sorted({r['name'] for r in t}); s['dmin_km']=None if dmin is None else round(dmin/1000,2)
        s['kt_csv']=sorted({r['canton_code'] for r in t})
        s['out']=round(s['out']); s['in']=round(s['in'])
        rows.append(s)
    rows.sort(key=lambda s:(s['kt'],s['bfs']))
    res[lake]=rows
    print('##',lake,'shore samples',len(shore),'parts',[ (p.id,p.p['gemname']) for p in parts])
    for s in rows:
        print(f"{s['bfs']:>5} {s['name']:<22} {s['kt']} out={s['out']:>6} in={s['in']:>6} csv_n={s['n']:>2} kt={','.join(s['kt_csv'])} dmin={s['dmin_km']} {';'.join(s['locs'])[:70]}")
old={}
try: old=json.load(open('result.json'))
except Exception: pass
old.update(res); json.dump(old,open('result.json','w'),ensure_ascii=False,indent=1)
