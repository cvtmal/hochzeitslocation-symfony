import { mount } from '@vue/test-utils';
import { afterAll, afterEach, beforeAll, describe, expect, it } from 'vitest';
import PinMapIsland from '../src/islands/PinMapIsland.vue';
import { project, unproject } from '../src/lib/webMercator.js';

const WIDTH = 640;
const HEIGHT = 320;
const KRIENS = { lat: 47.035, lng: 8.28 };
const TILE = /^https:\/\/wmts\.geo\.admin\.ch\/1\.0\.0\/ch\.swisstopo\.pixelkarte-farbe\/default\/current\/3857\/(\d+)\/(\d+)\/(\d+)\.jpeg$/;
const labels = {
    map: 'Karte',
    pin: 'Standort-Pin',
    zoomIn: 'Hineinzoomen',
    zoomOut: 'Herauszoomen',
    attribution: '© swisstopo',
};

let wrapper = null;
let inputs = null;
let events = null;
let widthDescriptor = null;

beforeAll(() => {
    // jsdom lays nothing out; give the viewport a width so pixel maths is exact.
    widthDescriptor = Object.getOwnPropertyDescriptor(Element.prototype, 'clientWidth');
    Object.defineProperty(Element.prototype, 'clientWidth', { configurable: true, get: () => WIDTH });
});

afterAll(() => {
    Object.defineProperty(Element.prototype, 'clientWidth', widthDescriptor);
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
});

function setup({ lat = null, lng = null, latValue = '', lngValue = '', fromTown = false } = {}) {
    document.body.innerHTML = `<input id="lat" type="number" value="${latValue}"><input id="lng" type="number" value="${lngValue}"><div id="host"></div>`;
    inputs = { lat: document.getElementById('lat'), lng: document.getElementById('lng') };
    events = [];
    for (const [name, input] of Object.entries(inputs)) {
        input.addEventListener('input', () => events.push(`${name}:input`));
        input.addEventListener('change', () => events.push(`${name}:change`));
    }
    wrapper = mount(PinMapIsland, {
        props: { latInputId: 'lat', lngInputId: 'lng', lat, lng, fromTown, labels },
        attachTo: document.getElementById('host'),
    });

    return wrapper;
}

// jsdom has no PointerEvent, and test-utils cannot set clientX on its stand-in, so pointer events are built here.
async function pointer(type, clientX, clientY, pointerId) {
    const event = new MouseEvent(type, { clientX, clientY, button: 0, bubbles: true });
    Object.defineProperty(event, 'pointerId', { value: pointerId });
    wrapper.element.dispatchEvent(event);
    await wrapper.vm.$nextTick();
}

const pinTransform = () => wrapper.get('.pin-map__pin').element.style.transform;
const tileSources = () => wrapper.findAll('img.pin-map__tile').map((img) => img.attributes('src'));

