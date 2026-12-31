import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

const chip = (value, checked = false) => `<input type="checkbox" value="${value}"${checked ? ' checked' : ''}>`;

const ticked = (id) => [...document.querySelectorAll(`#${id} input:checked`)].map((box) => box.value);

describe('tick-values.js', () => {
    let button;
    let changes;

    beforeAll(async () => {
        document.body.innerHTML = `
            <details class="field" id="dining">
                <button type="button" hidden data-tick-values="vegan halal kosher">Alles möglich</button>
                <div class="choice-list"></div>
            </details>
            <div class="field" id="other"></div>`;
        button = document.querySelector('button');
        document.addEventListener('change', (event) => changes(event));
        await import('../../assets/js/admin/tick-values.js');
    });

    beforeEach(() => {
        changes = vi.fn();
        document.querySelector('#dining .choice-list').innerHTML = chip('vegan', true) + chip('halal') + chip('kosher') + chip('flying_dinner') + chip('brunch', true);
        document.getElementById('other').innerHTML = chip('halal');
    });

    it('shows the button', () => {
        expect(button.hidden).toBe(false);
    });

    it('ticks the listed values only and says so once', () => {
        button.click();

        expect(ticked('dining')).toEqual(['vegan', 'halal', 'kosher', 'brunch']);
        expect(changes).toHaveBeenCalledTimes(1);
        expect(changes.mock.calls[0][0].target.value).toBe('kosher');
    });

    it('never unticks and stays silent when nothing is left to tick', () => {
        button.click();
        changes.mockClear();

        button.click();

        expect(ticked('dining')).toEqual(['vegan', 'halal', 'kosher', 'brunch']);
        expect(changes).not.toHaveBeenCalled();
    });

    it('leaves the checkboxes of another field alone', () => {
        button.click();

        expect(ticked('other')).toEqual([]);
    });
});
