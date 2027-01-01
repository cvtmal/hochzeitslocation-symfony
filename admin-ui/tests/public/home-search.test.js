import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

// A public-site script, not an admin island: it has no exports and runs once per page, so each test runs it as a
// script over the home form's "Wo?" markup (#72) with a mocked fetch. Target URLs are the resolver's, not under test.
const SCRIPT = readFileSync(`${import.meta.dirname}/../../../assets/js/home-search.js`, 'utf8');

const SUGGESTIONS = [
    { type: 'lake', label: 'Vierwaldstättersee', hint: 'See', value: 'region:vierwaldstaettersee' },
    { type: 'town', label: '6010 Kriens', hint: 'Ort', value: 'town:0193-kriens' },
];

function page() {
    document.body.innerHTML = `
        <form action="/_search/suche" method="get">
            <input type="text" id="home-where" name="wo" data-suggest-url="/_search/wo">
            <input type="hidden" name="ort" id="home-where-value">
            <ul id="home-where-list" role="listbox" hidden></ul>
            <button type="submit">Suchen</button>
        </form>`;
    new Function(SCRIPT)();
    const input = document.querySelector('#home-where');
    input.focus();

    return input;
}

const list = () => document.querySelector('#home-where-list');
const hidden = () => document.querySelector('#home-where-value');
const answer = (suggestions) => Promise.resolve({ ok: true, json: () => Promise.resolve({ suggestions }) });
const type = (input, text) => {
    input.value = text;
    input.dispatchEvent(new Event('input', { bubbles: true }));
};
const key = (input, name) => {
    const event = new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true });
    input.dispatchEvent(event);

    return event;
};
const settle = async () => {
    await vi.advanceTimersByTimeAsync(150);
    await vi.runAllTimersAsync();
};

