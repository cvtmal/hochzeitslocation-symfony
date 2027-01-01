import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

const FORM = `
    <form data-term-form>
        <input type="date" data-term-start>
        <input type="number" data-term-months>
        <output data-term-end></output>
    </form>`;

const input = (target) => target.dispatchEvent(new Event('input', { bubbles: true }));

const end = () => document.querySelector('[data-term-end]').textContent;

function type(start, months) {
    document.querySelector('[data-term-start]').value = start;
    const field = document.querySelector('[data-term-months]');
    field.value = months;
    input(field);
}

describe('term-end.js', () => {
    const failed = vi.fn();

    // The page is empty while the script loads, as with a dialog that an inline edit puts in later.
    beforeAll(async () => {
        document.body.replaceChildren();
        await import('../../assets/js/admin/term-end.js');
    });

    beforeEach(() => {
        failed.mockClear();
        window.addEventListener('error', failed);
        document.body.innerHTML = FORM;
    });

    afterEach(() => {
        window.removeEventListener('error', failed);
        document.body.replaceChildren();
    });

    // The same rows as `lengths()` in tests/Unit/Crm/ContractPeriodTest.php: the page shows the day that PHP stores.
    it.each([
        ['2027-01-01', '13', '01.02.2028'],
        ['2027-01-01', '12', '01.01.2028'],
        ['2027-01-31', '1', '28.02.2027'],
        ['2027-01-31', '13', '29.02.2028'],
        ['2027-11-30', '3', '29.02.2028'],
        ['2027-12-15', '1', '15.01.2028'],
        ['2027-05-10', '60', '10.05.2032'],
    ])('a term from %s over %s months ends on %s', (start, months, expected) => {
        type(start, months);

        expect(end()).toBe(expected);
    });

    it.each([
        ['no month', '2027-01-01', '0'],
        ['more than five years', '2027-01-01', '61'],
        ['a part of a month', '2027-01-01', '1.5'],
        ['empty months', '2027-01-01', ''],
        ['an empty start', '', '12'],
    ])('shows a dash for %s', (name, start, months) => {
        type('2027-01-01', '12');
        expect(end()).toBe('01.01.2028');

        type(start, months);

        expect(end()).toBe('–');
    });

    it('follows a change of the start too', () => {
        type('2027-01-01', '12');
        const start = document.querySelector('[data-term-start]');
        start.value = '2027-02-01';
        input(start);

        expect(end()).toBe('01.02.2028');
    });

    it('works in a form that replaces the first one', () => {
        type('2027-01-01', '12');
        document.body.innerHTML = FORM;
        expect(end()).toBe('');

        type('2027-01-01', '13');

        expect(end()).toBe('01.02.2028');
    });

    it('ignores input outside a term form', () => {
        type('2027-01-01', '12');
        document.querySelector('[data-term-months]').value = '13';
        document.body.insertAdjacentHTML('beforeend', '<input id="other">');

        input(document.getElementById('other'));
        input(document);

        expect(end()).toBe('01.01.2028');
        expect(failed).not.toHaveBeenCalled();
    });
});
