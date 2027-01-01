// The bell of the top bar: reads the unread notifications once after load and marks them read. It does not
// poll. /konto loads the same scripts without the bell, so without its root this does nothing.
const root = document.querySelector('[data-notifications]');

if (root) {
    const part = (name) => root.querySelector(`[data-notifications-${name}]`);
    const badge = part('badge');
    const list = part('list');
    const status = part('status');
    const readAll = part('read-all');

    const say = (message) => {
        status.textContent = message;
        status.hidden = false;
    };

    const refresh = () => {
        const count = list.children.length;
        part('count').textContent = count;
        badge.hidden = count === 0;
        readAll.hidden = count === 0;
        say(root.dataset.empty);
        status.hidden = count > 0;
    };

    // True once the server has marked it. keepalive, because a click on an entry also leaves the page.
    const post = (url) => fetch(url, {
        method: 'POST',
        redirect: 'manual',
        keepalive: true,
        headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
    }).then((response) => response.status === 204, () => false);

    const load = async () => {
        try {
            const response = await fetch(root.dataset.url, { redirect: 'manual', headers: { Accept: 'application/json' } });
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            // An HTML answer fails to parse here and ends in the same line.
            const { notifications } = await response.json();
            list.replaceChildren(...notifications.map(({ text, path, readUrl }) => {
                const item = root.querySelector('template').content.firstElementChild.cloneNode(true);
                const link = item.querySelector('a');
                link.textContent = text;
                link.href = path;
                link.dataset.readUrl = readUrl;

                return item;
            }));
            refresh();
        } catch {
            say(root.dataset.error);
        }
    };

    list.addEventListener('click', async (event) => {
        const link = event.target.closest('a');
        if (link && await post(link.dataset.readUrl)) {
            link.parentElement.remove();
            refresh();
        }
    });

    readAll.addEventListener('click', async () => {
        if (await post(root.dataset.readAllUrl)) {
            list.replaceChildren();
            refresh();
            root.querySelector('[popover]').hidePopover();
        } else {
            say(root.dataset.readAllError);
        }
    });

    load();
}
