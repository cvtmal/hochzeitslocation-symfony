// Home search "Wo?" (#72): turns the plain text field into a combobox over `_search_where`. A pick writes the suggestion's
// value into the hidden `ort`; the resolver `home_search` decides every target URL, so no URL rule lives here. Without
// this script the field is a plain text input and the resolver reads `wo` alone.
(() => {
    const input = document.getElementById('home-where');
    if (!input) {
        return;
    }
    const list = document.getElementById(input.getAttribute('aria-controls') ?? 'home-where-list');
    const value = document.getElementById('home-where-value');
    if (!list || !value) {
        return;
    }
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', list.id);

    const items = () => [...list.children];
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
    // Closing cancels the pending lookup, so a late answer never reopens a list the visitor has left.
    const close = () => {
        clearTimeout(timer);
        request?.abort();
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };
    const choose = (item) => {
        input.value = item.dataset.label;
        value.value = item.dataset.value;
        close();
    };
    const show = (suggestions) => {
        if (!suggestions.length || document.activeElement !== input) {
            close();
            return;
        }
        list.replaceChildren(...suggestions.map(({ label, hint, value: picked }, index) => {
            const item = document.createElement('li');
            const note = document.createElement('span');
            item.setAttribute('role', 'option');
            item.id = `home-where-option-${index}`;
            item.dataset.label = label;
            item.dataset.value = picked;
            note.className = 'home-search__hint';
            note.textContent = hint;
            item.append(label, ' ', note);
            return item;
        }));
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        mark(0);
    };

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
        // Any edit drops an earlier pick, and a list older than the text must go: Enter would take its first row.
        value.value = '';
        close();
        if (text.length < (/^\d/.test(text) ? 1 : 2)) {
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
                // Aborted means a newer keystroke may have set a timer that close() would cancel.
                if (!signal.aborted) {
                    close();
                }
            }
        }, 150);
    });
})();
