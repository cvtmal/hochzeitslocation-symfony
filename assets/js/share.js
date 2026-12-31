// Teilen (#8, DP-4): the share button opens a popover menu without JS (copy link, WhatsApp, E-Mail).
// With the Web Share API the click shares natively instead; "Link kopieren" needs JS and is shown here.
(() => {
    document.querySelectorAll('[data-share-url]').forEach((button) => {
        const url = button.dataset.shareUrl;
        const title = button.dataset.shareTitle || document.title;
        const menu = document.getElementById(button.getAttribute('popovertarget'));

        if (typeof navigator.share === 'function') {
            button.addEventListener('click', (event) => {
                event.preventDefault();
                navigator.share({title, url}).catch(() => {});
            });
        }

        const copy = menu ? menu.querySelector('[data-share-copy]') : null;
        const status = menu ? menu.querySelector('[data-share-status]') : null;
        if (!copy || !navigator.clipboard) {
            return;
        }
        copy.hidden = false;
        copy.addEventListener('click', () => {
            navigator.clipboard.writeText(url).then(() => {
                if (status) {
                    status.textContent = copy.dataset.copiedLabel || '';
                }
            }, () => {});
        });
    });

    // Date and guests of the card (#92) go into the inquiry form with its button.
    document.querySelectorAll('[data-prefill]').forEach((field) => {
        const target = document.getElementById(field.dataset.prefill);
        if (!target) {
            return;
        }
        field.parentElement.hidden = false;
        document.querySelector('.venue-actions__primary').addEventListener('click', () => {
            target.value = field.value || target.value;
        });
    });
})();
