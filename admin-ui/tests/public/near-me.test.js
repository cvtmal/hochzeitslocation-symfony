import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

// A public-site script, not an admin island: it has no exports and runs once per page, so each test runs it as a
// script. Google's library is faked: the real one needs a key and the network, which the owner's real-key run covers.
const SCRIPT = readFileSync(`${import.meta.dirname}/../../../assets/js/near-me.js`, 'utf8');

const GEO_FORM = `
    <input id="nearby-ort" name="ort">
    <form data-near-me-geo data-error="Standort nicht verfügbar." data-pending="Standort wird ermittelt …" hidden>
        <input type="hidden" name="lat"><input type="hidden" name="lng">
        <button type="submit">Meinen Standort verwenden</button>
        <p data-near-me-geo-error role="status" hidden></p>
    </form>`;

const PINS = [
    { a: 47.2289, o: 8.6696, v: [{ n: '<b>x</b>', u: '/location/x', p: 'Stäfa', k: '1 km' }] },
    { a: 47.3, o: 8.7, v: [{ n: 'A', u: '/a', p: 'Uster' }, { n: 'B', u: '/b', p: 'Uster' }, { n: 'C', u: '/c', p: 'Uster' }] },
];

function mapElement({ pins = PINS, centre = false } = {}) {
    const json = JSON.stringify(pins).replaceAll('"', '&quot;');
    const centreAttributes = centre ? ' data-centre-lat="47.23" data-centre-lng="8.67" data-radius="30000"' : '';

    return `
        <a data-near-me-skip href="#nearby-results">Karte überspringen</a>
        <div data-near-me-map data-maps-key="test-key" data-map-id="DEMO_MAP_ID" data-near-me-pins="${json}"${centreAttributes}
             data-label-you="Ihr Standort" data-label-group="__count__ Locations">
            <div data-near-me-canvas hidden></div>
            <p data-near-me-error>Die Karte kann gerade nicht angezeigt werden.</p>
        </div>`;
}

const mount = (html) => {
    document.head.innerHTML = '';
    document.body.innerHTML = html;
    new Function(SCRIPT)();
};

const googleScripts = () => document.head.querySelectorAll('script[src^="https://maps.googleapis.com/maps/api/js?"]');
const canvas = () => document.querySelector('[data-near-me-canvas]');
const error = () => document.querySelector('[data-near-me-error]');
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

function fakeGoogle({ reject = false } = {}) {
    const made = { maps: [], markers: [], circles: [], infos: [], bounds: [] };
    class Map {
        constructor(element, options) {
            this.element = element;
            this.options = options;
            this.fitBounds = vi.fn();
            this.setCenter = vi.fn();
            this.setZoom = vi.fn();
            this.zoom = options.zoom;
            this.listeners = {};
            made.maps.push(this);
        }

        getZoom() {
            return this.zoom;
        }

        addListener(name, listener) {
            this.listeners[name] = listener;
        }

        zoomTo(zoom) {
            this.zoom = zoom;
            this.listeners.zoom_changed?.();
        }
    }
    class AdvancedMarkerElement {
        constructor(options) {
            this.options = options;
            this.map = options.map;
            this.zIndex = options.zIndex;
            this.listeners = {};
            made.markers.push(this);
        }

        addEventListener(name, listener) {
            this.listeners[name] = listener;
        }
    }
    // Google's PinElement is itself the marker's content; its `element` property is deprecated.
    class PinElement {
        constructor(options) {
            this.options = options;
            this.classList = document.createElement('i').classList;
        }
    }
    class Circle {
        constructor(options) {
            this.options = options;
            made.circles.push(this);
        }

        getBounds() {
            return 'circle-bounds';
        }
    }
    class InfoWindow {
        constructor() {
            this.setContent = vi.fn();
            this.open = vi.fn();
            made.infos.push(this);
        }
    }
    class LatLngBounds {
        constructor() {
            this.points = [];
            made.bounds.push(this);
        }

        extend(point) {
            this.points.push(point);
        }
    }
    const libraries = { core: { LatLngBounds }, maps: { Map, Circle, InfoWindow }, marker: { AdvancedMarkerElement, PinElement } };
    window.google = {
        maps: {
            importLibrary: vi.fn((name) => (reject ? Promise.reject(new Error('quota')) : Promise.resolve(libraries[name]))),
        },
    };

    return made;
}

