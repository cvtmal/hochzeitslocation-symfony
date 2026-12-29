import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

// A public-site script, not an admin island: it has no exports and runs once per page, so each test runs it as a
// script over a hand-built filter form. Only what a submit sends is under test here (#66: place and region stay
// parameters of /locations); home-search.js, which writes the pick, has its own test.
const SCRIPT = readFileSync(`${import.meta.dirname}/../../../assets/js/region-filter.js`, 'utf8');

function page({ zip = '', place = '', display = '', canton = '' } = {}) {
    document.body.innerHTML = `
        <div popover>
            <form data-region-filter action="/locations" method="get" data-radius-zero="0 km" data-radius-other="+%n km">
                <input type="text" id="filter-where" name="place" value="${zip}" data-display="${display}">
                <input type="hidden" id="filter-where-value">
                <input type="hidden" name="place" value="${place}" data-where-place disabled>
                ${canton ? `<input type="hidden" name="canton" value="${canton}">` : ''}
                <div data-where-radius><output hidden></output><input type="range" name="radius" min="0" max="50" value="5" data-default="5"></div>
                <ul data-where-regions>
                    <li><input type="checkbox" id="filter-more-region-bern" name="region[]" value="bern"><label for="filter-more-region-bern">Bern</label></li>
                    <li><input type="checkbox" id="filter-more-region-luzern" name="region[]" value="luzern"><label for="filter-more-region-luzern">Luzern</label></li>
                </ul>
            </form>
            <a data-overlay-clear></a>
        </div>`;
    new Function(SCRIPT)();

    return document.querySelector('form');
}

const sent = (form) => decodeURIComponent(new URLSearchParams([...new FormData(form)].filter(([, value]) => value !== '')).toString());
const input = () => document.querySelector('#filter-where');
const change = (control) => control.dispatchEvent(new Event('change', { bubbles: true }));
const pick = (value, label) => {
    const picked = document.querySelector('#filter-where-value');
    input().value = label;
    picked.value = value;
    change(picked);
};
const tick = (slug, checked = true) => {
    const box = document.querySelector(`[value="${slug}"]`);
    box.checked = checked;
    change(box);
};
const type = (text) => {
    input().value = text;
    input().dispatchEvent(new Event('input', { bubbles: true }));
};

describe('"Wo" in the filter dialog (#10)', () => {
    it('sends nothing and hides the radius while no place is set', () => {
        const form = page();

        expect(sent(form)).toBe('');
        expect(document.querySelector('[data-where-radius]').hidden).toBe(true);
    });

    it('sends a picked town with the default radius', () => {
        const form = page();
        pick('town:0193-kriens', '6010 Kriens');

        expect(sent(form)).toBe('place=0193-kriens&radius=5');
        expect(input().value).toBe('6010 Kriens');
        expect(document.querySelector('output').textContent).toBe('+5 km');
    });

    it('ticks the chip of a picked region and empties the field', () => {
        const form = page();
        pick('region:bern', 'Bern');

        expect(sent(form)).toBe('region[]=bern');
        expect(input().value).toBe('');
    });

    it('adds a chip for a picked region that has none', () => {
        const form = page();
        pick('region:chur', 'Chur');

        expect(sent(form)).toBe('region[]=chur');
        expect(document.querySelector('label[for="filter-more-region-chur"]').textContent).toBe('Chur');
    });

    it('lets place and region replace each other', () => {
        const form = page();
        pick('town:0193-kriens', '6010 Kriens');

        tick('bern');
        expect(sent(form)).toBe('region[]=bern');

        type('8712');
        expect(sent(form)).toBe('place=8712&radius=5');
    });

    it('sends every ticked region, a picked one beside the ticked ones, and a place clears them all', () => {
        const form = page();
        tick('luzern');
        tick('bern');
        pick('region:chur', 'Chur');
        expect(sent(form)).toBe('region[]=bern&region[]=luzern&region[]=chur');

        tick('bern', false);
        expect(sent(form)).toBe('region[]=luzern&region[]=chur');

        pick('town:0193-kriens', '6010 Kriens');
        expect(sent(form)).toBe('place=0193-kriens&radius=5');
    });

    it('keeps a link\'s canton until a place, a region or "Alle löschen" replaces it', () => {
        expect(sent(page({ canton: 'zh' }))).toBe('canton=zh');

        const region = page({ canton: 'zh' });
        pick('region:bern', 'Bern');
        expect(sent(region)).toBe('region[]=bern');

        const cleared = page({ canton: 'zh' });
        document.querySelector('[data-overlay-clear]').dispatchEvent(new MouseEvent('click', { cancelable: true }));
        expect(sent(cleared)).toBe('');
    });

    it('drops a chosen town when the text changes', () => {
        const form = page();
        pick('town:0193-kriens', '6010 Kriens');
        type('6010 Krie');

        expect(sent(form)).toBe('');
    });

    it('shows and sends the place the page was opened with, and clears it', () => {
        const form = page({ zip: '8712', place: '8712', display: '8712 Stäfa' });
        expect(input().value).toBe('8712 Stäfa');
        expect(sent(form)).toBe('place=8712&radius=5');

        document.querySelector('[data-overlay-clear]').dispatchEvent(new MouseEvent('click', { cancelable: true }));
        expect(sent(form)).toBe('');
    });
});
