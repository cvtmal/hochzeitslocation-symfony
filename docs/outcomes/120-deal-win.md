# #120 deal-win — outcome (2027-01-01)

## Delivered

«Gewonnen», on the board or on the deal page, opens one dialog that asks for the package and the price, prefilled from the deal. Saving it writes both, moves the deal to `won` from any phase, and gives an admin one task «Rechnung stellen» on the deal, due the same day. The Eintrag stays as it is. A deal can leave `won` again; its task stays, and winning it again adds no second one. The board no longer asks about applying a package.

## Interfaces

- Command `WinDeal(dealId, Package, amountRappen, expected, actingUserId)`: the only way to `won`. An already won deal is a no-op; another `expected` is `StaleProperty`; a free package is `PackageNotForSale`; no active admin is `NoTaskAssignee`.
- `MoveDealStage` refuses `won` with `DealNeedsWinning`: a 422 on `stage` in the API, a flash on the deal page's form.
- Route `admin_api_crm_deal_win`: `POST /admin/api/crm/deals/{id}/win` with `{package, amount, expected}`, answers `{stage, closedOn, package: {code, label}, amountRappen}`. For a deal that was already won these are the stored values.
- `admin_crm_deals_show` takes `GET` and `POST`. A refused form is a 422 with the dialog open, everything else a 303 with a flash.
- The answer of `DealStageController` is `{stage, closedOn}`; `packageOffer` and `App\Crm\PackageOfferProps` are gone.
- Table `crm_tasks`: column `kind` (`TaskKind`: `invoice`, `renewal_invoice`, `downgrade`; NULL for a task made by hand), `chk_crm_tasks_kind`, and the partial unique indexes `uk_crm_tasks_invoice` (one invoice task per deal, ever) and `uk_crm_tasks_open_kind` (one open task per deal and kind). Migration `Version20270101133700`.
- `TaskRepository::invoiceOf(string $dealId): ?Task`.
- `DealBoardIsland.vue`: prop `packages`, `winUrl` on a card, labels `win*`. Template `admin/crm/deal/_win_dialog.html.twig` (`form`, the view of `DealWinType`).
- `assets/js/admin/dialog-open.js`: a dialog that reopens after a refusal now has the focus on its first refused field. This holds for «Deal starten» (#117) too.
- No package, no config, no environment variable.

## How to use it

- **#124 (win by the customer's confirmation):** dispatch `WinDeal` without an acting user. For that, make `$actingUserId` nullable in `WinDeal` and in `DealStageMove`, whose `getReference()` needs an id today. The handler keeps no state and sends nothing, so it may run inside another handler's transaction.
- **#125 (activation):** removes «Paket anwenden» on the deal page, `DealPackageController` with its `return_to`, and the `deal.package.*` texts.
- **#126 (invoice from the task):** find the task with `TaskRepository::invoiceOf()`, or by `kind = 'invoice'`.
- **#127 and #129 (renewal, downgrade):** the two other kinds exist already. Trap: `ReopenTask` on a done task whose kind has another open one on the deal violates `uk_crm_tasks_open_kind`.
- **#128 (board):** the win dialog is the third `UiModal` of `DealBoardIsland.vue`. Drop, «Weiter →» and the menu all reach it through `move()`.

## Decisions

- The card moves only when the server has answered, so a cancel has nothing to put back. Undo: `confirmWin()`.
- The task goes to the oldest active admin and never to the deal's owner, who is sales. Undo: `WinDealHandler`.
- Package and price are required; neither has a fallback.
- A POST to the deal page without the win form's fields is a flash and a 303, not a 422.
- The board's cancel button does nothing while the request runs.
- The focus after a refusal was changed in the shared script, not for this dialog alone. Undo: the last statement of `dialog-open.js`.

## Deviations

- `WinDeal::auditSummary()` writes the literal `'won'`, because phpat forbids a command to use an entity.
- The page checks ran in headless Chromium on this machine.

## Carried forward

- Accepted gap of S36, until #125: «Paket anwenden» after a win still writes its own task, on the Location, so an admin can see two.
- The two dialogs differ in details of their kits: the deal page shows «CHF» in front of the price and a bordered «Abbrechen», the board neither. #128, if wanted.
- After a drop that is cancelled, the focus is on the page's main area; after the keyboard ways it returns to the button. Not scheduled.

## Verification

- `make lint` and `make admin-test` (572): green, both after the last code change.
- Green when they were last run, before the change to `dialog-open.js`: `WinDealTest` (12), `DealWinApiTest` (11), `DealRecordTest` (26, with the page's 8 statements), `CrmFormsCsrfTest`.
- Left to the CI, changed here and not run locally: `DealBoardTest`, `DealStageApiTest`, `DealCommandsTest`, `CompanyStageSyncTest`, `CrmSchemaMigrationTest`, `CrmVocabularyChecksTest`, `CrmContactsSwitchMigrationTest`. Also `SchemaInSyncTest`, `ApplyDealPackageTest`, `DealStartTest`, `AdminAssetBudgetTest` (`dialog-open.js` grew) and the rest of the suite.
- The board at 390, 1280 and 1440 px as admin and as Mitarbeiter; the deal page at 390 px as both, at 1280 px as Mitarbeiter and at 1440 px as admin: the dialog opens prefilled, a refusal shows its messages at the fields, nothing scrolls sideways. A win was saved on both pages at 1280 and 390 px, in both roles over the two pages. Drop checked at 1280 and 1440 px.
- On the deal page: won, reopened by a step and won again, one task. Six deals won gave six tasks in the admin's list. No sum on the Mitarbeiter's board.
- Keyboard alone, both dialogs: open, Tab through fields and buttons, Enter saves, Esc closes with the focus back on the button.
- A deal moved by someone else meanwhile: the board closes the dialog and offers the reload link, the deal page says so and shows the present phase.
- `make validate-html` on the board and a deal page: no errors. Lighthouse on the board: accessibility 100, performance 100, best practices 100.
- Pending for a human: nothing.
