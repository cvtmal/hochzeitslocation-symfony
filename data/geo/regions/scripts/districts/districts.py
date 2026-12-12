import csv, sys, collections
snap, towns = sys.argv[1], sys.argv[2]
rows = list(csv.DictReader(open(snap, encoding='utf-8-sig', newline='')))
by_hist = {r['HistoricalCode']: r for r in rows}
cantons = {r['HistoricalCode']: r for r in rows if r['Level'] == '1'}
be = [r for r in rows if r['Level'] == '1' and r['ShortName'] == 'BE'][0]
dists = [r for r in rows if r['Level'] == '2' and r['Parent'] == be['HistoricalCode']]
t = collections.defaultdict(list)
for r in csv.DictReader(open(towns, encoding='utf-8', newline='')):
    t[int(r['bfs_number'])].append((r['zip'], r['name'], r['canton_code']))
print('levels', collections.Counter(r['Level'] for r in rows))
for d in sorted(dists, key=lambda r: int(r['BfsCode'])):
    ms = [r for r in rows if r['Level'] == '3' and r['Parent'] == d['HistoricalCode']]
    miss = [(int(m['BfsCode']), m['Name']) for m in ms if int(m['BfsCode']) not in t]
    print(d['BfsCode'], d['Name'], len(ms), 'miss', miss)
be_t = {b for b, v in t.items() if any(c == 'BE' for _, _, c in v)}
print('towns BE bfs', len(be_t))
allbe = {int(r['BfsCode']) for d in dists for r in rows if r['Level'] == '3' and r['Parent'] == d['HistoricalCode']}
print('snapshot BE', len(allbe), 'towns BE not in snapshot BE', sorted(be_t - allbe))
print('validTo set', sum(1 for r in rows if r['ValidTo']))
