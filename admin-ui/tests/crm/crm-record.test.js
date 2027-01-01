import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';

const card = (text) => `<section data-crm-refresh="company"><p>${text}</p></section>`;

function saved(name = 'company') {
    document.dispatchEvent(new CustomEvent('crm:property-saved', { detail: { name, value: 'co-2', display: 'Neue Firma' } }));
}

function page(body, status = 200) {
    return new Response(`<!doctype html><body>${body}</body>`, { status, headers: { 'Content-Type': 'text/html' } });
}

const settled = () => new Promise((resolve) => { setTimeout(resolve); });

const announce = (detail) => document.dispatchEvent(new CustomEvent('crm:property-saved', { detail }));

describe('crm-record.js', () => {
    beforeAll(async () => {
        await import('../../../assets/js/admin/crm-record.js');
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        document.body.replaceChildren();
    });

    it('replaces the card from a fresh page and leaves text typed in other rows', async () => {
        document.body.innerHTML = `${card('Alte Firma')}<input id="phone" value="getippt">`;
        document.querySelector('#phone').focus();
        const fetch = vi.fn(async () => page(card('Neue Firma')));
        vi.stubGlobal('fetch', fetch);

        saved();
        await settled();

        expect(fetch).toHaveBeenCalledOnce();
        expect(document.querySelector('[data-crm-refresh]').textContent).toBe('Neue Firma');
        expect(document.querySelector('#phone').value).toBe('getippt');
        expect(document.activeElement.id).toBe('phone');
    });

    it.each(['package', 'amount'])('replaces an element that lists several fields when %s changes', async (name) => {
        const offer = (text) => `<section data-crm-refresh="package amount"><p>${text}</p></section>`;
        document.body.innerHTML = offer('Alter Text');
        vi.stubGlobal('fetch', vi.fn(async () => page(offer('Neuer Text'))));

        saved(name);
        await settled();

        expect(document.querySelector('[data-crm-refresh]').textContent).toBe('Neuer Text');
    });

    describe('two panels that hold the saved field', () => {
        const offer = (text) => `<section id="offer" data-crm-refresh="package amount">${text}</section>`;
        const activation = (text) => `<section id="activation" data-crm-refresh="package venue">${text}</section>`;
        const texts = () => ['offer', 'activation'].map((id) => document.getElementById(id).textContent);

        it.each([
            ['replaces both from one copy', offer('Neu A') + activation('Neu B'), ['Neu A', 'Neu B']],
            ['keeps the first when the copy lacks it', activation('Neu B'), ['Alt A', 'Neu B']],
            ['keeps the second when the copy lacks it', offer('Neu A'), ['Neu A', 'Alt B']],
        ])('%s', async (name, copy, expected) => {
            document.body.innerHTML = offer('Alt A') + activation('Alt B');
            const fetch = vi.fn(async () => page(copy));
            vi.stubGlobal('fetch', fetch);

            saved('package');
            await settled();

            expect(fetch).toHaveBeenCalledOnce();
            expect(texts()).toEqual(expected);
            expect(document.querySelectorAll('[data-crm-refresh]')).toHaveLength(2);
        });
    });

    it('keeps the fields of a dialog in step with an inline edit', () => {
        document.body.innerHTML = `
            <select data-crm-follow="package"><option value="">Wählen</option><option value="standard">Standard</option><option value="premium">Premium</option></select>
            <input data-crm-follow="amount" value="7'000">`;
        const select = document.querySelector('select');
        const input = document.querySelector('input');
        select.value = 'standard';

        announce({ name: 'amount', value: '240000', display: "CHF 2'400", draft: "2'400" });
        announce({ name: 'package', value: 'premium', display: 'Premium', draft: 'premium' });

        expect([select.value, input.value]).toEqual(['premium', "2'400"]);

        announce({ name: 'amount', value: null, display: '', draft: null });
        announce({ name: 'package', value: null, display: '', draft: null });

        expect([select.value, input.value]).toEqual(['', '']);
        expect([select.hidden, input.hidden]).toEqual([false, false]);
    });

    it('asks for nothing on a field without a card', async () => {
        document.body.innerHTML = card('Alte Firma');
        const fetch = vi.fn();
        vi.stubGlobal('fetch', fetch);

        saved('phone');
        await settled();

        expect(fetch).not.toHaveBeenCalled();
    });

    it('takes the newest save when two answers cross', async () => {
        document.body.innerHTML = card('Alte Firma');
        let first;
        const fetch = vi.fn()
            .mockImplementationOnce(() => new Promise((resolve) => {
                first = () => resolve(page(card('Veraltet')));
            }))
            .mockImplementationOnce(async () => page(card('Neueste')));
        vi.stubGlobal('fetch', fetch);

        saved();
        saved();
        await settled();
        first();
        await settled();

        expect(document.querySelector('[data-crm-refresh]').textContent).toBe('Neueste');
    });

    it.each([
        ['a failed answer', async () => page(card('Fehlerseite'), 500)],
        ['a redirect to the login', async () => Response.error()],
        ['a lost connection', async () => { throw new TypeError('Failed to fetch'); }],
    ])('keeps the card on %s', async (name, answer) => {
        document.body.innerHTML = card('Alte Firma');
        vi.stubGlobal('fetch', vi.fn(answer));

        saved();
        await settled();

        expect(document.querySelector('[data-crm-refresh]').textContent).toBe('Alte Firma');
    });
});

// Last in the file: each of these loads the script again, and its listener on `document` stays.
describe('crm-record.js after a refused form', () => {
    afterEach(() => {
        vi.restoreAllMocks();
        vi.resetModules();
        document.body.replaceChildren();
    });

    it.each([
        ['takes the address of the record', '<div data-crm-page="/admin/crm/deals/d1"></div><dialog data-dialog-open></dialog>', [[null, '', '/admin/crm/deals/d1']]],
        ['leaves the address of a page that was opened', '<div data-crm-page="/admin/crm/deals/d1"></div><dialog></dialog>', []],
    ])('%s', async (_, body, calls) => {
        const replaceState = vi.spyOn(window.history, 'replaceState').mockImplementation(() => {});
        document.body.innerHTML = body;
        vi.resetModules();

        await import('../../../assets/js/admin/crm-record.js');

        expect(replaceState.mock.calls).toEqual(calls);
    });
});
