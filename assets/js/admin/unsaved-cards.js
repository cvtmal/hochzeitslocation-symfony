// Warns before the page is left with typed input in a form that is not being saved (D28). Each /admin editor card is
// its own form, and a save reloads the page, so the other cards' input would otherwise vanish without a word. A form
// opts in with `data-unsaved-guard`. Its first input sets `data-dirty` on it, which is the state: the save bar
// (`components/_save_bar`) shows «Ungespeicherte Änderungen» through CSS on it, and a form the server re-renders with
// `data-dirty` (/konto after a refused save, #86) is dirty from the start. A fresh page after a save starts clean.
let submitted = null;

function markDirty(event) {
    const field = event.target;
    const form = field instanceof Element ? (field.form ?? field.closest('form')) : null;
    if (form instanceof HTMLFormElement && form.matches('[data-unsaved-guard]')) {
        form.dataset.dirty = '';
    }
}

document.addEventListener('input', markDirty);
document.addEventListener('change', markDirty);

document.addEventListener('submit', (event) => {
    submitted = event.target;
});

// A field reached by Tab must clear the sticky save bar of its form. `scroll-padding-bottom` covers one-line fields,
// but Chrome scrolls only a textarea's caret line into view, so its lower edge and focus ring can stay under the bar.
const FOCUS_RING = 8;

document.addEventListener('focusin', (event) => {
    const field = event.target;
    const bar = field instanceof Element ? field.closest('form')?.querySelector('.save-bar') : null;
    if (!bar || bar.contains(field)) {
        return;
    }
    const overlap = field.getBoundingClientRect().bottom + FOCUS_RING - bar.getBoundingClientRect().top;
    if (overlap > 0) {
        window.scrollBy(0, overlap);
    }
});

window.addEventListener('beforeunload', (event) => {
    const unsaved = [...document.querySelectorAll('form[data-unsaved-guard][data-dirty]')].some((form) => form !== submitted);
    // A cancelled leave keeps the page: the next attempt is judged on its own.
    submitted = null;
    if (unsaved) {
        event.preventDefault();
        // Chromium before 119 and Safari still need the legacy return value.
        event.returnValue = '';
    }
});