// Google calls the `callback` named in the URL once importLibrary exists; the script's load event comes earlier.
async function loadGoogle(options) {
    const made = fakeGoogle(options);
    window[new URL(googleScripts()[0].src).searchParams.get('callback')]();
    await flush();

    return made;
}

afterEach(() => {
    delete window.gm_authFailure;
    delete window.nearMeMapReady;
    delete window.google;
    delete navigator.geolocation;
    vi.restoreAllMocks();
});

describe('geolocation button (#52)', () => {
    let submit;

    beforeEach(() => {
        submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});
    });

    const withGeolocation = (getCurrentPosition) => {
        Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition } });
    };
    const form = () => document.querySelector('[data-near-me-geo]');
    const press = () => form().dispatchEvent(new Event('submit', { cancelable: true }));

    it('stays hidden without geolocation', () => {
        mount(GEO_FORM);

        expect(form().hidden).toBe(true);
    });

    it('rounds the position to two decimals and submits once', () => {
        withGeolocation((ok) => ok({ coords: { latitude: 47.37689, longitude: 8.54169 } }));
        mount(GEO_FORM);
        expect(form().hidden).toBe(false);

        press();

        expect(form().elements.lat.value).toBe('47.38');
        expect(form().elements.lng.value).toBe('8.54');
        expect(submit).toHaveBeenCalledTimes(1);
    });

    it('asks with a coarse position and never on load', () => {
        const getCurrentPosition = vi.fn();
        withGeolocation(getCurrentPosition);
        mount(GEO_FORM);
        expect(getCurrentPosition).not.toHaveBeenCalled();

        press();

        expect(getCurrentPosition.mock.calls[0][2]).toEqual({ enableHighAccuracy: false, timeout: 10000, maximumAge: 600000 });
        expect(document.querySelector('[data-near-me-geo-error]').textContent).toBe('Standort wird ermittelt …');
        expect(document.querySelector('[data-near-me-geo] button').disabled).toBe(true);
    });

    it('shows the message and focuses the field when the position is refused', () => {
        withGeolocation((ok, fail) => fail({ code: 1 }));
        mount(GEO_FORM);

        press();

        const message = document.querySelector('[data-near-me-geo-error]');
        expect(message.hidden).toBe(false);
        expect(message.textContent).toBe('Standort nicht verfügbar.');
        expect(document.querySelector('[data-near-me-geo] button').disabled).toBe(false);
        expect(document.activeElement.id).toBe('nearby-ort');
        expect(submit).not.toHaveBeenCalled();
    });
});

describe('position already allowed', () => {
    let answer;

    const open = async (state) => {
        Object.defineProperty(navigator, 'permissions', { configurable: true, value: { query: () => Promise.resolve({ state }) } });
        const getCurrentPosition = vi.fn((ok, fail) => {
            answer = { ok: () => ok({ coords: { latitude: 47.37689, longitude: 8.54169 } }), fail: () => fail({ code: 2 }) };
        });
        Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition } });
        mount(GEO_FORM + mapElement());
        await flush();

        return getCurrentPosition;
    };
    const button = () => document.querySelector('[data-near-me-geo] button');
    const message = () => document.querySelector('[data-near-me-geo-error]');
    const lat = () => document.querySelector('[data-near-me-geo]').elements.lat.value;

    afterEach(() => {
        delete navigator.permissions;
        document.onclick = null;
        document.onkeydown = null;
    });

    it.each(['prompt', 'denied'])('asks for nothing and draws the map at once when the state is %s', async (state) => {
        const getCurrentPosition = await open(state);

        expect(getCurrentPosition).not.toHaveBeenCalled();
        expect(googleScripts()).toHaveLength(1);
    });

    it('pays for no map while the position is on its way', async () => {
        const getCurrentPosition = await open('granted');

        expect(getCurrentPosition).toHaveBeenCalledTimes(1);
        expect(button().disabled).toBe(true);
        expect(googleScripts()).toHaveLength(0);
    });

    it.each(['click', 'keydown'])('stays and draws the map after a %s', async (type) => {
        await open('granted');
        document.getElementById('nearby-ort').dispatchEvent(new Event(type, { bubbles: true }));

        answer.ok();
        await flush();

        expect(lat()).toBe('');
        expect(button().disabled).toBe(false);
        expect(message().hidden).toBe(true);
        expect(googleScripts()).toHaveLength(1);
    });

    it('draws the map without a message when the position fails', async () => {
        await open('granted');

        answer.fail();
        await flush();

        expect(button().disabled).toBe(false);
        expect(message().hidden).toBe(true);
        expect(googleScripts()).toHaveLength(1);
    });
});

