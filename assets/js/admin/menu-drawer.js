// The back office's menu below 808 px is a popover: the browser opens and closes it, also without this file.
// This adds what the browser leaves out. /konto has no such menu, so there it does nothing.
const drawer = document.getElementById('shell-menu');

if (drawer) {
    // A page that comes back from the browser's back cache would still show the menu.
    drawer.addEventListener('click', (event) => {
        if (event.target.closest('a')) {
            drawer.hidePopover();
        }
    });

    // An open popover is no longer part of the layout: as the column of a wide screen it would collapse.
    matchMedia('(width >= 808px)').addEventListener('change', () => drawer.hidePopover());

    // A click beside the menu leaves the focus on the page.
    drawer.addEventListener('toggle', (event) => {
        if (event.newState === 'closed' && document.activeElement.matches('body, #main')) {
            document.querySelector('.topbar__menu').focus({ preventScroll: true });
        }
    });
}
