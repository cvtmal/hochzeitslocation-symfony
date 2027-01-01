import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import lengthCount from './fixtures/length-count.json';

let shortcutOnLoad;
let copyHiddenAfterLoad;
const writeText = vi.fn(() => Promise.resolve());

// The delegated scripts of assets/js/admin/, which listen on document: imported once, as a page does.
beforeAll(async () => {
    Object.defineProperty(navigator, 'platform', { value: 'Win32', configurable: true });
    document.body.innerHTML = '<kbd data-shortcut-other="Strg+K">⌘K</kbd>';

    await import('../../assets/js/admin/palette-trigger.js');
    shortcutOnLoad = document.querySelector('kbd').textContent;

    await import('../../assets/js/admin/char-counter.js');
    await import('../../assets/js/admin/markdown-preview.js');
    await import('../../assets/js/admin/unsaved-cards.js');
    await import('../../assets/js/dialog.js');

    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    document.body.innerHTML = '<button hidden data-copy-text="x">Link kopieren</button>';
    await import('../../assets/js/admin/copy-link.js');
    copyHiddenAfterLoad = document.querySelector('button').hidden;
});

afterEach(() => {
    vi.unstubAllGlobals();
    document.body.replaceChildren();
});

describe('palette-trigger.js', () => {
    it('shows the shortcut of the platform', () => {
        expect(shortcutOnLoad).toBe('Strg+K');
    });

    it('does nothing once no deferred island is left', () => {
        const event = new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, cancelable: true, bubbles: true });

        document.dispatchEvent(event);

        expect(event.defaultPrevented).toBe(false);
    });

    it('removes the attribute on the shortcut, and restores it after a failed import', async () => {
        document.body.innerHTML = '<div data-island="command-palette" data-island-defer="/nonexistent-entry.js"></div>';
        const mount = document.querySelector('[data-island]');
        const event = new KeyboardEvent('keydown', { key: 'K', metaKey: true, cancelable: true, bubbles: true });

        document.dispatchEvent(event);

        expect(event.defaultPrevented).toBe(true);
        expect(mount.dataset.islandDefer).toBeUndefined();
        await vi.waitFor(() => expect(mount.dataset.islandDefer).toBe('/nonexistent-entry.js'));
    });

    it('opens on a click on the trigger', () => {
        document.body.innerHTML = '<button data-palette-open><span>Suchen</span></button><div data-island="x" data-island-defer="/nonexistent-entry.js"></div>';

        document.querySelector('span').click();

        expect(document.querySelector('[data-island]').dataset.islandDefer).toBeUndefined();
    });

    it('ignores the shortcut with Shift', () => {
        document.body.innerHTML = '<div data-island="x" data-island-defer="/e.js"></div>';

        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, shiftKey: true, bubbles: true }));

        expect(document.querySelector('[data-island]').dataset.islandDefer).toBe('/e.js');
    });
});

describe('copy-link.js', () => {
    it('shows the button, copies the link and confirms it for two seconds', async () => {
        vi.useFakeTimers();
        document.body.innerHTML = '<p data-copy-status></p><button data-copy-text="https://example.ch/einladung/abc" data-copied-label="Kopiert">Link kopieren</button>';
        const button = document.querySelector('button');
        const status = document.querySelector('[data-copy-status]');

        button.click();
        await vi.advanceTimersByTimeAsync(0);

        expect(copyHiddenAfterLoad).toBe(false);
        expect(writeText).toHaveBeenCalledExactlyOnceWith('https://example.ch/einladung/abc');
        expect([button.textContent, status.textContent]).toEqual(['Kopiert', 'Kopiert']);

        await vi.advanceTimersByTimeAsync(2000);
        vi.useRealTimers();

        expect([button.textContent, status.textContent]).toEqual(['Link kopieren', '']);
    });
});

describe('char-counter.js', () => {
    function field(value, max = 10) {
        document.body.innerHTML = `<textarea id="f" data-counter-max="${max}"></textarea><span data-counter-for="f"></span>`;
        const textarea = document.querySelector('textarea');
        textarea.value = value;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));

        return document.querySelector('[data-counter-for]');
    }

    it('counts a newline as the \\r\\n the browser submits', () => {
        expect(field('a\nb').textContent).toBe('4 / 10');
    });

    it('counts an emoji as one character, as mb_strlen does', () => {
        expect(field('😀a').textContent).toBe('2 / 10');
    });

    it('ignores what Symfony trims', () => {
        expect(field('  ab \n').textContent).toBe('2 / 10');
    });

    it('marks the limit passed', () => {
        expect(field('abc', 2).classList.contains('field__counter--over')).toBe(true);
        expect(field('ab', 2).classList.contains('field__counter--over')).toBe(false);
    });

    // The texts LengthCountTest puts through the form and the handler; a field's value holds LF only.
    it('agrees with the server on the limit', () => {
        const fits = field(lengthCount.fits.replace(/\r\n/g, '\n'), lengthCount.limit);
        expect(fits.textContent).toBe('60 / 60');
        expect(fits.classList.contains('field__counter--over')).toBe(false);

        const over = field(lengthCount.over.replace(/\r\n/g, '\n'), lengthCount.limit);
        expect(over.textContent).toBe('61 / 60');
        expect(over.classList.contains('field__counter--over')).toBe(true);
    });
});

