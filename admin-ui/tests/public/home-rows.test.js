import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it, vi } from 'vitest';

// A public-site script, not an admin island: it has no exports and runs once per page, so each test
// runs it as a script. jsdom has no layout, so every test stubs the values the script reads.
const SCRIPT = readFileSync(`${import.meta.dirname}/../../../assets/js/home-rows.js`, 'utf8');

function mount({ clientWidth = 1000, scrollWidth = 2400 } = {}) {
    document.body.innerHTML = `
        <section class="home-row">
            <button data-row-prev disabled></button>
            <button data-row-next></button>
            <ul class="home-row__list"></ul>
        </section>`;

    const list = document.querySelector('.home-row__list');
    Object.defineProperty(list, 'clientWidth', { configurable: true, value: clientWidth });
    Object.defineProperty(list, 'scrollWidth', { configurable: true, value: scrollWidth });
    list.scrollBy = vi.fn();
    new Function(SCRIPT)();

    return list;
}

const prev = () => document.querySelector('[data-row-prev]');
const next = () => document.querySelector('[data-row-next]');

function scrollTo(list, left) {
    Object.defineProperty(list, 'scrollLeft', { configurable: true, writable: true, value: left });
    list.dispatchEvent(new Event('scroll'));
}

describe('home rows', () => {
    beforeEach(() => {
        vi.stubGlobal('ResizeObserver', class { observe() {} });
        // Runs the frame at once; 0 leaves the script's `frame ||=` open for the next scroll.
        vi.stubGlobal('requestAnimationFrame', (callback) => {
            callback();

            return 0;
        });
    });

    it('marks only a row with more cards than fit', () => {
        mount();
        expect(document.querySelector('.home-row').hasAttribute('data-scrollable')).toBe(true);

        mount({ scrollWidth: 1000 });
        expect(document.querySelector('.home-row').hasAttribute('data-scrollable')).toBe(false);
    });

    it('pages by one row and switches off the arrow that leads nowhere', () => {
        const list = mount();
        expect([prev().disabled, next().disabled]).toEqual([true, false]);

        next().click();
        expect(list.scrollBy).toHaveBeenLastCalledWith({ left: 1000 });

        scrollTo(list, 1000);
        expect([prev().disabled, next().disabled]).toEqual([false, false]);

        prev().click();
        expect(list.scrollBy).toHaveBeenLastCalledWith({ left: -1000 });

        scrollTo(list, 1400);
        expect([prev().disabled, next().disabled]).toEqual([false, true]);
    });

    it('hands the focus to the other arrow when the focused one is switched off', () => {
        const list = mount();

        next().focus();
        scrollTo(list, 1000);
        expect(document.activeElement).toBe(next());

        scrollTo(list, 1400);
        expect(document.activeElement).toBe(prev());

        scrollTo(list, 0);
        expect(document.activeElement).toBe(next());
    });

    it('leaves the focus alone when no arrow has it', () => {
        const list = mount();

        scrollTo(list, 1400);
        expect(document.activeElement).toBe(document.body);
    });
});
