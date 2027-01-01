import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

// A public-site script without exports: each test runs it as a script.
const SCRIPT = readFileSync(`${import.meta.dirname}/../../../assets/js/region-map.js`, 'utf8');

const PAGE = `
    <header class="site-header"></header>
    <section class="landing-hero"></section>
    <main>
        <div class="region-map" data-region-map>
            <button type="button" data-region-map-toggle hidden></button>
            <ol class="listing__results"></ol>
            <div class="region-map__panel"></div>
        </div>
        <section class="landing__faq"></section>
    </main>
    <footer class="site-footer"></footer>`;

describe('region-map.js (GH-98)', () => {
    let queries;

    beforeEach(() => {
        queries = {};
        vi.stubGlobal('matchMedia', (query) => {
            queries[query] ??= { matches: false, addEventListener: (name, listener) => { queries[query].change = listener; } };

            return queries[query];
        });
        document.body.innerHTML = PAGE;
    });

    afterEach(() => vi.unstubAllGlobals());

    const run = (phone = false) => {
        window.matchMedia('(max-width: 767.98px)').matches = phone;
        new Function(SCRIPT)();
    };
    const root = () => document.querySelector('[data-region-map]');
    const button = () => document.querySelector('[data-region-map-toggle]');
    const isOpen = () => root().hasAttribute('data-open');
    const inert = () => ['.site-header', '.landing-hero', '.listing__results', '.region-map__panel', '.landing__faq', '.site-footer']
        .filter((selector) => document.querySelector(selector).inert);

    it('shows the button, opens the map over the page and goes back', () => {
        run();
        expect(button().hidden).toBe(false);
        expect(isOpen()).toBe(false);

        button().click();
        expect(isOpen()).toBe(true);
        expect(inert()).toEqual(['.landing-hero', '.listing__results', '.landing__faq', '.site-footer']);

        button().click();
        expect(isOpen()).toBe(false);
        expect(inert()).toEqual([]);
    });

    it('takes the covered header out of the tab order on a phone', () => {
        run(true);
        button().click();

        expect(inert()).toContain('.site-header');
    });

    it('closes on Escape and returns the focus', () => {
        run();
        button().click();
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));

        expect(isOpen()).toBe(false);
        expect(document.activeElement).toBe(button());
    });

    it('closes when the map moves beside the list', () => {
        run();
        button().click();
        queries['(min-width: 1024px)'].change();

        expect(isOpen()).toBe(false);
        expect(inert()).toEqual([]);
    });

    it('does nothing on a page without a map', () => {
        document.body.innerHTML = '<main></main>';

        expect(() => run()).not.toThrow();
    });
});
