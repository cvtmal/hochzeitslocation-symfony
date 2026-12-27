// The home page's search (from md): big under the hero, slim in the sticky header's row once the page reaches it. This
// only says which (`data-compact` on the search's dock and on the header is the slim state, `is-live` switches the
// motion on); the look is CSS in layout/_header.scss. Without this script both still stick, at their full size.
const dock = document.querySelector('.home-dock');
const header = document.querySelector('.site-header--home');

if (dock && header) {
    // The header's full height, read before it can be slim: the search turns slim when it touches the header.
    const line = header.offsetHeight;
    const update = () => {
        const compact = dock.getBoundingClientRect().top <= line;
        dock.toggleAttribute('data-compact', compact);
        header.toggleAttribute('data-compact', compact);
    };
    update();
    addEventListener('scroll', update, { passive: true });
    addEventListener('resize', update);
    // After the first state, so a page that loads scrolled does not play the motion.
    requestAnimationFrame(() => {
        dock.classList.add('is-live');
        header.classList.add('is-live');
    });
}
