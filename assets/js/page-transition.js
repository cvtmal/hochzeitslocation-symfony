// A venue's page opens out of its photo and closes back into it: the card's photo and the page's hero share the name
// `venue-photo` (`@view-transition` in _page-transition.scss). A quick-filter chip opens its page with the plain fade.
// Every other navigation skips the transition. Browsers without cross-page transitions just open the page.
// Loaded in the head and render-blocking, so the listener is there for the page's first frame.
// Self-contained: no imports, no globals.
(() => {
    const PHOTO = '.carousel__track, .card__placeholder, .similar-card__picture, .similar-card__placeholder';
    const NAME = 'view-transition-name';
    const hero = () => document.querySelector('.venue-hero .carousel__track');
    // A skipped or cancelled transition rejects; the page opens all the same.
    const quiet = (transition) => {
        transition.ready.catch(() => {});
        transition.finished.catch(() => {});
    };
    const name = (photo, transition) => {
        photo.style.setProperty(NAME, 'venue-photo');
        const clear = () => photo.style.removeProperty(NAME);
        transition.finished.then(clear, clear);
    };

    let card = null;
    let chip = null;
    document.addEventListener('click', ({ target }) => {
        card = target.closest('.card, .similar-card');
        chip = target.closest('.quick-filter');
    });

    window.addEventListener('pageswap', ({ activation, viewTransition }) => {
        if (!viewTransition) {
            return;
        }
        quiet(viewTransition);
        // Closing: the hero keeps its name, and `pagereveal` names the card on the page we go back to.
        if (activation?.navigationType === 'traverse' && hero()) {
            hero().style.removeProperty(NAME);

            return;
        }
        const photo = card?.querySelector(PHOTO);
        if (!photo || activation?.entry?.url !== card.querySelector('.card__link')?.href) {
            if (chip?.href !== activation?.entry?.url) {
                viewTransition.skipTransition();
            }

            return;
        }
        // On a venue's page the hero holds the name; two of them would cancel the transition.
        hero()?.style.setProperty(NAME, 'none');
        name(photo, viewTransition);
    });

    window.addEventListener('pagereveal', ({ viewTransition }) => {
        const activation = window.navigation?.activation;
        if (!viewTransition || activation?.navigationType !== 'traverse' || hero()) {
            return;
        }
        quiet(viewTransition);
        const link = [...document.querySelectorAll('.card__link')].find(({ href }) => href === activation.from?.url);
        const photo = link?.closest('.card, .similar-card')?.querySelector(PHOTO);
        if (photo) {
            name(photo, viewTransition);
        } else {
            viewTransition.skipTransition();
        }
    });
})();