describe('home search "Wo?" combobox (#72)', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        globalThis.fetch = vi.fn(() => answer(SUGGESTIONS));
    });

    afterEach(() => {
        vi.useRealTimers();
        delete globalThis.fetch;
    });

    it('adds the combobox role and aria attributes on load', () => {
        const input = page();

        expect(input.getAttribute('role')).toBe('combobox');
        expect(input.getAttribute('aria-autocomplete')).toBe('list');
        expect(input.getAttribute('aria-expanded')).toBe('false');
        expect(input.getAttribute('aria-controls')).toBe('home-where-list');
    });

    it('does not fetch for one letter', async () => {
        type(page(), 'V');
        await settle();

        expect(fetch).not.toHaveBeenCalled();
        expect(list().hidden).toBe(true);
    });

    it('fetches once, 150 ms after two letters, from the data-suggest-url', async () => {
        type(page(), 'Vi');
        await vi.advanceTimersByTimeAsync(149);
        expect(fetch).not.toHaveBeenCalled();

        await settle();

        expect(fetch).toHaveBeenCalledTimes(1);
        expect(fetch.mock.calls[0][0]).toBe('/_search/wo?q=Vi');
    });

    it('fetches for a single digit', async () => {
        type(page(), '6');
        await settle();

        expect(fetch).toHaveBeenCalledTimes(1);
        expect(fetch.mock.calls[0][0]).toBe('/_search/wo?q=6');
    });

    it('aborts the earlier request when the text changes', async () => {
        let first;
        fetch.mockImplementationOnce((url, { signal }) => {
            first = signal;

            return new Promise(() => {});
        });
        const input = page();
        type(input, 'Vi');
        await vi.advanceTimersByTimeAsync(150);
        type(input, 'Vie');
        await settle();

        expect(first.aborted).toBe(true);
        expect(fetch).toHaveBeenCalledTimes(2);
        expect(list().hidden).toBe(false);
    });

    it('shows each suggestion with its label and hint and marks the first', async () => {
        const input = page();
        type(input, 'Vierwald');
        await settle();

        const options = [...list().querySelectorAll('[role="option"]')];
        expect(list().hidden).toBe(false);
        expect(input.getAttribute('aria-expanded')).toBe('true');
        expect(options).toHaveLength(2);
        expect(options[0].textContent).toContain('Vierwaldstättersee');
        expect(options[0].querySelector('.suggestions__hint').textContent).toBe('See');
        expect(options[0].getAttribute('aria-selected')).toBe('true');
        expect(input.getAttribute('aria-activedescendant')).toBe(options[0].id);
    });

    it('picks the active row with ArrowDown and Enter, fills ort and closes', async () => {
        const input = page();
        type(input, '60');
        await settle();

        key(input, 'ArrowDown');
        const enter = key(input, 'Enter');

        expect(enter.defaultPrevented).toBe(true);
        expect(input.value).toBe('6010 Kriens');
        expect(hidden().value).toBe('town:0193-kriens');
        expect(list().hidden).toBe(true);
        expect(input.getAttribute('aria-expanded')).toBe('false');
    });

    it('wraps around with the arrow keys', async () => {
        const input = page();
        type(input, 'Vi');
        await settle();

        key(input, 'ArrowUp');

        expect(input.getAttribute('aria-activedescendant')).toBe('home-where-option-1');
    });

    it('clears ort when the visitor types after a pick', async () => {
        const input = page();
        type(input, 'Vi');
        await settle();
        key(input, 'Enter');
        expect(hidden().value).toBe('region:vierwaldstaettersee');

        type(input, 'Vierwaldstättersee x');

        expect(hidden().value).toBe('');
    });

    it('closes the list on Escape and leaves Enter to the form', async () => {
        const input = page();
        type(input, 'Vi');
        await settle();

        key(input, 'Escape');
        const enter = key(input, 'Enter');

        expect(list().hidden).toBe(true);
        expect(enter.defaultPrevented).toBe(false);
        expect(hidden().value).toBe('');
    });

    it('picks a row on click', async () => {
        const input = page();
        type(input, 'Vi');
        await settle();

        list().querySelectorAll('[role="option"]')[1].dispatchEvent(new MouseEvent('click', { bubbles: true }));

        expect(input.value).toBe('6010 Kriens');
        expect(hidden().value).toBe('town:0193-kriens');
    });

    it('leaves no open list when the request fails', async () => {
        fetch.mockImplementation(() => Promise.reject(new TypeError('offline')));
        const input = page();
        type(input, 'Vi');
        await settle();

        expect(list().hidden).toBe(true);
        expect(input.getAttribute('aria-expanded')).toBe('false');
    });

    it('keeps the list hidden for an empty answer', async () => {
        fetch.mockImplementation(() => answer([]));
        type(page(), 'Zzz');
        await settle();

        expect(list().hidden).toBe(true);
    });
});

describe('home search "Art" panel', () => {
    const mountPick = () => {
        document.body.innerHTML = `
            <form>
                <details class="home-search__pick">
                    <summary><span data-pick-value>Alle</span></summary>
                    <label><input type="radio" name="kind" value="castle"><span data-pick-label>Schloss</span></label>
                </details>
            </form>`;
        new Function(SCRIPT)();

        return document.querySelector('details');
    };
    const press = (pick, pointerType, button = 0) => {
        const event = new MouseEvent('pointerdown', { bubbles: true, button });
        Object.defineProperty(event, 'pointerType', { value: pointerType });
        pick.querySelector('summary').dispatchEvent(event);
    };
    // Whether the browser's own toggle of the <details> would run.
    const click = (pick) => pick.querySelector('summary').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

    it('opens on a mouse press, and the click that follows does not shut it', () => {
        const pick = mountPick();

        press(pick, 'mouse');
        expect(pick.open).toBe(true);
        expect(click(pick)).toBe(false);
        expect(pick.open).toBe(true);
    });

    it('leaves the second mouse click to the browser, which shuts it', () => {
        const pick = mountPick();
        press(pick, 'mouse');
        click(pick);

        press(pick, 'mouse');

        expect(pick.open).toBe(true);
        expect(click(pick)).toBe(true);
    });

    it('does not open on a finger press, which may start a scroll: the tap\'s click opens it', () => {
        const pick = mountPick();

        press(pick, 'touch');

        expect(pick.open).toBe(false);
        expect(click(pick)).toBe(true);
    });

    it('does not open on the right mouse button', () => {
        const pick = mountPick();

        press(pick, 'mouse', 2);

        expect(pick.open).toBe(false);
    });
});
