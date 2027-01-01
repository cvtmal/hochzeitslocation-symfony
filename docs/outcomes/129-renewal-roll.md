# #129 renewal-roll — outcome (2027-01-01)

## Delivered

A back-office user records a venue's cancellation with «Kündigung erfassen» on «Verlängerungen»: the row then shows «Gekündigt am …», the admin's open task «Rechnung für Verlängerung» and the open reminder are completed, and the sales person gets «Paket zurückstufen» for the day the term ends. Every other contract moves on by its length in the night its term ends, as often as it takes for the end to be after today. A rolled contract comes back on the list and gets a new reminder 60 days before the new end. «Verlängern» (a new deal) is gone.

## Interfaces

- Route `admin_crm_deals_cancel` (POST `/admin/crm/deals/{id}/kuendigung`, `ROLE_EDITOR`); `?kuendigung=<id>` on `admin_crm_deals_renewals` opens the dialog. Gone: `admin_crm_deals_renew`
- Commands `RecordContractCancellation`, `RollContract` (its handler answers whether the term moved)
- Console `app:crm:roll-contracts [--dry-run]`; step `crm-roll-contracts` in `bin/cron-daily`, after `crm-renewal-tasks`
- `RenewalsQuery::toRoll()`, `RenewalListRow::$cancelledAt`, `TaskRepository::openDowngradeOf()`, `Task::endRenewal()`, `DealNotRenewable::cancelled()`, `RenewalFactory::cancelled()`
- `Crm\EndingContract::endOf()`: the guard of the notice and the cancellation
- `Crm\CarriedPackage`: see below
- Removed: `RenewDeal` with handler, controller, dialog, keys and tests, `ContractPeriod::after()`, `DealRecord::$renewable`. `crm_deals.renewed_from_id` and its values stay, without a writer
- No migration, package, config or env variable. Runbook: `docs/operations.md` § Contracts that roll (#129)

## How to use it (#130)

- **«The Eintrag still carries the deal's package» (D-089)** stands in one place, `src/Crm/CarriedPackage.php`: `CarriedPackage::SQL` is a condition for a query on `crm_deals d`, `CarriedPackage::of($deal)` the same for a handler. The roll uses both. To make the list and the notice follow it, add the first to `RenewalsQuery::WHERE` (this also changes the widget and the reminders) and the second to `EndingContract::endOf()`. Neither follows it today
- **A term** is written through `ContractTermWriter` only; it carries a cancellation along to a corrected end

## The texts

- Button and dialog: «Kündigung erfassen»; «{location} hat auf den {date} gekündigt. Der Vertrag verlängert sich dann nicht, und die Aufgabe «Paket zurückstufen» wird auf diesen Tag erfasst. Das lässt sich nicht rückgängig machen.»
- Saved: «Die Kündigung ist erfasst. «Paket zurückstufen» steht bei den Aufgaben.»
- Refused: «Dieser Vertrag steht nicht mehr in der Liste, oder seine Laufzeit wurde geändert. Die Kündigung wurde nicht erfasst.»
- Notice refused: «Dieser Vertrag steht nicht mehr in der Liste oder ist gekündigt. Der Hinweis wurde nicht gesendet.»

## Decisions

- The reminder stays unique per deal; the roll takes `is_renewal` off the done one (D-087), so no migration
- A cancellation is accepted only for a contract on the list (60 days), like the notice. Undo: drop the window check for it in `EndingContract`
- A granted package of the same name counts as carried, because S41 compares the package only
- «Gekündigt am …» stands in the column «Kündbar bis», so the table keeps its columns
- `DealNotRenewable` stays: the notice and the cancellation throw it

## Deviations

- New class `.crm-list__actions`: the two actions of a row stand under each other, side by side they were cut off at 1280 px
- New test trait `tests/Integration/Crm/BuildsContracts.php`, shared by the two tests of the roll

## Carried forward

- The list, the widget, the reminder and the notice still include a contract whose Eintrag has another package, which will not roll: #130 (D-089)
- A cancellation follows a corrected end only while the deal is won; a deal made by «Verlängern» and then lost keeps its old contract from rolling: #130 decides
- Minor review finding, not scheduled: the runbook says of `renewed by a later deal` that the later deal is the contract; where that deal was lost or is still open, there is none, so look at the deal ids the count prints
- At 390 px the day of the cancellation and the buttons are right of the first view; the table scrolls in its frame (since #127): not scheduled

## Verification

- `make lint` (its four parts), ShellCheck and `dash -n` on `bin/cron-daily` and `tests/Deploy/*.sh`, `make deploy-test`: pass
- Written here and run in parallel mode: `RollContractTest`, `RollContractsCommandTest` (26 tests), and the tests of the cancellation and the list. The whole suite is left to the CI of the pull request
- List and dialog as Mitarbeiter at 390, 1280 and 1440 px in headless Chrome: no sideways scroll of the page, no «CHF», no script error; Enter opens the dialog, Tab walks it, Escape closes it. `make validate-html` without errors. Lighthouse on the list: accessibility 100, best practices 100, performance 69, then 94 and 100
- By hand on the seeded data: the runbook's count said `rolls` 1, as `--dry-run` did; the contract rolled from 01.12.2025–02.12.2026 to 02.12.2026–02.12.2027, a second run rolled 0; its page has valid HTML, the new term, no «Verlängern», and still the delete dialog and the link «Rechnung erstellen» (both read in the HTML, not clicked). With a cancellation written by SQL and the end on today the count said `cancelled` and nothing rolled
- Pending: the count on production, read by the CTO before the deploy
