# #126 invoice-prefill — outcome (2027-01-01)

## Delivered

The invoice form of a deal (`/admin/rechnungen/neu?deal=<id>`) takes company, street, postcode, town and e-mail from the deal's newest confirmed offer. Each field stands on its own: where the venue left one empty, the value of the Location stays, as before. Package and price always come from the deal (D-085), and the remark is not copied. An open task «Rechnung stellen» shows an admin the link «Rechnung erstellen» to that form, in the task list, on the Aufgaben card of the deal and of the Location, and in the dashboard widgets «Meine Aufgaben» and «Überfällig». A Mitarbeiter sees the task without the link, and the address stays 403 for them.

## Interfaces

- `Crm\ReadModel\InvoicePrefillQuery::deal()`: still one statement, now with the newest confirmed offer joined. `company()` reads no offer.
- `Crm\ReadModel\InvoicePrefillFacts`: five new properties at the end, `offerCompany`, `offerStreet`, `offerPostcode`, `offerTown`, `offerEmail` (null = not filled in).
- `Crm\ReadModel\TaskRow`: new last property `?TaskKind $kind` and the method `asksForInvoice()` (open and of kind `invoice`). `TaskListQuery` reads `t.kind`; no new statement.
- Partial `templates/admin/crm/task/_invoice_link.html.twig`, parameter `task` (TaskRow).
- No migration, route, configuration, translation key, style or script. `Billing` is unchanged.

## How to use it

- Another source for a field of the invoice: `Crm\Extension\InvoiceCustomerDirectory::prefill()`; the order of the `??` is the order of the sources.
- A link for another kind of task (#127): `TaskRow::asksForInvoice()` decides, the partial prints.

## Decisions

- **The link stands wherever such a task can be ticked off.** Not in «Heute an deinen Deals» (its row leads to the deal) and not on the CRM card of an Eintrag (read-only). Undo: one include per place.
- **Only while the task is open.** A done task means the invoice exists; the deal keeps its own action. Undo: `TaskRow::asksForInvoice()`.
- **Only the kind `invoice`.** The price of a `renewal_invoice` is in its task, not on the deal, so the form could show a wrong price.
- **A confirmed offer that was replaced later still counts,** and an open newer one does not hide it (S39: «the newest confirmed offer»). Undo: the `WHERE` in `InvoicePrefillQuery::OFFER`.
- **No demo row with a confirmed offer,** because #124 edits the demo offer in the same wave.

## Deviations

- The join on the offers is a constant of its own (`OFFER`) next to `VENUE`, not inline in `deal()`.
- `InvoiceTaskLinkTest` checks the four tasks without a link one by one (a data provider), not on one page.

## Carried forward

- #127: the link on a `renewal_invoice` task, once it is decided how the price of the next term reaches the form.
- #124: if it lands after this cycle, the bullet «Not dead code» in `.claude/rules/module-crm.md` needs its text.
- Saving the invoice does not complete the task (S39: «Nothing completes the task by itself»).

## Verification

- `make cs-fix`; the four parts of `make lint` (`cs-check`, `phpstan`, `lint-translations`, `admin-lint`), run side by side: pass.
- `make test-parallel` with a filter on `InvoiceCustomerDirectoryTest`, `InvoiceTaskLinkTest` and `test_a_confirmed_offer_fills_in_the_customer`: 38 tests, pass.
- **Not run locally, left to the CI of the pull request:** `DealRecordTest`, `CompanyRecordTest`, `DashboardTest`, `TaskListTest`, `RecordTasksTest`, `TaskWidgetsTest`, `SalesWidgetsTest`, `TaskListQueryTest`, the rest of `InvoiceFormTest`, `DealInvoicesPanelTest`, `InvoicesAreAdminOnlyTest`, `ModuleBoundariesProbeTest`, `AdminAssetBudgetTest`, and the rest of the suite.
- Headless Chrome on port 8002, after winning the demo deal with the dialog and giving its offer four answers by SQL: task list, deal, Location and dashboard at 1280, 1440 and 390 px. Admin: the link is there. Mitarbeiter: no link to an invoice on any of them, and 403 on the form. Nothing scrolls sideways. The link is reached by Tab with a visible outline. The form holds the four answers, the contact's e-mail (the demo Location has none), «Paket Premium» and 10'500.
- `make validate-html URL=/admin/crm/aufgaben ADMIN=1`: no errors. `make lighthouse` on the same page: accessibility 100.
- Pending for a human: nothing.