describe('markdown-preview.js', () => {
    function page() {
        document.head.innerHTML = '<meta name="csrf-token" content="token-1">';
        document.body.innerHTML = `
            <div data-markdown data-markdown-url="/preview" data-session-gone="Sitzung weg" data-error="Fehler">
                <button data-markdown-preview>Vorschau</button>
                <textarea>**fett**</textarea>
                <p data-markdown-status hidden></p>
                <div data-markdown-output></div>
            </div>`;

        return {
            status: document.querySelector('[data-markdown-status]'),
            output: document.querySelector('[data-markdown-output]'),
        };
    }

    const preview = async (response) => {
        vi.stubGlobal('fetch', vi.fn(async () => response));
        const elements = page();
        document.querySelector('[data-markdown-preview]').click();
        await vi.waitFor(() => expect(fetch).toHaveBeenCalled());
        await new Promise((resolve) => {
            setTimeout(resolve);
        });

        return elements;
    };

    it('posts the text with the token and shows the answer', async () => {
        const { output, status } = await preview(new Response('{"html":"<p><strong>fett</strong></p>"}', { headers: { 'Content-Type': 'application/json' } }));

        const [url, init] = fetch.mock.calls[0];
        expect(url).toBe('/preview');
        expect(init.method).toBe('POST');
        expect(init.redirect).toBe('manual');
        expect(init.headers['X-CSRF-Token']).toBe('token-1');
        expect(init.body).toBe('{"text":"**fett**"}');
        expect(output.innerHTML).toBe('<p><strong>fett</strong></p>');
        expect(status.hidden).toBe(true);
    });

    it.each([413, 500, 504])('a %i is an error and not a lost session', async (code) => {
        const { status } = await preview(new Response('<html>', { status: code, headers: { 'Content-Type': 'text/html' } }));

        expect(status.textContent).toBe('Fehler');
    });

    it('an opaque redirect is a lost session', async () => {
        const redirect = Object.defineProperties(new Response(null), { type: { value: 'opaqueredirect' }, ok: { value: false }, status: { value: 0 } });

        const { status } = await preview(redirect);

        expect(status.textContent).toBe('Sitzung weg');
        expect(status.hidden).toBe(false);
    });

    it('a 401 is a lost session', async () => {
        const { status } = await preview(new Response(null, { status: 401 }));

        expect(status.textContent).toBe('Sitzung weg');
    });

    it('a login page delivered as a 200 is a lost session', async () => {
        const { status } = await preview(new Response('<html>', { headers: { 'Content-Type': 'text/html' } }));

        expect(status.textContent).toBe('Sitzung weg');
    });

    it('a network failure is an error', async () => {
        vi.stubGlobal('fetch', vi.fn(async () => {
            throw new TypeError('Failed to fetch');
        }));
        const { status } = page();

        document.querySelector('[data-markdown-preview]').click();
        await vi.waitFor(() => expect(status.textContent).toBe('Fehler'));
    });
});

