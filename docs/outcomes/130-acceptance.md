# #130 acceptance — outcome (2027-01-01)

## Delivered

The sales flow of #115 to #129 was walked in the browser from the first contact to the cancellation, as Mitarbeiter, admin and venue. Flows A to F and "Done means" 1 to 9 pass. 16 small findings of the comparison between the cycles, one gap in the roll (F-1) and two faults from the walk are fixed. `docs/release-report.md` is new; the third plan's is `docs/release-report-v3.md`.

## Interfaces

- No route, table, migration, setting or package is new
- `DealStage::OFFER`; `ContactRepository::lockRecipient()` (the recipient of a templated mail, for offer and notice); `DealRepository::isRenewed()`; `RenewalListRow::$renews`; `DealNotRenewable::notCarried()`; `EndingContract` refuses a contract whose Eintrag has another package
- `_record_layout.html.twig` has `data-crm-page`, the page's own address; `assets/js/admin/crm-record.js` reads it
- Gone: the key `renewal.flash.no_admin`, the second set of keys for «Deal verloren?»

## How to use it

- Who renews: `CarriedPackage::SQL` (the Eintrag has the package) and the condition for a later contract, both used by `src/Crm/ReadModel/RenewalsQuery.php`; the write side asks `DealRepository::isRenewed()`. Change the two together
- A new templated mail takes its recipient from `ContactRepository::lockRecipient()`
- A dialog on a deal or Location page that comes back with 422 needs nothing of its own: the record script turns every later reload into a GET

## Decisions

- **D-1 (D-089).** A deal that leaves «Gewonnen» loses its open task «Rechnung stellen»; an open «Rechnung für Verlängerung» is completed. Deleted and not completed, because there is at most one invoice task per deal ever, and a deal that is won again needs one. A completed task stays. Undo: the block in `MoveDealStageHandler`
- **F-1 (D-090).** A later won contract on the same Eintrag replaces the earlier one, if the Eintrag carries the package of the later one; before, both would have rolled. Without that part a Standard until December would have stopped a newer Premium of 6 months (F-M1 of the review). Undo: the condition in `RenewalsQuery` and `DealRepository::isRenewed()`
- **A-1, the row stays.** A contract that will not renew keeps its row on «Verlängerungen», with a text and no button; notice, reminder and cancellation refuse it. A row that vanishes would be missed. Undo: filter by `renews`
- **The invisible heart is reported, not fixed:** it is on a public page outside this plan, with its own byte budget

## Deviations

- The plan wanted `location.assign()` in `TimelineComposer.vue` against the form sent twice. `/angebot` takes no GET, so that would have answered 405. The record script writes the page's address into the history entry instead
- Demo data: the contract to renew is Villa Ahornbühl, the ended one Remise Talwiese, because their Einträge carry the package
- The runbook got more than planned: what the `down()` of #119 and #127 also break

## Carried forward

Nothing is scheduled. The full list is `docs/release-report.md` section 8. First in line:

- Public venue page from 1024 px: the heart of «Location merken» is magenta on magenta. `favorites/_merken.scss` colours the icon, `venues/detail/_actions.scss` fills the button; the icon needs `color: inherit` there
- The timeline shows a sent mail's Markdown as typed
- The CMS card's «Rechnung stellen» can go to a Mitarbeiter (D-089)
- `docs/product.md` is out of date (product owner)
- Minor review findings, not scheduled: F-m9 (the scripts and the output of the walk were not kept; the roll and steps 7.8 and 7.9 rest on the prose of the walk's notes). The other eight are fixed

## Verification

- The walk: headless Chromium on a fresh seed, 1280 and 1440 px, the offer page also at 390 px. No script error; the only 4xx were refusals the scripts asked for. All 27 screenshots were looked at: nothing cut, no dialog button out of reach. The bell clicked as Mitarbeiter: the deal opens, the entry is read
- No sum, invoice or invoice status on any screen that was walked as a Mitarbeiter. No handler of sales dispatches a command of administration or the other way round. Nothing of S31 was built
- `make validate-html`: no errors on the deal page, «Verlängerungen», `/admin`, and `/angebot/{token}` open and confirmed. Lighthouse on «Verlängerungen»: performance 99, accessibility 100, best practices 100, SEO 54 (`noindex`)
- The four parts of `make lint`, and Vitest: green
- Run in parallel mode and green: the classes this cycle changed in `tests/Integration/Crm` and `tests/Application/Crm`, and `DashboardTest`
- After the review: `RollContractTest`, `RenewalListQueryTest`, `CreateRenewalTaskTest`, `WinDealTest` in parallel mode (72 tests), Vitest and `make lint`: green
- **Not run locally, the CI decides:** the rest of the suite and the byte budgets, above all `AdminAssetBudgetTest` (`crm-record.js` grew)
- **Not walked:** a transfer to Bexio, only to the in-memory adapter; a cancelled contract past its end (`RollContractTest` has it)
- **Pending for a human:** `/angebot` on a real phone (the owner has the steps); the texts of G29
