// "Link kopieren" (#95): a button with data-copy-text. It ships hidden, because without the clipboard API (an old
// browser, plain http) it could do nothing. The confirmation shows in the button for two seconds and is
// announced through the page's one [data-copy-status].
const CONFIRMATION_MS = 2000;

if (navigator.clipboard) {
    document.querySelectorAll('[data-copy-text]').forEach((button) => {
        button.hidden = false;
    });

    document.addEventListener('click', async (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-copy-text]') : null;
        if (!button || button.dataset.copied !== undefined) {
            return;
        }

        try {
            await navigator.clipboard.writeText(button.dataset.copyText);
        } catch {
            return;
        }

        const label = button.textContent;
        const status = document.querySelector('[data-copy-status]');
        button.dataset.copied = '';
        button.textContent = button.dataset.copiedLabel;
        if (status) {
            status.textContent = button.dataset.copiedLabel;
        }
        setTimeout(() => {
            delete button.dataset.copied;
            button.textContent = label;
            if (status) {
                status.textContent = '';
            }
        }, CONFIRMATION_MS);
    });
}
