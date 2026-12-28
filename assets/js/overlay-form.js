// Overlay form (#12, shared with #11): "Filter löschen" empties the form (checkboxes and radios unchecked, text and
// selects emptied, hidden inputs kept) and stays open, closing discards what was not applied. For every form[data-overlay-form] in a popover; the link is [data-overlay-clear]. live-count.js recounts.
// A second tap on a chosen radio unticks it. A URL that ends in #<overlay id> opens that overlay (the header's search button on a phone, the home page's "Filter").
// Self-contained: no imports, no globals.
(() => {
    document.querySelectorAll('form[data-overlay-form]').forEach((form) => {
        const overlay = form.closest('[popover]');
        if (!overlay) {
            return;
        }

        overlay.querySelector('[data-overlay-clear]')?.addEventListener('click', (event) => {
            event.preventDefault();
            [...form.elements].forEach((control) => {
                if (control.type === 'checkbox' || control.type === 'radio') {
                    control.checked = false;
                } else if (control.matches('input:not([type="hidden"]), select')) {
                    control.value = control.dataset.default ?? '';
                }
            });
            form.dispatchEvent(new Event('change'));
        });

        let held = null;
        form.addEventListener('pointerdown', ({ target }) => {
            const radio = target.closest('label')?.control;
            held = radio?.type === 'radio' && radio.checked ? radio : null;
        });
        form.addEventListener('click', ({ target }) => {
            if (target === held) {
                held.checked = false;
                held = null;
                target.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        // Restores what the server rendered; a hidden field is never changed here. Only once the overlay has faded
        // away (its leaving time in CSS is below this), so nothing in it changes while it is still seen.
        let leaving;
        overlay.addEventListener('toggle', (event) => {
            clearTimeout(leaving);
            if (event.newState === 'closed') {
                leaving = setTimeout(() => form.reset(), 450);
            }
        });

        // Opened by the address: only once the page has loaded and settled, so its motion does not share the frames
        // with the page's first paint.
        if (location.hash === `#${overlay.id}`) {
            const open = () => setTimeout(() => overlay.showPopover(), 150);
            if (document.readyState === 'complete') {
                open();
            } else {
                addEventListener('load', open, { once: true });
            }
        }
    });
})();
