import { afterEach, beforeAll, describe, expect, it } from 'vitest';

// assets/js/admin/serp-preview.js listens on document, as the other delegated scripts of vanilla-scripts.test.js.
beforeAll(async () => {
    await import('../../assets/js/admin/serp-preview.js');
});

afterEach(() => {
    document.body.replaceChildren();
});

function editor() {
    document.body.innerHTML = `
        <input id="t" data-serp-source="title" placeholder="Standardtitel">
        <textarea id="d" data-serp-source="description" placeholder="Standardbeschreibung"></textarea>
        <p data-serp-target="title">Standardtitel</p>
        <p data-serp-target="description">Standardbeschreibung</p>`;
}

function type(id, value) {
    const field = document.getElementById(id);
    field.value = value;
    field.dispatchEvent(new Event('input', { bubbles: true }));
}

function shown(name) {
    return document.querySelector(`[data-serp-target="${name}"]`).textContent;
}

describe('serp-preview.js', () => {
    it('shows a typed title and description, trimmed', () => {
        editor();

        type('t', '  Heiraten am Zürichsee ');
        type('d', 'Schlösser und Seeufer.');

        expect(shown('title')).toBe('Heiraten am Zürichsee');
        expect(shown('description')).toBe('Schlösser und Seeufer.');
    });

    it('shows the default again when a field is emptied', () => {
        editor();
        type('t', 'Eigener Titel');

        type('t', '   ');

        expect(shown('title')).toBe('Standardtitel');
    });

    it('updates only the preview of the field it belongs to', () => {
        editor();

        type('t', 'Eigener Titel');

        expect(shown('description')).toBe('Standardbeschreibung');
    });

    it('ignores fields without the hook', () => {
        editor();
        document.body.insertAdjacentHTML('beforeend', '<input id="other">');

        type('other', 'Etwas');

        expect(shown('title')).toBe('Standardtitel');
    });
});
