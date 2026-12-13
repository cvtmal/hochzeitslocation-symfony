// Video (#77, D2): the YouTube or Vimeo iframe waits inert in a <template> until "Video abspielen" is clicked,
// so nothing reaches the video host before the click. The button is hidden without JS; the watch link works everywhere.
// Self-contained: no imports, no globals.
(() => {
    document.querySelectorAll('[data-venue-video]').forEach((video) => {
        const loader = video.querySelector('[data-venue-video-loader]');
        const template = video.querySelector('template[data-venue-video-frame]');
        if (!loader || !template) {
            return;
        }
        loader.hidden = false;
        loader.querySelector('[data-venue-video-load]').addEventListener('click', () => {
            const frame = template.content.firstElementChild.cloneNode(true);
            video.querySelector('[data-venue-video-facade]').replaceWith(frame);
            frame.focus();
        }, {once: true});
    });
})();