describe('unsaved-cards.js', () => {
    function cards() {
        document.body.innerHTML = `
            <form id="a" data-unsaved-guard><input name="a"><button>Speichern</button></form>
            <form id="b" data-unsaved-guard><textarea name="b"></textarea><select name="c"><option>1</option><option>2</option></select></form>
            <form id="publish"><button>Publizieren</button></form>`;
    }

    function type(selector) {
        document.querySelector(selector).dispatchEvent(new Event('input', { bubbles: true }));
    }

    function submit(id) {
        document.getElementById(id).dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    }

    function leaving() {
        const event = new Event('beforeunload', { cancelable: true });
        window.dispatchEvent(event);

        return event.defaultPrevented;
    }

    it('warns when another card has input while one card is saved', () => {
        cards();
        type('#b textarea');
        submit('a');

        expect(leaving()).toBe(true);
    });

    it('lets the card with the input save without a warning', () => {
        cards();
        type('#a input');
        submit('a');

        expect(leaving()).toBe(false);
    });

    it('stays quiet on a page left without input', () => {
        cards();

        expect(leaving()).toBe(false);
    });

    it('warns on a change of a select and on a form that is not a card', () => {
        cards();
        document.querySelector('#b select').dispatchEvent(new Event('change', { bubbles: true }));
        submit('publish');

        expect(leaving()).toBe(true);
    });

    it('ignores input in a form without the attribute', () => {
        document.body.innerHTML = '<form id="search"><input name="q"></form>';
        type('#search input');

        expect(leaving()).toBe(false);
    });

    it('judges a second attempt after a cancelled leave on its own', () => {
        cards();
        type('#a input');
        submit('a');
        expect(leaving()).toBe(false);

        expect(leaving()).toBe(true);
    });

    it('sets data-dirty on the form at the first input, for the save bar', () => {
        cards();
        expect(document.getElementById('a').hasAttribute('data-dirty')).toBe(false);

        type('#a input');

        expect(document.getElementById('a').hasAttribute('data-dirty')).toBe(true);
        expect(document.getElementById('b').hasAttribute('data-dirty')).toBe(false);
    });

    it('warns for a form the server rendered with data-dirty, before any input', () => {
        document.body.innerHTML = '<form id="page" data-unsaved-guard data-dirty><input name="a"><button>Speichern</button></form>';

        expect(leaving()).toBe(true);
    });

    it('lets the one page form save without a warning, also after a re-render with data-dirty', () => {
        document.body.innerHTML = '<form id="page" data-unsaved-guard data-dirty><input name="a"><textarea name="b"></textarea><button>Speichern</button></form>';
        type('#page input');
        type('#page textarea');
        submit('page');

        expect(leaving()).toBe(false);
    });

    describe('a focused field and the save bar', () => {
        function page() {
            document.body.innerHTML = `
                <form id="page" data-unsaved-guard><input name="a"><textarea name="b"></textarea>
                    <div class="save-bar"><button>Speichern</button></div></form>
                <form id="other"><textarea name="c"></textarea></form>`;
            const bar = document.querySelector('.save-bar');
            bar.getBoundingClientRect = () => ({ top: 800, bottom: 880 });

            return bar;
        }

        function focusAt(selector, bottom) {
            const field = document.querySelector(selector);
            field.getBoundingClientRect = () => ({ top: bottom - 60, bottom });
            field.focus();
        }

        it('scrolls a field whose lower edge and focus ring sit under the bar up by the overlap', () => {
            page();
            const scrollBy = vi.fn();
            vi.stubGlobal('scrollBy', scrollBy);

            focusAt('#page textarea', 830);

            expect(scrollBy).toHaveBeenCalledExactlyOnceWith(0, 38);
        });

        it('leaves a field clear of the bar, the bar itself and a form without a bar alone', () => {
            page();
            const scrollBy = vi.fn();
            vi.stubGlobal('scrollBy', scrollBy);

            focusAt('#page input', 792);
            focusAt('.save-bar button', 880);
            focusAt('#other textarea', 900);

            expect(scrollBy).not.toHaveBeenCalled();
        });
    });
});

describe('dialog-open.js', () => {
    it('opens the dialog of a refused form and leaves the others closed', async () => {
        document.body.innerHTML = '<dialog id="other" data-dialog></dialog><dialog id="refused" data-dialog data-dialog-open></dialog>';

        await import('../../assets/js/admin/dialog-open.js');

        expect(document.getElementById('refused').open).toBe(true);
        expect(document.getElementById('other').open).toBe(false);
    });
});

describe('dialog.js', () => {
    it('returns focus to the popover trigger when the opener sits in a closed popover', () => {
        document.body.innerHTML = `
            <button popovertarget="more">Mehr</button>
            <div id="more" popover><button commandfor="confirm" command="show-modal">Löschen</button></div>
            <dialog id="confirm" data-dialog><button>Abbrechen</button></dialog>`;
        const dialog = document.getElementById('confirm');
        dialog.showModal();
        dialog.querySelector('button').focus();

        dialog.close();

        expect(document.activeElement).toBe(document.querySelector('[popovertarget]'));
    });

    it('returns focus to a visible opener and leaves focus that moved elsewhere alone', () => {
        document.body.innerHTML = `
            <button commandfor="confirm" command="show-modal">Öffnen</button><input>
            <dialog id="confirm" data-dialog><button>Abbrechen</button></dialog>`;
        const dialog = document.getElementById('confirm');
        dialog.showModal();
        document.activeElement.blur();
        dialog.close();
        expect(document.activeElement).toBe(document.querySelector('[commandfor]'));

        dialog.showModal();
        document.querySelector('input').focus();
        dialog.close();
        expect(document.activeElement).toBe(document.querySelector('input'));
    });
});
