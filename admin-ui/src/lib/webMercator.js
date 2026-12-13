// Web Mercator (EPSG:3857) in world pixels: the whole world is 256·2^z pixels wide at zoom z, the origin top left.
// The pin map's only geometry (geo-auto, D-R2); swisstopo serves its 3857 tiles on the same 256 px grid.
export const TILE_SIZE = 256;

// Beyond this latitude Mercator runs to infinity; the tile grid stops here.
const MAX_LATITUDE = 85.05112878;

const worldSize = (z) => TILE_SIZE * 2 ** z;

export function project(lat, lng, z) {
    const size = worldSize(z);
    const clamped = Math.max(-MAX_LATITUDE, Math.min(MAX_LATITUDE, lat));
    const sin = Math.sin((clamped * Math.PI) / 180);

    return {
        x: ((lng + 180) / 360) * size,
        y: (0.5 - Math.log((1 + sin) / (1 - sin)) / (4 * Math.PI)) * size,
    };
}

export function unproject(x, y, z) {
    const size = worldSize(z);
    const n = Math.PI - (2 * Math.PI * y) / size;

    return {
        lat: (180 / Math.PI) * Math.atan(Math.sinh(n)),
        lng: (x / size) * 360 - 180,
    };
}

export function tileUrl(z, x, y) {
    return `https://wmts.geo.admin.ch/1.0.0/ch.swisstopo.pixelkarte-farbe/default/current/3857/${z}/${x}/${y}.jpeg`;
}
