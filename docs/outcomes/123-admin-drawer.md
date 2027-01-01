# #123 admin-drawer — outcome (2027-01-01)

## Delivered

Below 808 px, where the back office's menu used to stack above every page (the title of `/admin` began at about 1360 px), the menu is now a drawer at the left edge. A page starts with its top bar and title. A menu button in the top bar opens the drawer; its close button, Escape, a click beside it and choosing an entry close it. Focus moves into it and back. From 808 px the menu is the same column as before. `/konto` is unchanged.

## Interfaces

- `templates/admin/base.html.twig`: the sidebar's wrapper is the native popover `#shell-menu` (`.shell__sidebar[popover]`) with a close button `.shell__close`. It passes the menu button (`.topbar__menu`, `popovertarget="shell-menu"`) as `menu` to `layout/_topbar`, in the same way as `bell`.
- `templates/admin/layout/_topbar.html.twig`: optional `menu` markup before the breadcrumbs.
- `assets/js/admin/menu-drawer.js`, loaded by `components/_scripts`. It closes the drawer on a link and when the window passes 808 px, and returns the focus after a click beside it. Opening, closing and Escape are the browser's work and need no script.
- Icon `menu` in `assets/icons/admin-sprite.svg`; texts `shell.menu` and `shell.menu_close` in the `admin` catalogue.
- No route, service, table or setting.

## How to use it

- A new menu entry appears in the drawer by itself: column and drawer are the same element.
- Two rules in `.claude/rules/module-admin.md` § Shell: never hide the sidebar with `display: none` (the command palette is mounted in it), and never write `aria-expanded` beside `popovertarget`.

## Decisions

- **Native popover instead of the kit's `<dialog>` drawer:** the menu is in the page once and opens without its script. To undo: remove `popover` and the two buttons; the flex wrap then stacks the menu again.
- **The search stays in the drawer** and has no button of its own in the top bar. Cmd/Ctrl+K works at every width.
- **The page behind the open drawer takes no clicks** (`pointer-events: none` on `.shell__content`, in `_layout.scss`): a popover's backdrop lets a tap through, so a tap beside the drawer also pressed what lay under it (review finding F-M1).
- **`autofocus` on the close button** moves the focus in when the drawer opens. It takes no focus when a page loads.

## Deviations

- The cycle's section asks for `aria-expanded` on the button. The attribute is not written, because the HTML checker refuses it beside `popovertarget`. The browser announces the same state: the accessibility tree says `expanded` false when closed and true when open.
- "Markup as before" on wide screens holds for what is shown. The HTML is the same for every width, so it has two more buttons, hidden from 808 px.

## Carried forward

Not scheduled:

- `/konto` still stacks its short menu on a phone (not in R-138).
- Between 808 and about 822 px, with a scrollbar that always takes up width, the menu still stacks.
- Tab goes from the drawer's last entry into the page behind, with the drawer still open.
- The close button scrolls away with a long menu; Escape and a click beside still close it.
- iOS before 18.3 does not close the drawer on a tap beside it; the close button does.

## Verification

- `make cs-fix`, `make lint`, `make admin-test`: green. `ShellTest`, `AdminNotificationBellTest`, `AdminIconSpriteTest` in parallel mode: 14 tests, green.
- Headless Chrome, against measurements taken before the change: every box of the shell is the same on `/admin`, `/admin/crm/deals` and `/admin/locations/35` at 1280 and 1440 px, and on `/konto/profil` at 390 and 1280 px.
- At 390 px on the three admin pages: title within the first 200 px, no sideways scroll, bell inside the width, menu closed on load. On `/admin`: keyboard alone, close button, click beside, choosing an entry, Back, widening the window, Ctrl+K with the drawer open and closed.
- As Mitarbeiter on `/admin` at 390, 1280 and 1440 px: opens, closes, focus, bell panel.
- With `menu-drawer.js` blocked: opens, focus inside, Escape closes, focus back.
- `make validate-html URL=/admin ADMIN=1`: no errors. `make lighthouse URL=/admin ADMIN=1` (mobile): Accessibility 100, Performance 100.
- Left to the pull request's CI: the rest of PHPUnit, `AdminAssetBudgetTest` included.
- Pending for a human: a real phone (open, tap an entry, tap beside), Safari and Firefox.
