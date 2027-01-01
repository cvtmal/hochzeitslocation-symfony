# #118 admin-notifications — outcome (2027-01-01)

## Delivered
The back office can tell one user something. A caller dispatches `NotifyUser`; the user sees a count on the bell in the top bar of every `/admin` page, opens it, and finds their unread notifications, newest first. Choosing one marks it read and opens its path; «Alle gelesen» marks the rest. Nothing notifies for a real event yet: #124 is the first caller.

## Interfaces
- Table `admin_notifications` (`Version20270101124648`): `id`, `user_id` (CASCADE), `text` (200), `path` (255), `read_at`, `created_at`, `updated_at`. CHECKs `chk_admin_notifications_text` (not blank) and `chk_admin_notifications_path` (`/admin` or below). Index `idx_admin_notifications_user_id`.
- Commands in `App\Admin\Command`: `NotifyUser(userId, text, path)`, `MarkNotificationRead(id, userId)`, `MarkAllNotificationsRead(userId)`. None is audited.
- `Admin\Exception\NotificationNotFound`; read model `Admin\ReadModel\UnreadNotificationsQuery::forUser()`.
- `GET /admin/api/notifications` (`admin_api_notifications`): `{"notifications": [{"text", "path", "readUrl"}]}`. `POST …/{id}/read` (`admin_api_notification_read`) and `POST …/read-all` (`admin_api_notifications_read_all`): 204, CSRF `admin_api`. Another user's id answers 404.
- `templates/admin/layout/_notifications.html.twig`, `assets/js/admin/notifications.js`, `assets/styles/admin/_notifications.scss`; styleguide section `notifications`.

## How to use it
`$commandBus->dispatch(new NotifyUser($userId, 'Schloss Seeblick hat das Angebot bestätigt.', $path))`. The caller writes the German text and keeps it within 200 characters (a longer one is refused by the database). Inside another handler it commits with its cause. Nothing else is needed for the bell.

## Decisions
- `updated_at` although S40 does not list it: the rule of `database.md`.
- The bell is always there, also with nothing unread; no time is shown; no polling.
- An entry leaves the list when the server has answered 204, not at the click, so a refused POST after a Cmd-click hides nothing. Undo: move two lines in `notifications.js`.
- One line for every failed read, a lost session included: «Lade die Seite neu».
- A middle click opens the page and does not mark the entry read. Undo: one `auxclick` listener.
- The bell is passed to `_topbar` by `admin/base` only, because `/konto` shares the top bar and the scripts.

## Deviations
- `Notification` has six getters that only PHPStan asks for (`property.onlyWritten`); the plan allowed this.
- The script does not check the content type: an HTML answer fails to parse as JSON and shows the same line (tested).
- The browser extension could not reach this machine's localhost, so the page checks ran in a local headless Chrome.

## Carried forward
- At 390 px the bell stands below the stacked menu until the drawer of #123.
- An existing dev database has no seeded notifications: `make db-fresh && make seed`.

## Verification
- `make lint` green. `make admin-test`: 563 passed. `AdminNotificationHandlersTest`, `AdminNotificationsTest`, `AdminNotificationBellTest` green. Migration up, down, up; `doctrine:schema:validate` in sync.
- `make validate-html` for `/admin` and `/admin/_styleguide`: no errors. Lighthouse `/admin`: Accessibility 100.
- Headless Chrome. `/admin` at 1280 px as admin: count 2; by keyboard alone Tab to the bell, Enter opens, Esc closes with the focus back on the bell, Tab and Enter follow an entry and the count falls; Cmd-click lowers it too. At 1440 px the panel opens under the bell, inside the width. A deal's page at 390 px: bell and panel inside the width, no sideways scroll; «Alle gelesen» left none on the next page. Mitarbeiter: no count, the empty line. `/konto/profil`: no bell. No console error.
- Rework after the review (F-M1): `.dropdown__item` now has `&[hidden] { display: none; }`, because its `display: flex` kept «Alle gelesen» visible with nothing unread. Headless Chrome on `/admin` as admin, at 1440 and 390 px. Nothing unread: the panel shows only «Keine neuen Benachrichtigungen.», the button computes to `display: none`, the panel is 46 px high (80 px before). One unread: count 1, the entry and «Alle gelesen» (34 px high). A click on it at 1440 px closes the panel and clears the count; opened again, the panel is the empty one. No console error. `make lint` green.
- Left to the pull request's CI: `AdminSchemaConstraintsTest`, `ComponentStyleguideTest`, `AdminAssetBudgetTest`, `AdminRoutesAreProtectedTest`, `DashboardTest` and the other statement pins, `SchemaInSyncTest`, `PublicPagesLoadNoAdminAssetsTest`, `FinancePageTest`. No pin and no budget was raised.
- Pending for a human: a real phone.
