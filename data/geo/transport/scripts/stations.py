"""BAV ch.bav.haltestellen-oev (Betriebspunkt.csv) -> train stops as `station,ref,name,lat,lng` on stdout.

Usage: python3 -I stations.py <haltestellen-oev_2056_de.csv.zip> [--as-of YYYYMMDD]

Filter (plan P-10): Verkehrsmittel_Code contains B (Zug), Betriebspunkttyp_Code VP or VPG,
Gemeinde_Nummer != 9998 (abroad), no Gueltigkeit_EndeGueltigkeit before the as-of date
(default: today). Liechtenstein rows (Gemeinde 7001-7011) are kept.
Stdlib only. The archive is only read, never executed.
"""

import csv
import datetime
import io
import sys
import zipfile


def lv95_to_wgs84(e, n):
    """swisstopo approximate formulas (about 1 m)."""
    y = (e - 2600000) / 1e6
    x = (n - 1200000) / 1e6
    lon = 2.6779094 + 4.728982 * y + 0.791484 * y * x + 0.1306 * y * x * x - 0.0436 * y**3
    lat = 16.9023892 + 3.238272 * x - 0.270978 * y * y - 0.002528 * x * x - 0.0447 * y * y * x - 0.0140 * x**3
    return lat * 100 / 36, lon * 100 / 36


def main(argv):
    if len(argv) < 2:
        sys.exit(__doc__)
    as_of = datetime.date.today().strftime('%Y%m%d')
    if '--as-of' in argv:
        as_of = argv[argv.index('--as-of') + 1]
    with zipfile.ZipFile(argv[1]) as z:
        rows = list(csv.DictReader(io.TextIOWrapper(z.open('Betriebspunkt.csv'), encoding='utf-8-sig')))
    out = csv.writer(sys.stdout, lineterminator='\n')
    kept = 0
    for r in rows:
        if 'B' not in r['Verkehrsmittel_Code']:
            continue
        if r['Betriebspunkttyp_Code'] not in ('VP', 'VPG'):
            continue
        if r['Gemeinde_Nummer'] == '9998':
            continue
        end = r['Gueltigkeit_EndeGueltigkeit'].strip()
        if end and end < as_of:
            continue
        lat, lng = lv95_to_wgs84(float(r['E']), float(r['N']))
        out.writerow(['station', r['Nummer'].strip(), r['Name'].strip(), repr(lat), repr(lng)])
        kept += 1
    print(f'stations: {len(rows)} rows read, {kept} kept (as of {as_of})', file=sys.stderr)


if __name__ == '__main__':
    main(sys.argv)
