import { describe, expect, it } from 'vitest';
import { TILE_SIZE, project, tileUrl, unproject } from '../src/lib/webMercator.js';

describe('webMercator', () => {
    it('puts Kriens in tile 17137/11520 at zoom 15', () => {
        const { x, y } = project(47.035, 8.28, 15);

        expect(Math.floor(x / TILE_SIZE)).toBe(17137);
        expect(Math.floor(y / TILE_SIZE)).toBe(11520);
    });

    it('maps the origin to the middle of the world', () => {
        expect(project(0, 0, 0)).toEqual({ x: 128, y: 128 });
    });

    it.each([
        [47.035, 8.28, 15],
        [46.8, 8.23, 8],
        [45.818, 5.956, 19],
        [47.808, 10.492, 17],
    ])('round-trips %f, %f at zoom %i', (lat, lng, z) => {
        const { x, y } = project(lat, lng, z);
        const back = unproject(x, y, z);

        expect(Math.abs(back.lat - lat)).toBeLessThan(1e-6);
        expect(Math.abs(back.lng - lng)).toBeLessThan(1e-6);
    });

    it('builds the swisstopo tile URL', () => {
        expect(tileUrl(15, 17137, 11520)).toBe(
            'https://wmts.geo.admin.ch/1.0.0/ch.swisstopo.pixelkarte-farbe/default/current/3857/15/17137/11520.jpeg',
        );
    });
});
