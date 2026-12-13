"""BAZL ch.bazl.flugplaetze-heliports (GeoPackage, LV95) -> the three national airports
as `airport,ref,name,lat,lng` on stdout.

Usage: python3 -I airports.py <flugplaetze-heliports_2056.gpkg>

ref = ICAO, point = ARP_EAST / ARP_NORTH (aerodrome reference point), names fixed here (plan P-9).
Stdlib only (sqlite3); the file is opened read-only and only queried.
"""

import csv
import sqlite3
import sys

AIRPORTS = {
    'LFSB': 'EuroAirport Basel-Mulhouse',
    'LSGG': 'Flughafen Genf',
    'LSZH': 'Flughafen Zürich',
}
# Used only when LFSB is missing from the BAZL file: the published ARP of the EuroAirport.
LFSB_FALLBACK = (47.5896, 7.5295)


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
    con = sqlite3.connect('file:' + argv[1] + '?mode=ro', uri=True)
    marks = ','.join('?' * len(AIRPORTS))
    found = {
        icao: (e, n)
        for icao, e, n in con.execute(
            f'SELECT ICAO, ARP_EAST, ARP_NORTH FROM Flugplaetze_Heliports_CH_LV95 WHERE ICAO IN ({marks})',
            list(AIRPORTS),
        )
    }
    con.close()
    out = csv.writer(sys.stdout, lineterminator='\n')
    for icao, name in sorted(AIRPORTS.items()):
        if icao in found:
            lat, lng = lv95_to_wgs84(float(found[icao][0]), float(found[icao][1]))
        elif icao == 'LFSB':
            lat, lng = LFSB_FALLBACK
            print('airports: LFSB missing from the BAZL file, fallback ARP used', file=sys.stderr)
        else:
            sys.exit(f'airports: {icao} missing from the BAZL file')
        out.writerow(['airport', icao, name, repr(lat), repr(lng)])
    print(f'airports: {len(AIRPORTS)} written, {len(found)} from the file', file=sys.stderr)


if __name__ == '__main__':
    main(sys.argv)
