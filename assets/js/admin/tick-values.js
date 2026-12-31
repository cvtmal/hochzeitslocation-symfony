// A button with `data-tick-values="a b c"` ticks the checkboxes with these values in its field. It never unticks and
// stores nothing itself. The server renders it hidden, because it does nothing without this script.
for (const button of document.querySelectorAll('[data-tick-values]')) {
    button.hidden = false;
}

document.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-tick-values]') : null;
    const field = button?.closest('.field');
    if (!field) {
        return;
    }

    const values = button.dataset.tickValues.split(' ');
    const boxes = [...field.querySelectorAll('input[type="checkbox"]')].filter((box) => !box.checked && values.includes(box.value));
    for (const box of boxes) {
        box.checked = true;
    }
    // One event is enough for the unsaved mark of the form.
    boxes.at(-1)?.dispatchEvent(new Event('change', { bubbles: true }));
});
