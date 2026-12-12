import json, subprocess, sys, urllib.parse, os
LAKES = {
 'sempachersee': (2648000,1216000,2660000,1228000),
 'hallwilersee': (2655000,1231000,2663000,1244000),
 'vierwaldstaettersee': (2658000,1190000,2694000,1220000),
 'zuerichsee': (2680000,1224000,2720000,1250000),
 'bodensee': (2704000,1254000,2768000,1286000),
}
def q(env, offset):
    p = {'geometryType':'esriGeometryEnvelope','geometry':','.join(map(str,env)),
         'layers':'all:ch.swisstopo.swissboundaries3d-gemeinde-flaeche.fill','tolerance':'0','sr':'2056',
         'returnGeometry':'true','geometryFormat':'geojson','timeInstant':'2026','limit':'50','offset':str(offset),
         'mapExtent':'0,0,0,0','imageDisplay':'0,0,0'}
    url='https://api3.geo.admin.ch/rest/services/api/MapServer/identify?'+urllib.parse.urlencode(p)
    out=subprocess.run(['curl','-s','-m','90',url],capture_output=True).stdout
    return json.loads(out)
for name,(x0,y0,x1,y1) in LAKES.items():
    if len(sys.argv)>1 and name not in sys.argv[1:]: continue
    feats={}
    step=8000
    x=x0
    while x<x1:
        y=y0
        while y<y1:
            off=0
            while True:
                d=q((x,y,min(x+step,x1),min(y+step,y1)),off)
                r=d.get('results')
                if r is None: print('ERR',name,x,y,str(d)[:200]); break
                for f in r: feats[f['id']]=f
                if len(r)<50: break
                off+=50
            y+=step
        x+=step
    json.dump(list(feats.values()),open(f'geo/{name}.json','w'))
    yrs={}
    for f in feats.values():
        p=f.get('properties') or f.get('attributes'); yrs[(p['jahr'],p['is_current_jahr'],p['objektart'])]=yrs.get((p['jahr'],p['is_current_jahr'],p['objektart']),0)+1
    print(name,len(feats),yrs)
    for f in feats.values():
        p=f.get('properties') or f.get('attributes')
        if p['objektart']!=0: print('  nonmunicipal:',f['id'],p['gemname'],p['kanton'],p['objektart'],p.get('objektart_lookup'))
