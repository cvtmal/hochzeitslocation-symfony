import json, math
exec(open('analyse.py').read().split("STEP=50.0")[0])
area=load_area('hallwilersee'); munis=[a for a in area if a.p['objektart']==0]
parts=[load_hist('10253'),load_hist('10252')]
pts={}
for part in parts:
    for r in part.rings:
        for i in range(len(r)-1):
            (x0,y0),(x1,y1)=r[i],r[i+1]; L=math.hypot(x1-x0,y1-y0)
            if L==0: continue
            n=max(1,int(round(L/50))); nx,ny=-(y1-y0)/L,(x1-x0)/L
            for k in range(n):
                t=(k+0.5)/n; x=x0+(x1-x0)*t; y=y0+(y1-y0)*t
                a=(x+nx*40,y+ny*40); b=(x-nx*40,y-ny*40)
                ia=part.has(*a); ib=part.has(*b)
                if ia==ib: continue
                out=b if ia else a
                if any(q.has(*out) for q in parts): continue
                m=next((m for m in munis if m.has(*out)),None)
                if m: pts.setdefault((m.p['gde_nr'],m.p['gemname']),[]).append((x,y))
for k,v in sorted(pts.items()):
    xs=[p[0] for p in v]; ys=[p[1] for p in v]
    print(k,len(v),'E',round(min(xs)),round(max(xs)),'N',round(min(ys)),round(max(ys)))