describe('PinMapIsland', () => {
    it('renders swisstopo tiles around the pin, at zoom 17, with labels and the attribution', () => {
        setup(KRIENS);

        const sources = tileSources();
        expect(sources.length).toBeGreaterThan(0);
        for (const src of sources) {
            expect(src).toMatch(TILE);
            expect(src.match(TILE)[1]).toBe('17');
        }
        const { x, y } = project(KRIENS.lat, KRIENS.lng, 17);
        expect(sources).toContain(
            `https://wmts.geo.admin.ch/1.0.0/ch.swisstopo.pixelkarte-farbe/default/current/3857/17/${Math.floor(x / 256)}/${Math.floor(y / 256)}.jpeg`,
        );
        for (const img of wrapper.findAll('img.pin-map__tile')) {
            expect(img.attributes('alt')).toBe('');
        }
        expect(wrapper.attributes('aria-label')).toBe('Karte');
        expect(wrapper.get('.pin-map__pin').attributes('aria-label')).toBe('Standort-Pin');
        expect(wrapper.get('[aria-label="Hineinzoomen"]').exists()).toBe(true);
        expect(wrapper.get('[aria-label="Herauszoomen"]').exists()).toBe(true);
        expect(wrapper.get('.pin-map__attribution').text()).toBe('© swisstopo');
        expect(pinTransform()).toBe(`translate(${WIDTH / 2}px, ${HEIGHT / 2}px)`);
    });

    it('starts at zoom 14 when the coordinates come from the town', () => {
        setup({ ...KRIENS, fromTown: true });

        expect(tileSources()[0].match(TILE)[1]).toBe('14');
    });

    it('reads the inputs when no coordinates are passed', () => {
        setup({ latValue: '47.035000', lngValue: '8.280000' });

        expect(wrapper.find('.pin-map__pin').exists()).toBe(true);
        expect(tileSources()[0].match(TILE)[1]).toBe('17');
    });

    it('shows Switzerland at zoom 8 without a pin, and a click places one', async () => {
        setup();

        expect(wrapper.find('.pin-map__pin').exists()).toBe(false);
        expect(tileSources()[0].match(TILE)[1]).toBe('8');

        await wrapper.trigger('click', { clientX: WIDTH / 2, clientY: HEIGHT / 2 });

        expect(wrapper.find('.pin-map__pin').exists()).toBe(true);
        expect(Math.abs(Number(inputs.lat.value) - 46.8)).toBeLessThan(0.01);
        expect(Math.abs(Number(inputs.lng.value) - 8.23)).toBeLessThan(0.01);
    });

    it('moves the pin on a click and writes both inputs with 6 decimals and events', async () => {
        setup(KRIENS);

        await wrapper.trigger('click', { clientX: WIDTH / 2 + 10, clientY: HEIGHT / 2 - 20 });

        const centre = project(KRIENS.lat, KRIENS.lng, 17);
        const expected = unproject(Math.round(centre.x - WIDTH / 2) + WIDTH / 2 + 10, Math.round(centre.y - HEIGHT / 2) + HEIGHT / 2 - 20, 17);
        expect(inputs.lat.value).toBe(expected.lat.toFixed(6));
        expect(inputs.lng.value).toBe(expected.lng.toFixed(6));
        expect(inputs.lat.value).toMatch(/^\d+\.\d{6}$/);
        expect(events).toEqual(['lat:input', 'lat:change', 'lng:input', 'lng:change']);
        // The island's own events do not re-centre the map: the pin stays where it was clicked.
        expect(pinTransform()).toBe(`translate(${WIDTH / 2 + 10}px, ${HEIGHT / 2 - 20}px)`);
    });

    it('does not move the pin at the end of a drag, but pans the map', async () => {
        setup(KRIENS);
        const before = tileSources();

        await pointer('pointerdown', 100, 100, 1);
        await pointer('pointermove', 400, 100, 1);
        await pointer('pointerup', 400, 100, 1);
        await wrapper.trigger('click', { clientX: 400, clientY: 100 });

        expect(inputs.lat.value).toBe('');
        expect(events).toEqual([]);
        expect(pinTransform()).toBe(`translate(${WIDTH / 2 + 300}px, ${HEIGHT / 2}px)`);
        expect(tileSources()).not.toEqual(before);

        // The next plain click places the pin again.
        await pointer('pointerdown', 50, 50, 2);
        await pointer('pointerup', 50, 50, 2);
        await wrapper.trigger('click', { clientX: 50, clientY: 50 });
        expect(pinTransform()).toBe('translate(50px, 50px)');
        expect(inputs.lat.value).not.toBe('');
    });

    it('moves the pin by 10 px with an arrow key and by 1 px with Shift', async () => {
        setup(KRIENS);
        const pin = wrapper.get('.pin-map__pin');
        const start = project(KRIENS.lat, KRIENS.lng, 17);

        await pin.trigger('keydown', { key: 'ArrowRight' });

        let expected = unproject(start.x + 10, start.y, 17);
        expect(inputs.lng.value).toBe(expected.lng.toFixed(6));
        expect(inputs.lat.value).toBe(expected.lat.toFixed(6));
        expect(pinTransform()).toBe(`translate(${WIDTH / 2 + 10}px, ${HEIGHT / 2}px)`);

        await pin.trigger('keydown', { key: 'ArrowUp', shiftKey: true });

        expected = unproject(start.x + 10, start.y - 1, 17);
        expect(inputs.lat.value).toBe(expected.lat.toFixed(6));
        expect(pinTransform()).toBe(`translate(${WIDTH / 2 + 10}px, ${HEIGHT / 2 - 1}px)`);
        expect(events).toHaveLength(8);
    });

    it('moves the pin to what staff type into the inputs', async () => {
        setup(KRIENS);

        inputs.lat.value = '47.05';
        inputs.lng.value = '8.3';
        inputs.lng.dispatchEvent(new Event('change', { bubbles: true }));
        await wrapper.vm.$nextTick();

        // The map follows the typed point: the pin sits in the middle again, on new tiles.
        expect(pinTransform()).toBe(`translate(${WIDTH / 2}px, ${HEIGHT / 2}px)`);
        const { x, y } = project(47.05, 8.3, 17);
        expect(tileSources()).toContain(
            `https://wmts.geo.admin.ch/1.0.0/ch.swisstopo.pixelkarte-farbe/default/current/3857/17/${Math.floor(x / 256)}/${Math.floor(y / 256)}.jpeg`,
        );
        expect(inputs.lat.value).toBe('47.05'); // Not rewritten by the island.
    });

    it('zooms between 8 and 19', async () => {
        setup(KRIENS);
        const zoomIn = wrapper.get('[aria-label="Hineinzoomen"]');

        await zoomIn.trigger('click');
        await zoomIn.trigger('click');

        expect(tileSources()[0].match(TILE)[1]).toBe('19');
        expect(zoomIn.attributes('disabled')).toBeDefined();
        expect(inputs.lat.value).toBe(''); // A zoom click is no map click.
        expect(pinTransform()).toBe(`translate(${WIDTH / 2}px, ${HEIGHT / 2}px)`);
    });
});
