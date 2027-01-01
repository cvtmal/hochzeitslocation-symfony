// "Wo" (#72): turns each text field with a data-suggest-url into a combobox over `_search_where`: the header's search and
// the filter dialog. For a field `x` the list is `x-list` and the hidden field `x-value`; a pick writes its value there
// with a `change` event. The resolver `home_search` decides every target URL; in the dialog region-filter.js reads the
// value. A list that comes with rows shows them while the field is empty. The header's "Art" is a <details> with
// radios: a choice goes into the summary and closes it, as do Escape and a click outside.
document.querySelectorAll('[data-suggest-url]').forEach((input) => {
    const list = document.getElementById(`${input.id}-list`);
    const value = document.getElementById(`${input.id}-value`);
    if (!list || !value) {
        return;
    }
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', list.id);

    const defaults = [...list.children];
    const items = () => [...list.querySelectorAll('[role="option"]')];
    let active = -1;
    let timer;
    let request;
    const mark = (index) => {
        const shown = items();
        active = shown.length ? (index + shown.length) % shown.length : -1;
        shown.forEach((item, i) => item.setAttribute('aria-selected', i === active));
        if (active < 0) {
            input.removeAttribute('aria-activedescendant');
        } else {
            input.setAttribute('aria-activedescendant', shown[active].id);
            shown[active].scrollIntoView?.({ block: 'nearest' });
        }
    };
    // Cancels the pending lookup too: a late answer must not reopen the list.
    const close = () => {
        clearTimeout(timer);
        request?.abort();
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };
    const choose = (item) => {
        if (item.dataset.href) {
            location.assign(item.dataset.href);

            return;
        }
        input.value = item.dataset.label;
        value.value = item.dataset.value;
        close();
        value.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const show = (suggestions) => {
        if (!suggestions.length || document.activeElement !== input) {
            close();
            return;
        }
        list.replaceChildren(...suggestions.map(({ type, label, hint, value: picked }, index) => {
            const item = document.createElement('li');
            const tile = document.createElement('span');
            const text = document.createElement('span');
            const name = document.createElement('strong');
            const note = document.createElement('span');
            item.className = 'search-option';
            tile.className = 'search-option__tile';
            text.className = 'search-option__text';
            item.setAttribute('role', 'option');
            item.id = `${input.id}-option-${index}`;
            item.dataset.label = label;
            item.dataset.value = picked;
            note.className = 'suggestions__hint';
            note.textContent = hint;
            name.textContent = label;
            tile.append(input.parentElement.querySelector(`[data-suggest-icon="${type}"]`)?.firstElementChild.cloneNode(true) ?? '');
            text.append(name, ' ', note);
            item.append(tile, text);
            return item;
        }));
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        mark(0);
    };

    // The suggested rows, while nothing is typed: none is marked, so Enter submits the form.
    const suggest = () => {
        if (!defaults.length || input.value.trim()) {
            return;
        }
        list.replaceChildren(...defaults);
        defaults.forEach((item) => item.setAttribute('aria-selected', 'false'));
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    };

    input.addEventListener('focus', () => {
        document.querySelectorAll('.home-search__pick[open]').forEach((pick) => {
            pick.open = false;
        });
        suggest();
    });
    input.addEventListener('blur', close);
    // Keeps focus in the input, so the blur above does not close the list before the click.
    list.addEventListener('mousedown', (event) => event.preventDefault());
    list.addEventListener('click', (event) => {
        const item = event.target.closest('[role="option"]');
        if (item) {
            choose(item);
        }
    });
    input.addEventListener('keydown', (event) => {
        if (list.hidden) {
            return;
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            mark(active + (event.key === 'ArrowDown' ? 1 : -1));
        } else if (event.key === 'Enter' && active >= 0) {
            // Takes the row; the next Enter submits the form.
            event.preventDefault();
            choose(items()[active]);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            close();
        }
    });
    input.addEventListener('input', () => {
        const text = input.value.trim();
        // An edit drops an earlier pick and the old list: Enter would take its first row.
        value.value = '';
        close();
        if (text.length < (/^\d/.test(text) ? 1 : 2)) {
            suggest();

            return;
        }
        timer = setTimeout(async () => {
            request = new AbortController();
            const { signal } = request;
            try {
                const response = await fetch(`${input.dataset.suggestUrl}?q=${encodeURIComponent(text)}`, { signal });
                if (!response.ok) {
                    throw new Error();
                }
                const { suggestions } = await response.json();
                show(suggestions ?? []);
            } catch {
                // Aborted: a newer keystroke may have set a timer that close() would cancel.
                if (!signal.aborted) {
                    close();
                }
            }
        }, 150);
    });
});

const picks = [...document.querySelectorAll('.home-search__pick')];
const shut = (but) => picks.forEach((pick) => {
    if (pick !== but) {
        pick.open = false;
    }
});
picks.forEach((pick) => {
    // A mouse press opens it before "Wo" blurs, so the CSS slides across; its click must not shut it. A finger's
    // press may be a scroll.
    const summary = pick.firstElementChild;
    let pressed;
    summary.addEventListener('pointerdown', ({ button, pointerType }) => {
        pressed = pointerType === 'mouse' && !button && !pick.open;
        pick.open ||= pressed;
    });
    summary.addEventListener('click', (event) => {
        if (pressed) {
            event.preventDefault();
            pressed = false;
        }
    });
    pick.addEventListener('change', ({ target }) => {
        pick.querySelector('[data-pick-value]').textContent = target.closest('label').querySelector('[data-pick-label]').textContent;
        pick.open = false;
        pick.querySelector('summary').focus();
    });
    pick.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && pick.open) {
            pick.open = false;
            pick.querySelector('summary').focus();
        }
    });
});
document.addEventListener('click', ({ target }) => shut(target.closest?.('.home-search__pick')));