describe('near-me map (#52)', () => {
    it('falls back when the pin data does not parse', () => {
        document.head.innerHTML = '';
        document.body.innerHTML = mapElement().replace(/data-near-me-pins="[^"]*"/, 'data-near-me-pins="{"');
        new Function(SCRIPT)();

        expect(canvas().hidden).toBe(true);
        expect(error().hidden).toBe(false);
        expect(googleScripts()).toHaveLength(0);
    });

    it('loads nothing from Google without a map element', () => {
        mount(GEO_FORM);

        expect(document.querySelectorAll('script')).toHaveLength(0);
        expect(window.gm_authFailure).toBeUndefined();
        expect(window.nearMeMapReady).toBeUndefined();
    });

    it('appends exactly one script with the documented parameters and swaps the line for the canvas', () => {
        mount(mapElement());

        expect(googleScripts()).toHaveLength(1);
        const url = new URL(googleScripts()[0].src);
        expect(Object.fromEntries(url.searchParams)).toEqual({
            key: 'test-key',
            v: 'weekly',
            loading: 'async',
            language: 'de',
            region: 'CH',
            callback: 'nearMeMapReady',
        });
        expect(googleScripts()[0].async).toBe(true);
        expect(canvas().hidden).toBe(false);
        expect(error().hidden).toBe(true);
    });

    it('builds from Google\'s callback, not from the script\'s load event', async () => {
        mount(mapElement());
        // What the real script does with loading=async: google.maps exists at the load event, importLibrary not yet.
        window.google = { maps: {} };
        googleScripts()[0].dispatchEvent(new Event('load'));
        await flush();
        expect(canvas().hidden).toBe(false);
        expect(error().hidden).toBe(true);

        const made = await loadGoogle();

        expect(made.maps).toHaveLength(1);
        expect(window.google.maps.importLibrary).toHaveBeenCalledTimes(3);
        expect(window.nearMeMapReady).toBeUndefined();
        expect(error().hidden).toBe(true);
    });

    it('falls back to the line when the script fails', () => {
        mount(mapElement());

        googleScripts()[0].dispatchEvent(new Event('error'));

        expect(canvas().hidden).toBe(true);
        expect(error().hidden).toBe(false);
    });

    it('falls back when Google rejects the key', () => {
        mount(mapElement());

        window.gm_authFailure();

        expect(canvas().hidden).toBe(true);
        expect(error().hidden).toBe(false);
    });

    it('falls back when a library does not load', async () => {
        mount(mapElement());

        await loadGoogle({ reject: true });

        expect(canvas().hidden).toBe(true);
        expect(error().hidden).toBe(false);
    });

    it('draws one marker per pin and fits all of them without a centre', async () => {
        mount(mapElement());

        const made = await loadGoogle();

        expect(made.maps).toHaveLength(1);
        expect(made.maps[0].options.mapId).toBe('DEMO_MAP_ID');
        expect(made.markers).toHaveLength(2);
        expect(made.circles).toHaveLength(0);
        expect(made.bounds[0].points).toEqual([{ lat: 47.2289, lng: 8.6696 }, { lat: 47.3, lng: 8.7 }]);
        expect(made.maps[0].fitBounds).toHaveBeenCalledTimes(1);
        expect(made.markers[0].options.title).toBe('<b>x</b>');
        expect(made.markers[1].options.title).toBe('3 Locations');
        expect(made.markers[0].options.content.options.glyphText).toBeUndefined();
        expect(made.markers[1].options.content.options.glyphText).toBe('3');
        expect(made.markers[1].options.content.options).not.toHaveProperty('glyph');
        expect(error().hidden).toBe(true);
    });

    it('adds the visitor and a 30 km circle with a centre', async () => {
        mount(mapElement({ centre: true }));

        const made = await loadGoogle();

        expect(made.markers).toHaveLength(3);
        expect(made.markers[2].options.title).toBe('Ihr Standort');
        expect(made.circles).toHaveLength(1);
        expect(made.circles[0].options.radius).toBe(30000);
        expect(made.circles[0].options.center).toEqual({ lat: 47.23, lng: 8.67 });
        expect(made.maps[0].fitBounds).toHaveBeenCalledTimes(1);
        expect(made.maps[0].fitBounds).toHaveBeenCalledWith('circle-bounds');
    });

    it('fills the info window with text only', async () => {
        mount(mapElement());
        const made = await loadGoogle();

        made.markers[0].listeners['gmp-click']();

        const content = made.infos[0].setContent.mock.calls[0][0];
        expect(content.querySelector('b')).toBeNull();
        expect(content.querySelector('.nearby-map__name').textContent).toBe('<b>x</b>');
        expect(content.querySelector('a').getAttribute('href')).toBe('/location/x');
        expect(content.querySelector('.nearby-map__facts').textContent).toBe('Stäfa · 1 km');
        expect(content.querySelector('br')).toBeNull();
        expect(made.infos[0].open).toHaveBeenCalledWith({ map: made.maps[0], anchor: made.markers[0] });
    });
});

describe('near-me map pins and popup (#73)', () => {
    const TOKENS = { '--c-ink-muted': '#6b6b66', '--c-accent-strong': '#c8007a', '--c-accent': '#ff0096', '--c-on-accent': '#ffffff' };
    const venue = (name, extra = {}) => ({ n: name, u: `/location/${name}`, p: 'Uster', ...extra });
    const pin = (t, venues) => ({ a: 47.3, o: 8.7, ...(t === undefined ? {} : { t }), v: venues });

    beforeEach(() => {
        Object.entries(TOKENS).forEach(([name, value]) => document.documentElement.style.setProperty(name, value));
    });

    afterEach(() => {
        Object.keys(TOKENS).forEach((name) => document.documentElement.style.removeProperty(name));
    });

    const popup = async (venues) => {
        mount(mapElement({ pins: [pin('premium', venues)] }));
        const made = await loadGoogle();
        made.markers[0].listeners['gmp-click']();

        return made.infos[0].setContent.mock.calls[0][0];
    };

    it('styles each pin by its package: grey, accent-strong, accent larger and on top', async () => {
        mount(mapElement({ pins: [pin('free', [venue('f')]), pin('standard', [venue('s')]), pin('premium', [venue('p')])] }));

        const made = await loadGoogle();

        const looks = made.markers.map((marker) => ({
            colour: marker.options.content.options.background,
            border: marker.options.content.options.borderColor,
            glyph: marker.options.content.options.glyphColor,
            scale: marker.options.content.options.scale,
            z: marker.options.zIndex,
        }));
        expect(looks).toEqual([
            { colour: '#6b6b66', border: '#6b6b66', glyph: '#ffffff', scale: 0.6, z: 1 },
            { colour: '#c8007a', border: '#c8007a', glyph: '#ffffff', scale: 0.6, z: 2 },
            { colour: '#ff0096', border: '#ff0096', glyph: '#ffffff', scale: 0.75, z: 3 },
        ]);
    });

    const PACKAGES = ['free', 'standard', 'premium'];
    const shown = (made) => PACKAGES.filter((name, index) => made.markers[index].map === made.maps[0]);

    it('shows only Premium while the whole country is zoomed out, and the rest from zoom 10', async () => {
        mount(mapElement({ pins: PACKAGES.map((name) => pin(name, [venue(name)])) }));
        const made = await loadGoogle();
        const [map] = made.maps;

        expect(shown(made)).toEqual(['premium']);
        map.zoomTo(10);
        expect(shown(made)).toEqual(PACKAGES);
        map.zoomTo(9.9);
        expect(shown(made)).toEqual(['premium']);
    });

    it('shows every pin around a place at any zoom', async () => {
        mount(mapElement({ centre: true, pins: PACKAGES.map((name) => pin(name, [venue(name)])) }));
        const made = await loadGoogle();

        // The 30 km circle opens the map at about this zoom.
        made.maps[0].zoomTo(8.9);

        expect(shown(made)).toEqual(PACKAGES);
    });

    it('draws a pin without a known package as Standard', async () => {
        mount(mapElement({ pins: [pin(undefined, [venue('a')]), pin('gold', [venue('b')])] }));

        const made = await loadGoogle();

        made.markers.forEach((marker) => {
            expect(marker.options.zIndex).toBe(2);
            expect(marker.options.content.options.scale).toBe(0.6);
            expect(marker.options.content.options.background).toBe('#c8007a');
        });
    });

    it('makes each venue one link holding its cover photo, name and town', async () => {
        const content = await popup([venue('Seehof', { k: '2 km', f: '/media/venues/x/seehof-360.webp' })]);

        expect(content.matches('ul.nearby-map__info')).toBe(true);
        const link = content.querySelector(':scope > li > a.nearby-map__venue');
        expect(link.getAttribute('href')).toBe('/location/Seehof');
        expect(content.querySelectorAll('a, button, input, select, textarea, [tabindex]')).toHaveLength(1);
        const img = link.querySelector('img');
        expect(img.getAttribute('src')).toBe('/media/venues/x/seehof-360.webp');
        expect(img.getAttribute('alt')).toBe('');
        expect(img.width).toBe(360);
        expect(img.height).toBe(240);
        expect(img.getAttribute('loading')).toBe('lazy');
        expect(img.getAttribute('decoding')).toBe('async');
        expect(img.hasAttribute('style')).toBe(false);
        expect(link.querySelector('.nearby-map__name').textContent).toBe('Seehof');
        expect(link.querySelector('.nearby-map__facts').textContent).toBe('Uster · 2 km');
        expect(link.children[0]).toBe(img);
    });

    it('draws no image for a venue without a photo and no facts line without town or distance', async () => {
        const content = await popup([venue('Ohne'), { n: 'Leer', u: '/location/leer' }]);

        const links = content.querySelectorAll('li > a.nearby-map__venue');
        expect(links).toHaveLength(2);
        expect(content.querySelector('img')).toBeNull();
        expect(links[1].querySelector('.nearby-map__facts')).toBeNull();
        expect(links[1].textContent).toBe('Leer');
    });

    it('keeps markup in a name as text and a hostile photo URL as a plain property', async () => {
        const content = await popup([venue('<img src=x onerror=alert(1)>', { f: 'javascript:alert(1)' })]);

        expect(content.querySelectorAll('img')).toHaveLength(1);
        expect(content.querySelector('img').hasAttribute('onerror')).toBe(false);
        expect(content.querySelector('.nearby-map__name').textContent).toBe('<img src=x onerror=alert(1)>');
    });
});

describe('region page map (GH-98)', () => {
    const REGION_PINS = [
        { a: 47.3, o: 8.7, t: 'premium', v: [{ n: 'A', u: '/location/a', p: 'Uster' }] },
        { a: 47.4, o: 8.5, t: 'free', v: [{ n: 'B', u: '/location/b', p: 'Zürich' }, { n: 'C', u: '/location/c', p: 'Zürich' }] },
    ];
    const card = (slug) => `<li><article class="card"><a class="card__link" href="/location/${slug}">${slug}</a></article></li>`;
    const REGION = `
        <ol data-near-me-list>${card('a')}${card('b')}${card('c')}${card('ohne-pin')}</ol>
        <div data-near-me-map data-maps-key="test-key" data-map-id="DEMO_MAP_ID" data-near-me-src="/_search/pins?region=zuerich" data-label-group="__count__ Locations">
            <div data-near-me-canvas hidden></div>
            <p data-near-me-error>Die Karte kann gerade nicht angezeigt werden.</p>
        </div>
        <div data-near-me-picked></div>`;

    let seen;
    let narrow;

    beforeEach(() => {
        narrow = false;
        vi.stubGlobal('IntersectionObserver', class {
            constructor(callback) {
                seen = (isIntersecting) => callback([{ isIntersecting }]);
                this.observe = vi.fn();
                this.disconnect = vi.fn();
            }
        });
        vi.stubGlobal('matchMedia', () => ({ matches: narrow }));
        vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve(REGION_PINS) })));
    });

    afterEach(() => vi.unstubAllGlobals());

    const open = async () => {
        mount(REGION);
        seen(true);
        await flush();

        return loadGoogle();
    };
    const lit = (made) => made.markers.map((marker) => marker.options.content.classList.contains('nearby-map__pin--lit'));
    const over = (slug) => document.querySelector(`a[href="/location/${slug}"]`).dispatchEvent(new Event('pointerover', { bubbles: true }));

    it('asks neither for the pins nor Google before the box is in view', async () => {
        mount(REGION);
        seen(false);
        await flush();

        expect(fetch).not.toHaveBeenCalled();
        expect(googleScripts()).toHaveLength(0);

        seen(true);
        await flush();

        expect(fetch).toHaveBeenCalledExactlyOnceWith('/_search/pins?region=zuerich');
        expect(googleScripts()).toHaveLength(1);
    });

    it.each([
        ['an error', () => Promise.resolve({ ok: false })],
        ['no connection', () => Promise.reject(new TypeError('network'))],
        ['no pins', () => Promise.resolve({ ok: true, json: () => Promise.resolve([]) })],
    ])('falls back without a Google request on %s', async (name, answer) => {
        fetch.mockImplementation(answer);
        mount(REGION);
        seen(true);
        await flush();

        expect(canvas().hidden).toBe(true);
        expect(error().hidden).toBe(false);
        expect(googleScripts()).toHaveLength(0);
    });

    it('shows every package at once and fits the region', async () => {
        const made = await open();

        expect(made.markers.every((marker) => marker.map === made.maps[0])).toBe(true);
        expect(made.maps[0].fitBounds).toHaveBeenCalledTimes(1);
        expect(made.maps[0].options.gestureHandling).toBe('cooperative');
    });

    it('opens a region with one pin at a fixed zoom', async () => {
        fetch.mockImplementation(() => Promise.resolve({ ok: true, json: () => Promise.resolve([REGION_PINS[0]]) }));
        const made = await open();

        expect(made.maps[0].fitBounds).not.toHaveBeenCalled();
        expect(made.maps[0].setCenter).toHaveBeenCalledWith({ lat: 47.3, lng: 8.7 });
        expect(made.maps[0].setZoom).toHaveBeenCalledWith(13);
    });

    it('raises the pin of the card under the pointer or with the focus', async () => {
        const made = await open();
        const cards = document.querySelector('[data-near-me-list]');

        over('a');
        expect(lit(made)).toEqual([true, false]);
        expect(made.markers[0].zIndex).toBe(4);
        over('b');
        expect(lit(made)).toEqual([false, true]);
        expect(made.markers[0].zIndex).toBe(3);
        over('c');
        expect(lit(made)).toEqual([false, true]);
        over('ohne-pin');
        expect(lit(made)).toEqual([false, false]);

        cards.querySelector('a').dispatchEvent(new Event('focusin', { bubbles: true }));
        expect(lit(made)).toEqual([true, false]);
        cards.dispatchEvent(new Event('pointerleave'));
        expect(lit(made)).toEqual([false, false]);
    });

    it('opens the info window from lg', async () => {
        const made = await open();
        made.markers[1].listeners['gmp-click']();

        expect(made.infos[0].open).toHaveBeenCalledTimes(1);
        expect(document.querySelector('[data-near-me-picked]').childElementCount).toBe(0);
    });

    it('shows the tapped pin\'s venues under the map below lg', async () => {
        narrow = true;
        const made = await open();
        made.markers[0].listeners['gmp-click']();
        made.markers[1].listeners['gmp-click']();

        const links = [...document.querySelectorAll('[data-near-me-picked] a')];
        expect(links.map((link) => link.getAttribute('href'))).toEqual(['/location/b', '/location/c']);
        expect(made.infos[0].open).not.toHaveBeenCalled();
        expect(lit(made)).toEqual([false, true]);
        expect(made.maps[0].options.gestureHandling).toBe('greedy');
    });
});
