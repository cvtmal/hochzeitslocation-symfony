# #117 deal-start — outcome (2027-01-01)

## Delivered

One dialog «Deal starten» with Location, package (Standard or Premium) and price before VAT replaces the two pages of «Deal erfassen». On a Location's overview and its tab «Deals» the Location is fixed; on «Deals» (board and list) it is a search that offers only Locations with an Eintrag. The deal is named «Premium 2027», belongs to the Location's Eintrag, starts at «Neu», and its creator is «Zuständig». A refused form reopens the dialog with its errors; a saved one ends on the deal's page. A Location without an Eintrag has no button but a line that says why, and the handler refuses it too.

## Interfaces

- Routes: `admin_crm_companies_deals` and `admin_crm_deals` take `GET` and `POST`; `admin_crm_deals_redirect_new` (`/admin/crm/deals/neu`) answers 301 to the board without the query; `admin_crm_deals_new` is gone.
- `App\Crm\DealStart`: `form(string $action, ?string $companyId = null)`, `handle(FormInterface, Request, string $ownerId): ?string` (the new deal's id or null), `view(FormInterface): FormView`.
- `CreateDeal(id, companyId, Package, amountRappen, ownerId)`, no nullable argument; `CompanyHasNoVenue` (new exception). Audit fields: name, venue, package, amount, owner.
- `GET /admin/api/crm/companies?eintrag=1`: Locations with an Eintrag only. `CompanyListQuery::quickSearch()` has an optional third argument `venues`.
- `UiCombobox`: its `url` may already have a query.
- `_modal.html.twig`: option `open`. Template `admin/crm/deal/_start_dialog.html.twig` (`form`); `deal/_header` takes `start_form`, `deal/_card` takes `has_venue` in place of `add_href`.
- No migration, no package, no config.

## How to use it

**A dialog that reopens with its errors (#119, #120, #125, #127).**

1. The page that shows the dialog takes the POST itself. On a refusal it renders itself with 422; on success it answers 303.
2. Pass `open: form.vars.submitted` to the embed of `templates/admin/components/_modal.html.twig`. Only a true value prints `data-dialog-open` on the `<dialog>`.
3. `assets/js/admin/dialog-open.js`, loaded on every back-office page, calls `showModal()` on that dialog when the page arrives. Mark one dialog per page at most: only the first is opened.
4. A refusal by the handler goes onto the form as a `FormError` before `createView()`; `src/Crm/DealStart.php` shows the shape. Render `form_errors(form)` in the dialog for errors without a field.
5. The submit button sits in the footer and points to the form with `attributes: {form: '<form id>'}`.

**Another place that starts a deal:** build the form with `DealStart::form()`, include `_start_dialog.html.twig`, and give a button `commandfor="deal-start" command="show-modal"`.

## Decisions

- Package and price are both required, the package without a default, so nobody sells Standard by oversight. Undo: `DealData`, `DealType`.
- A refusal from a Location's overview shows its tab «Deals» with the dialog open, because that page takes the POST.
- A refusal on «Deals» shows the view (board or list) without its filters. Undo: put the query into the form's action in `DealListController`.
- A POST without a usable form also answers 422.
- The buttons keep their short label «Deal»; the dialog is titled «Deal starten».

## Deviations

- None from the settled decisions. The page checks ran in a headless Chromium on this machine, because the connected Chrome could not reach the lane's port.

## Carried forward

- After a refusal on «Deals» the focus is on the page's body until the first Tab, which goes to the field Location inside the dialog: the combobox mounts after `showModal()`. Not scheduled.
- Minor review finding, not scheduled: `PropertyConstraints::dealName()` is public although only its own class calls it since the form lost the name.
- `admin-ui/tests/PinMapIsland.test.js` («zooms between 8 and 19») failed once in the full Vitest run and passed alone; this cycle does not touch it. Not scheduled.

## Verification

- `make cs-fix`, PHPStan, `lint-translations`, `admin-lint`: green. Vitest: 553 of 554 passed in the full run (see above).
- `DealStartTest` and `DealCommandsTest`: 51 tests, 50 green in the parallel run; the one failure was a wrong selector in the test, corrected and green alone.
- Left to the CI, changed here and not run locally: `CompanyRecordTest`, `LookupApiTest`, `DealListQueryTest`. Also left to the CI: `DealBoardTest`, `DealRecordTest`, `LegacyCompanyPathTest`, `CompanyListQueryTest`, `CrmTranslationKeysTest`, `ComponentMarkupFixturesTest`, `ExtensionPointsTest`, `AdminAssetBudgetTest` and the rest of the suite.
- Pages as Mitarbeiter at 1280, 1440 and 390 px: overview, tab «Deals», board, list. The dialog opens with the focus on its first field, closes by Esc and backdrop, nothing overflows; a refusal reopens it with the error and the Location's name; Cancel leaves the list. At 1280 px: a saved deal, a Location without an Eintrag, the old address, a contact dialog, and the board as admin.
- Review: `make lint` and Vitest (554 of 554) green; the dialog looked at again as Mitarbeiter at the three widths, with a refusal, a saved deal, a Location without an Eintrag and the old address.
- `make validate-html` on the board and the tab «Deals»: no errors. Lighthouse (mobile, dev mode) on a Location's overview: accessibility 100, best practices 100, performance 79 (not compared with the state before the cycle).
- After the CI's first run: `AssetBudgetTest` refused 60 bytes too many on the venue page, so the reopening moved out of `assets/js/dialog.js` (again as before the cycle) into `assets/js/admin/dialog-open.js`. `AssetBudgetTest`, `AdminAssetBudgetTest`, `DealStartTest` and the two Vitest files of the dialogs: green. In headless Chrome at 1280 and 390 px, board and overview: a refused form answers 422, the dialog is open as a modal with its errors, and Esc closes it.
- After the merge of #115: the parts of `make lint` green; `DealStartTest`, `DealCommandsTest` and `DealBoardTest` green (80 tests); the same page check again, and a saved deal opens its page in the phase «Neu».
- Pending for a human: nothing.
