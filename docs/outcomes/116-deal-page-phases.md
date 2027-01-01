# #116 deal-page-phases — outcome (2027-01-01)

## Delivered

The deal page has a phase bar above its cards: every open phase is a button, and one click moves the deal there. «Gewonnen» and «Verloren» are two buttons beside the steps. «Verloren» opens a dialog that asks for the reason, which is required. On a won or lost deal the bar says so with the date («Gewonnen am 20.12.2026»), no step is marked, and a click on a step reopens the deal. The phase select, the field «Verlustgrund» and «Phase speichern» are gone, and the deal page shows the lost reason nowhere (the board's card «Verloren: …» and the CSV export still do). The Location's contacts on the deal page have their position, e-mail (`mailto:`) and phone (`tel:`); what a contact does not have is left out.

## Interfaces

- Route unchanged: `POST /admin/crm/deals/{id}/phase` (`admin_crm_deals_stage`), form `deal_stage` with `stage`, `expected`, `lostReason`. Answer: 303 to the deal with a flash, also for a refusal.
- `templates/admin/crm/deal/_phase_bar.html.twig`: `deal` (`DealRecord`), `phases` (`list<DealStageView>`, from the rows), `stage_form`.
- `templates/admin/crm/deal/_lost_dialog.html.twig`: `stage_form`, `lost` (the lost phase's code). Dialog id `deal-lost`, form id `deal-lost-form`. It is left out on a lost deal.
- `templates/admin/crm/_record_layout.html.twig`: new block `record_bar`, full width above the cards; empty on a Location.
- `DealRecordController::show()` passes `phases`; the page still runs 8 statements.
- `DealRecordQuery` fills `email` and `phone` of `CompanyRecordContact`. `DealRecord::$lostReason` is gone.
- `DealStageState` holds `stage` and `closedOn` only.
- `.seg__item` also marks `aria-current="step"`. New styles `.deal-phases*` in `assets/styles/crm/_deals.scss`.
- Catalogue `crm`, under `deal.record`: new `won_on`, `lost_on`, `lost.*`; gone `stage_submit`, `lost_reason`, `lost_reason_help`, `stage_flash.reason`.
- Deleted: `ChangeDealLostReason`, its handler, `Deal::changeLostReason()`.
- No migration, no new route, no env variable, no package.

## How to use it

- #120 changes «Gewonnen» in `_phase_bar.html.twig`: it is the one closed phase that is a submit button. Give it `commandfor` as «Verloren» has, and replace `DealRecordTest::test_a_click_on_gewonnen_wins_the_deal`.
- #119 and #125 add their panels through the extension point `RecordPanel`; `show.html.twig` keeps `admin_record_panels('deal', id)` and the «Aktionen» dropdown as they were.
- Phases come from `crm_deal_stages`: a phase added to or taken from the table changes the bar without a template change (#115).

## Decisions

- **The steps use the kit's `.seg`** with one more selector, not a copy of its look. Undo: an own class.
- **The bar writes its hidden inputs by hand, without ids**, because bar and dialog share one form view and an id may be on the page only once.
- **The dialog keeps the flash for a refusal** (D-077): its one field is required in the browser, so an empty reason reaches the server only from a hand-made request.
- **The row «Abgeschlossen» stays** in the left card although the bar names the same date: the cycle section does not take it away.
- **A wrong lost reason** is corrected by reopening the deal and losing it again. Nothing else changes a reason.

## Deviations

- The plan's step 1.2 (`lost_reason` in the payload of `deal_stage_changed`) and its test are not here: #115 does them in its new service. `MoveDealStageHandler` is untouched.
- The `form_theme` line moved from `show.html.twig` into `_lost_dialog.html.twig`, the only place that renders a row of this form.

## Carried forward

- #115: `lost_reason` in the timeline entry's payload. Until it lands, a reopened deal's old reason is not kept anywhere.
- The reason kept in the entry's payload is shown on no screen; #122 may show it in the timeline's sentence if sales misses it.
- Minor review finding, not scheduled: `module-crm.md` § Stage moves says that no page shows a deal's lost reason; it is true of the deal page only. #115 meets this line in its rebase and can correct it there.

## Verification

- `make cs-check`, `make phpstan`, `make lint-translations`, `make admin-lint` (the four parts of `make lint`): green.
- `make test-parallel ARGS="--filter 'DealRecordTest|DealCommandsTest'"`: 55 tests, green.
- Not run locally, left to the pull request's CI: the rest of PHPUnit, above all `tests/Application/Crm`, `tests/Integration/Crm`, `tests/Application/Billing/DealInvoicesPanelTest` (its `test_a_mitarbeiter_sees_nothing_of_it` is the check of S36 that a Mitarbeiter finds no sum on this page), the byte budgets (`--group budget`) and Vitest.
- `make validate-html … ADMIN=1` for an open, a lost and a won deal: no errors. `make lighthouse … ADMIN=1` on an open deal: accessibility 100, best practices 100.
- Seen in headless Chromium (the lane's Lighthouse container, because the connected Chrome runs on another computer), as admin and as Mitarbeiter, an open, a won and a lost deal at 390, 1280 and 1440 px: no sideways scroll; at 390 px the bar wraps to two or three lines; the Location page has no bar.
- Keyboard only: Tab reaches every step and both buttons with a visible focus; Enter moves the deal; the dialog opens, Escape closes it and the focus is back on «Verloren»; an empty reason is refused by the browser; lost, reopened, won and reopened again.
- Review: `make lint` green; the flow (step, empty reason, lost, won, reopened) repeated in headless Chromium as Mitarbeiter, no sideways scroll at 390, 1280 and 1440 px.
- Pending for a human: nothing.
