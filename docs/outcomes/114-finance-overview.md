# #114 finance-overview — outcome (2027-01-01)

**For the owner.** In the back office open «Finanzen», below «Rechnungen». Only admins see it. Nothing has to be set up; until the first invoice is transferred, the invoice figures are zero.

| Figure | What is counted | By which date |
|---|---|---|
| Offen, Überfällig (the two tiles) | what is still owed on all invoices, however old; overdue from the day after the due date | today |
| Fakturiert | the total of every issued invoice; no drafts, no cancelled ones | date on the invoice |
| Bezahlt | what was paid on these invoices | date of the last payment |
| Davon offen, Davon überfällig | what is still owed today on the invoices **written** in that month or year | date on the invoice |
| Gewonnen | the amounts of won deals | day the deal was won |
| Offene Pipeline | the full amounts of all deals neither won nor lost, not weighted by their chance | today |

**Invoices and deals do not match, on purpose.** Invoice figures include VAT, because customers pay it; deal amounts are the price without VAT. The two tiles and every heading of a table or chart say which.

**Two limits.** Two part payments in two months both count in the later month, because only the date of the last payment is stored (known from #113). And payments are as fresh as the last nightly run, or the last «Stand abrufen» under «Rechnungen».

## Delivered

One page with two tiles, a table for this month and this year, a chart and a table of the last twelve months, and a table of the deals by package with a total. All figures come from our own tables; the page never calls Bexio. A Mitarbeiter sees no link and gets 403.

## Interfaces

- Route `admin_crm_finance`, `/admin/finanzen`, GET, `ROLE_ADMIN` on the class (`src/Crm/Controller/FinanceController.php`). Sidebar: `Crm\Extension\FinanceNavigationItem`, priority 240.
- `Billing\ReadModel\InvoiceFiguresQuery`: `months($today)` gives twelve `InvoiceMonth`, oldest first; `outstanding($today)` gives an `Outstanding`. Rappen, with VAT.
- `Crm\ReadModel\DealFiguresQuery::byPackage($today)` gives always three `DealFigures`: Premium, Standard, no package. Rappen, without VAT. `$today` must be a date in Europe/Zurich.
- Template `templates/admin/crm/finance/index.html.twig`, texts under `finance` in the catalogue `crm`. No migration, no command, no new style, no new port method.

## How to use it

- Another figure about invoices goes into `InvoiceFiguresQuery`, about deals into `DealFiguresQuery`.
- Show an invoice amount with `templates/admin/billing/invoice/_amount.html.twig`; `|chf` cannot write an amount below zero.

## Decisions

- **The page lives in `Crm`**, which may read `Billing`; the other way round is not allowed. Undo: an extension point in `Billing`.
- **«Dieser Monat» and «Dieses Jahr» are added up from the twelve month rows**, so that summary and table never disagree. Undo: SQL of their own.
- **An invoice dated in a coming month** counts in the tiles at once, in the tables when that month begins.
- **Both tiles link to the tab «Offen»**, because the list has no filter for overdue invoices; it marks them. Undo: a tab in `InvoiceTab`.
- **No month series for won deals** and **no weighting of the pipeline**: S35 asks for neither.
- **The chart shows only what was invoiced, in whole francs**; the table below it has the exact amounts.
- **«Finanzen» has the same icon as «Statistik»**. Undo: one line in `FinanceNavigationItem`.

## Deviations

- One test more than planned: a fixed 1 June, because in January month and year are the same and the demo data cannot tell them apart.
- The test over the demo data creates eight venues, not one: with fewer, `BillingStory` writes no invoice.

## Carried forward

- `docs/product.md` does not know the page yet (product owner).
- The test over the demo data freezes the page's clock after seeding; it can still fail if the seed itself runs over the last midnight of a month. Not scheduled.

## Verification

- `InvoiceFiguresQueryTest` and `DealFiguresQueryTest` (13 tests): green. They cover both edges of month and year, due today and yesterday, every state, an overpaid invoice, a missing payment date.
- `FinancePageTest` (4 tests): green. Every cell equals a hand count over the demo data, no call to the port, zeros without data, 403 and no link for a Mitarbeiter.
- The four parts of `make lint` (`cs-check`, `phpstan`, `lint-translations`, `admin-lint`), run side by side: green.
- Migrations and `make seed` in the lane, then the page in headless Chrome at 390 and 1440 px beside «Statistik»: no sideways scrolling of the page, the tables scroll in their card, no script error.
- `make lighthouse`: performance, accessibility and best practices 100. `make validate-html`: no error.
- Not run here, left to the CI of the pull request: the rest of the suite, in it `ShellTest` and `ExtensionPointsTest` (their admin lists were changed), the admin route walker, the budgets, and Vitest.
- Pending for a human: nothing.
