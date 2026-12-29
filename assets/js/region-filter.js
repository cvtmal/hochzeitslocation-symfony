// "Wo möchtest du feiern?" in the filter dialog (#10): one text field for towns, ZIPs, regions and lakes. home-search.js
// suggests and writes the pick into #filter-where-value; this script turns a town into the hidden `place` with its radius
// and a region into its ticked chip, beside the ones already ticked. Place and regions replace each other and a link's hidden `canton`. live-count.js picks up the `change` events.
(() => {
    const form = document.querySelector('form[data-region-filter]');
    const input = form?.querySelector('#filter-where');
    if (!input) {
        return;
    }
    const overlay = form.closest('[popover]');
    const get = (selector) => form.querySelector(selector);
    const picked = get('#filter-where-value');
    const place = get('[data-where-place]');
    const canton = get('[name="canton"]');
    const radius = get('[name="radius"]');
    const output = get('output');
    const chips = get('[data-where-regions]');
    const { radiusZero, radiusOther } = form.dataset;
    const regions = () => [...form.querySelectorAll('[name="region[]"]')];
    const changed = (control) => control.dispatchEvent(new Event('change', { bubbles: true }));

    const sync = () => {
        output.textContent = radius.value === '0' ? radiusZero : radiusOther.replace('%n', radius.value);
        radius.disabled = !place.value;
        get('[data-where-radius]').hidden = !place.value;
    };

    const only = (kind) => {
        if (kind !== 'place') {
            place.value = '';
            input.value = '';
        }
        if (canton) {
            canton.value = '';
        }
        if (kind !== 'region') {
            regions().forEach((box) => {
                box.checked = false;
            });
        }
        sync();
    };

    // A region without a chip gets one, a copy of the first.
    const addRegion = (slug, label) => {
        const chip = chips.firstElementChild.cloneNode(true);
        const box = chip.querySelector('input');
        box.id = `filter-more-region-${slug}`;
        box.value = slug;
        box.removeAttribute('checked');
        chip.querySelector('label').htmlFor = box.id;
        chip.querySelector('label').textContent = label;
        chips.append(chip);

        return box;
    };

    // The no-JS field gives way to the hidden one. The default value is what form.reset() brings back.
    input.removeAttribute('name');
    input.defaultValue = input.dataset.display || input.value;
    input.value = input.defaultValue;
    place.disabled = false;
    output.hidden = false;
    const start = [place.value, canton?.value];
    sync();

    picked.addEventListener('change', (event) => {
        event.stopPropagation();
        const [type, id] = picked.value.split(':');
        if (type === 'region') {
            const box = regions().find(({ value }) => value === id) ?? addRegion(id, input.value);
            box.checked = true;
            changed(box);
        } else {
            radius.value = radius.dataset.default;
            place.value = id;
            only('place');
            changed(place);
        }
    });

    // Four typed digits count as that ZIP; any other edit clears a chosen town.
    input.addEventListener('input', () => {
        const text = input.value.trim();
        place.value = /^\d{4}$/.test(text) ? text : '';
        if (place.value) {
            only('place');
        } else {
            sync();
        }
    });
    radius.addEventListener('input', sync);
    form.addEventListener('change', ({ target }) => {
        if (target.checked && target.name === 'region[]') {
            only('region');
        }
    });

    // overlay-form.js empties the visible controls; the hidden place is this script's.
    overlay.querySelector('[data-overlay-clear]').addEventListener('click', () => {
        place.value = '';
        if (canton) {
            canton.value = '';
        }
        sync();
    });
    overlay.addEventListener('toggle', (event) => {
        if (event.newState === 'closed') {
            [place.value] = start;
            if (canton) {
                [, canton.value] = start;
            }
            setTimeout(sync, 460);
        }
    });
})();
