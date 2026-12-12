import sys, json
sys.path.insert(0,'./scripts')
from common import *
T=towns(); S=snapshot(); R=rhine_points(100)
CAN={'SH','ZH','TG','AG','BL','BS'}
tb={}
for t in T: tb.setdefault(t['bfs'],[]).append(t)
cand={}
missing=[]
for m in S:
    if m['canton'] not in CAN: continue
    locs=tb.get(m['bfs'])
    if not locs: missing.append(m); continue
    dmin=min(hav(t['lat'],t['lng'],p[1],p[0]) for t in locs for p in R)
    if dmin<=8: cand[m['bfs']]=round(dmin,2)
print('rhine pts',len(R),'cands',len(cand),'missing-from-towns in 6 cantons',[(m['bfs'],m['name'],m['canton'],m['district']) for m in missing])
# all snapshot municipalities absent from towns.csv (whole CH) count
print('CH municipalities absent from towns.csv:',sum(1 for m in S if m['bfs'] not in tb), 'towns bfs not in snapshot:',sorted(set(b for b in tb if b not in {m['bfs'] for m in S} and b<7000))[:30])
json.dump({'cand':cand,'missing':[m['bfs'] for m in missing]},open('./cand.json','w'))
