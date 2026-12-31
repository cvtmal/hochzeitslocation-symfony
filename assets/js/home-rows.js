// The home page's venue rows and its rows of tiles (kinds, settings, regions; from lg): the two arrows in a row's head page it by one row's width. This marks a row that
// has more cards than fit (`data-scrollable`, which shows the arrows; the look is CSS in search/_home.scss) and switches
// off the arrow that leads nowhere. Without this script the rows still scroll and swipe. No imports, no globals.
document.querySelectorAll('.home-row, .home-tiles').forEach((row) => {
    const list = row.querySelector('.home-row__list');
    const prev = row.querySelector('[data-row-prev]');
    const next = row.querySelector('[data-row-next]');
    if (!list || !prev || !next) {
        return;
    }

    let frame = 0;
    const update = () => {
        frame = 0;
        const { scrollLeft, clientWidth, scrollWidth } = list;
        const focused = document.activeElement;
        row.toggleAttribute('data-scrollable', scrollWidth > clientWidth + 1);
        prev.disabled = scrollLeft < 1;
        next.disabled = scrollLeft + clientWidth >= scrollWidth - 1;
        // A button that is switched off drops the keyboard focus to the page: the other arrow takes it.
        if (focused === next && next.disabled) {
            prev.focus({ preventScroll: true });
        } else if (focused === prev && prev.disabled) {
            next.focus({ preventScroll: true });
        }
    };
    const queue = () => {
        frame ||= requestAnimationFrame(update);
    };

    // The list's own CSS decides whether the move is smooth (prefers-reduced-motion).
    prev.addEventListener('click', () => list.scrollBy({ left: -list.clientWidth }));
    next.addEventListener('click', () => list.scrollBy({ left: list.clientWidth }));
    list.addEventListener('scroll', queue, { passive: true });
    new ResizeObserver(queue).observe(list);
    update();
});
