"""Build data/geo/transport_points.csv from the three downloads.

Usage: python3 -I build.py <haltestellen-oev_2056_de.csv.zip> <nationalstrassenachsen_2056.xtf.zip>
                           <flugplaetze-heliports_2056.gpkg> <out.csv> [--as-of YYYYMMDD]

Runs stations.py, exits.py and airports.py (each with `python3 -I`, from this script's directory),
concatenates their rows, rounds lat/lng to 6 decimals, sorts by kind then ref and writes
`kind,ref,name,lat,lng` (UTF-8, LF, minimal CSV quoting). Fails on a duplicate (kind, ref)
or a point outside lat 45.0-48.5 / lng 5.0-11.0.
"""

import collections
import csv
import io
import os
import subprocess
import sys

HERE = os.path.dirname(os.path.abspath(__file__))


def run(script, *args):
    res = subprocess.run(
        [sys.executable, '-I', os.path.join(HERE, script), *args],
        check=True, capture_output=True, text=True, encoding='utf-8',
    )
    sys.stderr.write(res.stderr)
    return list(csv.reader(io.StringIO(res.stdout)))


def main(argv):
    if len(argv) < 5:
        sys.exit(__doc__)
    stations_zip, astra_zip, bazl_gpkg, out_path = argv[1:5]
    as_of = argv[argv.index('--as-of'):argv.index('--as-of') + 2] if '--as-of' in argv else []

    rows = run('stations.py', stations_zip, *as_of) + run('exits.py', astra_zip) + run('airports.py', bazl_gpkg)
    points = []
    for kind, ref, name, lat, lng in rows:
        lat, lng = round(float(lat), 6), round(float(lng), 6)
        if not (45.0 <= lat <= 48.5 and 5.0 <= lng <= 11.0):
            sys.exit(f'outside the box: {kind} {ref} {name} {lat} {lng}')
        if not ref or not name:
            sys.exit(f'empty ref or name: {kind} {ref!r} {name!r}')
        points.append((kind, ref, name, f'{lat:.6f}', f'{lng:.6f}'))

    keys = collections.Counter((p[0], p[1]) for p in points)
    dupes = [k for k, v in keys.items() if v > 1]
    if dupes:
        sys.exit(f'duplicate (kind, ref): {dupes[:10]}')

    points.sort(key=lambda p: (p[0], p[1]))
    with open(out_path, 'w', encoding='utf-8', newline='') as fh:
        w = csv.writer(fh, lineterminator='\n')
        w.writerow(['kind', 'ref', 'name', 'lat', 'lng'])
        w.writerows(points)
    counts = collections.Counter(p[0] for p in points)
    print(f'build: {len(points)} rows written to {out_path}: {dict(sorted(counts.items()))}', file=sys.stderr)


if __name__ == '__main__':
    main(sys.argv)
