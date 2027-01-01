// The end of a term beside its start and its months, in the dialog «Paket aktivieren». It is the same day so many months
// later, or the last day of a shorter month, as `ContractPeriod::ofMonths()` stores it. Computed in UTC, because local
// time could move the day. The listener is on the document: an inline edit replaces the dialog (`crm-record.js`).
const NO_END = '–';

function endOf(start, months) {
    const date = /^(\d{4})-(\d{2})-(\d{2})$/.exec(start);
    if (!date || !/^\d+$/.test(months) || Number(months) < 1 || Number(months) > 60) {
        return NO_END;
    }

    const [year, month, day] = date.slice(1).map(Number);
    const target = month - 1 + Number(months);
    const lastDay = new Date(Date.UTC(year, target + 1, 0)).getUTCDate();
    const end = new Date(Date.UTC(year, target, Math.min(day, lastDay)));

    return [end.getUTCDate(), end.getUTCMonth() + 1].map((part) => String(part).padStart(2, '0')).join('.') + `.${end.getUTCFullYear()}`;
}

document.addEventListener('input', (event) => {
    const form = event.target instanceof Element ? event.target.closest('[data-term-form]') : null;
    if (form) {
        form.querySelector('[data-term-end]').textContent = endOf(form.querySelector('[data-term-start]').value, form.querySelector('[data-term-months]').value);
    }
});
