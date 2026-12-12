import csv, sys, collections
raw, towns_path = sys.argv[1], sys.argv[2]
levels = list(csv.DictReader(open(raw + '/levels-2026-09-01.csv', encoding='utf-8-sig', newline='')))
snap = list(csv.DictReader(open(raw + '/snapshot-2026-09-01.csv', encoding='utf-8-sig', newline='')))
towns = collections.defaultdict(list)
for r in csv.DictReader(open(towns_path, encoding='utf-8', newline='')):
    towns[int(r['bfs_number'])].append(r)
print('levels rows', len(levels), 'snapshot level3', sum(1 for r in snap if r['Level'] == '3'), 'towns bfs', len(towns))
lv_codes = {int(r['BfsCode']) for r in levels}
print('towns bfs not in levels:', sorted(set(towns) - lv_codes)[:40], len(set(towns) - lv_codes))
print('levels bfs not in towns:', len(lv_codes - set(towns)), sorted(lv_codes - set(towns))[:60])
def show(rows):
    for r in sorted(rows, key=lambda r: int(r['BfsCode'])):
        b = int(r['BfsCode']); t = towns.get(b, [])
        names = sorted({x['name'] for x in t})
        print(f"  {b}\t{r['Name']}\t{r['District']}\tSPR={r['SPRGEB2020']}\t{len(t)}\t{', '.join(names)[:110]}")
fr = [r for r in levels if r['CantonId'] == '10']
print('FR total', len(fr), collections.Counter((r['District'], r['SPRGEB2020']) for r in fr))
print('== fr-deutsch'); show([r for r in fr if r['SPRGEB2020'] == '1'])
print('== FR See district non-German'); show([r for r in fr if 'Lac' in r['District'] and r['SPRGEB2020'] != '1'])
print('== Fribourg city'); show([r for r in fr if r['Name'].startswith('Fribourg')])
vs = [r for r in levels if r['CantonId'] == '23']
print('VS', collections.Counter((r['District'], r['SPRGEB2020']) for r in vs))
print('== VS German SPR'); show([r for r in vs if r['SPRGEB2020'] == '1'])
