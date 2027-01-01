# #128 deal-board — outcome (2027-01-01)

## Delivered

The deal board fits a 1280 px window: three open columns that grow and two narrow closed ones, all five phases in view, so a card is dragged to «Gewonnen» or «Verloren» without scrolling. A card leads with the Location, then package, value, the earliest open task with its due day or «Kein nächster Schritt», and the days in its phase; a due day or an expected close in the past is an amber pill. The board opens on «Meine Deals», and a changed filter applies at once, without a button. The hint below the board is gone. The list keeps its filters and its button.

## Interfaces

- `GET /admin/crm/deals`: without `owner` the viewer's deals, `owner=` all, `owner=none` or an id as before. On `?ansicht=liste` a missing and an empty `owner` both mean all. The switch between the views always sends `owner`, so "all" stays "all".
- `Crm\ReadModel\DealBoardCard`: no `name`; new `closeOverdue`, `taskTitle`, `taskDueOn`, `taskOverdue`, `daysInStage`. `DealBoardQuery` takes the clock.
- Island props per card: no `name`; new `closeOverdue`, `task` (`{title, dueOn, overdue}` or null), `since` (a finished text). Labels: `noTask`, `taskDue`, `taskOverdue`, `closeOverdue`, `sinceToday`.
- `DealFilterType`: option `viewer` (an admin user id or null), whose option reads «Meine Deals».
- Catalogue `deal.board`: `mine`, `no_task`, `task_due`, `task_overdue`, `close_overdue`, `in_stage` added; `hint`, `filter` removed.
- `UiKanbanCard.vue` has no `meta` any more. The Twig twin keeps it.
- No migration, route, package or statement.

## How to use it

- A link to the board with every deal is `path('admin_crm_deals', {owner: ''})`; the bare route is the viewer's.
- Something new on a card: `DealBoardQuery::CARDS` → `DealBoardCard` → `DealBoardProps::card()` → `admin-ui/src/crm/DealCard.vue`.

## Decisions

- **D1** Closed cards show no next step, no days and no mark. Undo: the `v-if="isOpen"` in `DealCard.vue`.
- **D2** The deal's own name is not on the card; the texts of a move name the Location. Undo: select `d.name` again and pass it through.
- **D3** The hint is removed, not moved above the board.
- **D4** A past expected close is marked on open cards only.
- **D5** «Weiter →» stays; it is the shortest keyboard way.
- **D6** The list keeps its button.
- **P1** «In dieser Phase seit 12 Tagen» instead of «seit 12 Tagen», which reads as if it meant the task above it. Undo: one catalogue line.
- **P2** A past close is a pill «Abschluss überfällig» above the foot; its date stays in the foot, where both do not fit.
- **P3** After a move the island sets the days to «seit heute»; a failed move leaves them.
- **P4** `meta` and the read model's `name` are deleted, because nothing reads them.
- **P5** A refused «Deal starten» on the board shows the viewer's deals behind the dialog.

## Deviations

None from the plan.

## Carried forward

- Known limits, not scheduled: on Windows an arrow key on a closed select fires `change` at each step, so the page reloads per step (Alt + arrow opens the select first); after a filter reload the focus starts at the top of the page; a card learns of a task written after the page was loaded only on a reload; at 390 px the board scrolls sideways inside its own area (S42 asks for the fit from 1280 px).

## Verification

- `make lint`: green. `make admin-test`: 603 passed.
- `make test-parallel` with `DealBoardQueryTest`, `DealBoardTest`, `DealListTest`: 35 passed. Afterwards one assertion of `test_a_closed_column_shows_the_twenty_newest` was reshaped for PHPStan and that test passed alone. The board stays at its pin of 6 statements (7 with the user refresh).
- Left to the CI: all other tests, above all `DealStartTest`, `DealCsvExportTest`, `DealRecordTest`, the other Crm and Admin tests, `AdminAssetBudgetTest`.
- Widths, headless Chromium, admin, `?owner=`, 14 seeded cards: no sideways scroll of the page or the board, and nothing sticks out of a card.

  | Window | Board area = content | Open column | Closed column | Right edge of «Verloren» |
  |---|---|---|---|---|
  | 1280 × 800 | 968 px | 208 px | 148 px | 1248 |
  | 1440 × 900 | 1127 px | 261 px | 148 px | 1408 |
  | 1728 × 1000 | 1216 px | 291 px | 148 px | 1497 |
  | 390 × 844 | 358 px, content 944 px | 200 px | 148 px | scrolls inside the board |

- DM-8 at 1280 × 800: mouse drags started in Chromium and dropped through its DevTools drag events. «Gewonnen» opens the win dialog with page and board at scroll 0; a cancel leaves the card, a save moves it. «Verloren» opens the reason dialog, a save moves the card.
- Keyboard: «Weiter →» moves the card and keeps the focus on it; the menu opens both dialogs, Escape closes them and the focus is back on the card.
- Filters: choosing an owner by keyboard reloads the page; a changed month does too; after Back the selects agree with the cards; board "all" → list → board stays "all".
- Mitarbeiter at 1280 px: starts on «Meine Deals»; no sum in a column's head or the page's figure, on both filters.
- Lighthouse (`ADMIN=1`): Accessibility 100, Performance 99. `make validate-html`: no errors.
- Pending for a human: nothing.
