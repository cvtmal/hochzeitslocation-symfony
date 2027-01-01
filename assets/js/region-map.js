// The phone and tablet half of a region page's map (GH-98): a floating button opens the map over the page and goes back
// to the list, which keeps its scroll position. Only the opening is done here: near-me.js draws the map once its box is
// in view. From lg the map stands beside the list and CSS hides the button. Self-contained: no imports, no globals.
(() => {
    const root = document.querySelector('[data-region-map]');
    const button = root?.querySelector('[data-region-map-toggle]');
    if (!button) {
        return;
    }

    // What the open map covers leaves the tab order. The header stays at the top from md and is covered on a phone.
    const covered = [...document.querySelectorAll('.landing-hero, .region-map > .listing__results, .region-map ~ *, .site-footer')];
    const header = document.querySelector('.site-header');
    const phone = window.matchMedia('(max-width: 767.98px)');
    const show = (open) => {
        root.toggleAttribute('data-open', open);
        covered.forEach((part) => {
            part.inert = open;
        });
        if (header) {
            header.inert = open && phone.matches;
        }
    };

    button.hidden = false;
    button.addEventListener('click', () => show(!root.hasAttribute('data-open')));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && root.hasAttribute('data-open')) {
            show(false);
            button.focus();
        }
    });
    // Turned or resized: below md and from md the header differs, from lg there is nothing to open.
    phone.addEventListener('change', () => show(root.hasAttribute('data-open')));
    window.matchMedia('(min-width: 1024px)').addEventListener('change', () => show(false));
})();
