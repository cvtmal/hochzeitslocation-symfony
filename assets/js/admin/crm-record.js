// Keeps a CRM record's head in step with its inline editor (`crm:property-saved` from the
// `record-properties` island): an element `[data-crm-follow="<field>"]` takes the saved display text, a
// link also the value as its address, a pill also the tone of `data-crm-tones` ({code: tone}). An emptied
// field hides it. A form field takes `draft`, the text to edit, so a dialog prefilled from the record does not
// save the values of the page load over an inline edit. Without JS the page shows the saved values on the next load. `[data-crm-refresh="<fields>"]`,
// one or more field names, marks what the event cannot rebuild, such as the Firma card's initials and stage: that element is replaced
// from a fresh copy of the page, never by a reload, which would lose what is typed in other rows. If the
// copy fails the element stays as it was until the next load; the saved row itself is right.
let pendingRefresh = null;

// A refused dialog answers its POST with this page: a reload (the timeline does one) would send the form again, and an
// address like `/angebot` takes no GET. Replacing the history entry makes every later load of the page a GET.
const ownAddress = document.querySelector('[data-crm-page]')?.dataset.crmPage;
if (ownAddress && document.querySelector('dialog[data-dialog-open]')) {
    window.history.replaceState(window.history.state, '', ownAddress);
}

async function refresh(selector) {
    pendingRefresh?.abort();
    const controller = new AbortController();
    pendingRefresh = controller;

    try {
        const response = await fetch(window.location.href, { redirect: 'manual', signal: controller.signal });
        if (!response.ok) {
            return;
        }
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        if (controller.signal.aborted) {
            return;
        }
        // Several panels can hold one field, and the copy can lack one of them, so a panel is found by its id.
        for (const stale of document.querySelectorAll(selector)) {
            const fresh = stale.id ? page.getElementById(stale.id) : page.querySelector(selector);
            if (fresh) {
                stale.replaceWith(fresh);
            }
        }
    } catch {
        // A newer save took over, or the copy failed: see above.
    }
}

document.addEventListener('crm:property-saved', (event) => {
    const { name, value, display, draft } = event.detail ?? {};
    if (typeof name !== 'string') {
        return;
    }
    const refreshed = `[data-crm-refresh~="${CSS.escape(name)}"]`;
    if (document.querySelector(refreshed)) {
        refresh(refreshed);
    }
    for (const target of document.querySelectorAll(`[data-crm-follow="${CSS.escape(name)}"]`)) {
        if (target.matches('input, select')) {
            target.value = draft ?? '';
            continue;
        }
        target.textContent = display ?? '';
        target.hidden = !display;
        if (target instanceof HTMLAnchorElement && value) {
            target.href = value;
        }
        if (target.dataset.crmTones) {
            const tones = JSON.parse(target.dataset.crmTones);
            target.className = `pill pill--${tones[value] ?? 'grey'}`;
        }
    }
});
