"""ASTRA ch.astra.nationalstrassenachsen (INTERLIS 2.3 XTF, LV95) -> one point per motorway exit
as `motorway_exit,ref,name,lat,lng` on stdout.

Usage: python3 -I exits.py <nationalstrassenachsen_2056.xtf.zip | .xtf>

Exits = axes of type SRAMPE (ramp) in status "In Betrieb" whose AxisNameLong starts with an
exit number ("33 Cham") and does not contain "Verzw". Grouped by (road of AxisName, AxisNameLong);
the point is the mean of all ramp vertices. ref = AxisNameLong ("33 Cham"),
name = AxisNameLong without the leading number ("Cham") (plan P-9).
Stdlib only. The archive is only read, never executed.
"""

import collections
import csv
import re
import sys
import xml.etree.ElementTree as ET
import zipfile

NS = '{http://www.interlis.ch/INTERLIS2.3}'
A = NS + 'Axis_LV95_V1_1.Axis.'
RAMP = '953ae54d-c978-7a40-b2bf-dd21b06ded28'  # AxisType SRAMPE
OPER = '040eeb90-09a3-5749-bd0e-5e0c67e3ee1c'  # Status "In Betrieb"
NUMBERED = re.compile(r'^(\d+[a-z]?)\s+(.+)$')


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
    src = argv[1]
    if src.endswith('.zip'):
        f = zipfile.ZipFile(src).open('ch.astra.nationalstrassenachsen.xtf')
    else:
        f = open(src, 'rb')
    axes = {}
    seg = collections.defaultdict(list)
    for _, el in ET.iterparse(f):
        if el.tag == A + 'Axis':
            tref = el.find(f'{NS}AxisType//{NS}Reference').get('REF')
            sref = el.find(f'{NS}Status//{NS}Reference').get('REF')
            axes[el.get('TID')] = (el.findtext(NS + 'AxisName'), el.findtext(NS + 'AxisNameLong'), tref, sref)
            el.clear()
        elif el.tag == A + 'AxisSegment':
            ax = el.find(NS + 'rAxisContainer').get('REF')
            seg[ax] += [(float(c.findtext(NS + 'C1')), float(c.findtext(NS + 'C2'))) for c in el.iter(NS + 'COORD')]
            el.clear()
    f.close()

    groups = collections.defaultdict(list)
    for tid, (short, long_name, t, s) in axes.items():
        if t != RAMP or s != OPER or not long_name:
            continue
        long_name = ' '.join(long_name.split())
        if not NUMBERED.match(long_name) or re.search(r'verzw', long_name, re.I):
            continue
        groups[(short.split('_')[0], long_name)] += seg.get(tid, [])

    by_label = collections.defaultdict(list)
    for (road, label), pts in groups.items():
        if pts:
            by_label[label].append((road, pts))
    dupes = {k: [r for r, _ in v] for k, v in by_label.items() if len(v) > 1}
    if dupes:
        # ref must be unique per kind; a label on two roads would collide.
        sys.exit(f'exit labels on more than one road: {dupes}')

    out = csv.writer(sys.stdout, lineterminator='\n')
    for label, [(road, pts)] in sorted(by_label.items()):
        e = sum(p[0] for p in pts) / len(pts)
        n = sum(p[1] for p in pts) / len(pts)
        lat, lng = lv95_to_wgs84(e, n)
        out.writerow(['motorway_exit', label, NUMBERED.match(label).group(2), repr(lat), repr(lng)])
    print(f'exits: {len(axes)} axes read, {len(by_label)} exits', file=sys.stderr)


if __name__ == '__main__':
    main(sys.argv)
