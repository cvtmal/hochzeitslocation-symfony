# #113 invoices — outcome (2027-01-01)

**For the owner.** In the back office open «Rechnungen» → «Neue Rechnung», or press «Rechnung erstellen» on a deal or a Location: customer, title and price are filled in. Save, then «Übertragen»: Bexio issues the invoice and gives it its number. Then «Senden». Record payments in Bexio; the site takes them over every night, or at once with «Stand abrufen».

| State | In plain words | What you can do |
|---|---|---|
| Entwurf | Only on our site, Bexio knows nothing of it | change, delete, transfer |
| Übertragung offen | Bexio did not answer, so nobody knows whether the invoice exists there | transfer again; it makes no second invoice |
| Offen | Issued, with a number, not paid. Past its due date also «Überfällig» | send, PDF, refresh, cancel |
| Teilweise bezahlt, Bezahlt | Bexio has a payment | send, PDF, refresh |
| Storniert | Cancelled here and in Bexio, final | PDF, refresh |

**Before a token is stored** you can write, change and delete invoices. A transfer says that billing is not set up, and the invoice stays a draft. Nothing is sent to Bexio.

**Your first real run must settle** what no session could try: the customer and the QR bill without a country, `&` and line breaks in a line, the PDF, the mail, a part payment, cancelling with and without a payment, a private person as customer, and that a refused transfer leaves no draft in Bexio. The eight steps are in `docs/operations.md` § Bexio; do them before the first invoice to a customer.

## Delivered

Admins manage all invoice work in the back office: a list by state, writing and editing with up to 20 lines, transfer with a search for the customer in Bexio, sending, PDF, cancelling, and refreshing one or all open invoices. The deal's page lists its invoices, and a second invoice for a deal shows a notice but is not blocked. A nightly step takes over state and payments. A Mitarbeiter sees no link and gets 403 on every address. An error of Bexio is a message on the page, never a broken page.

## Interfaces

- Routes `admin_billing_invoices*`, 11 in all, under `/admin/rechnungen`: list, `/abrufen`, `/neu?deal=` or `?company=`, and per invoice the page, `/bearbeiten`, `/uebertragen`, `/senden`, `/stornieren`, `/loeschen`, `/abrufen`, `/pdf`.
- Tables `billing_invoices`, `billing_invoice_lines`, `billing_customers` (migration `Version20270101024749`). Amounts are whole Rappen. The ids of Location and deal have no foreign key.
- Commands `SaveInvoice`, `DeleteInvoice`, `PrepareCustomer`, `BeginTransfer`, `CompleteTransfer`, `SendInvoice`, `CancelInvoice`, `RefreshInvoices`. Console: `app:billing:refresh-invoices`, step `billing-refresh` of `bin/cron-daily`.
- The port `BillingSystem` has five more methods: `invoices`, `cancel`, `deleteDraft`, `pdf`, `lastPaymentOn`; its `Invoice` has `paidRappen`.
- `Crm` may depend on `Billing`. `Billing\Extension\CustomerDirectory` is the interface through which `Crm` hands over the customer. `Chf` is now in `Shared\ValueObject`, `ChfTextType` in `Admin\Form`.

## How to use it (for #114)

- **Invoiced:** `total_rappen` (with VAT) or `net_rappen`, by `issued_on`, the date on the invoice. Leave out `draft` and `transferring`.
- **Exclude cancelled invoices by `state`, never by amount:** they keep `open_rappen`, and after a part payment also `paid_rappen` and `last_paid_on`.
- **Paid:** `paid_rappen` is the sum of all payments, `last_paid_on` the day of the latest one. Two part payments in two months therefore both count in the later month; single payments are not stored.
- **Open and overdue:** `InvoiceListQuery::OWED` and `InvoiceListQuery::OVERDUE` are the SQL of the list, for the alias `i`. `open_rappen` can be below zero after an overpayment: show it with `templates/admin/billing/invoice/_amount.html.twig`.
- **Demo data:** `BillingStory` has 12 invoices over the last twelve months in every stored state but `transferring`, six of them paid in six different months. One invoice and one payment are dated today. Factories: `BillingInvoiceFactory` with `withLines()`, `issued()`, `sent()`, `paid()`, `cancelled()`.

## Decisions

- **Our own state «Übertragung offen».** A timeout leaves the outcome unknown; the transfer can then only be repeated, with the same key. Undo: none that is safe.
- **An invoice keeps the deal it was written from**, fixed when it is created. Undo: a field in the form.
- **A cancelled invoice causes no notice on a new one**, because writing a new one is then the normal case. Undo: one condition in `InvoiceEditController`.
- **A transfer overwrites name and address of the customer in Bexio** with those of the invoice; a private person keeps the name. Undo: drop `updateCustomer` in `PrepareCustomerHandler`.
- **The VAT rate is fixed at 8.1 %** and stored on each line. A total in Bexio that differs by more than 5 Rappen stops the transfer. Undo: a field per line, and a tax id per rate.
- **Cancelling is refused once Bexio has a payment**, because Bexio's own rule is unknown. Undo: the check in `CancelInvoiceHandler`.
- **If Bexio does not answer while sending, the form closes** and the typed text is lost, so that no second click sends the mail twice. Undo: show the form again.
- **The invoice's page has no link to its deal or Location**, because `Billing` may not know the CRM's addresses. Undo: a method on `CustomerDirectory`.

## Deviations

- Street, postcode, town and title are required in the form, although the tables accept them empty.
- The demo data has 12 invoices, not about ten: a cancelled one with its replacement, and the two of today.
- The deal's page runs one statement more for an admin and is now at its ceiling of 9.

## Carried forward

- **An invoice deleted in Bexio stays open here**, and the nightly mail names it every time. Nothing in the back office closes it: cancel in Bexio, never delete.
- A customer deleted in Bexio while the invoice is «Übertragung offen» blocks that invoice; there is no way out in the back office.
- After an unknown outcome, a repeat that Bexio refuses at once makes the invoice a draft, although one may exist there. Rare; no test.
- Without JavaScript the choice of a Location on «Neue Rechnung» ends in a 404; the button on the Location works.
- In the customer search nothing marks a private person, and a linked customer is not named on the transfer page.
- The privacy page does not name Bexio, which gets the customer's name, address and e-mail with the first transfer.
- Minor review findings, not scheduled: a double click on «Senden» mails the invoice twice, one on «Speichern» makes two drafts (no plain form of the back office guards against it); an unknown `?company=` is a 404 where the deal's picker asks again (this is the case without JavaScript above); a billing address that cannot be split, such as one ending in «Schweiz», is replaced by the venue's address without a hint (`InvoiceCustomerDirectory::address()`; `module-crm.md` says otherwise); two English sentences of the Bexio adapter can reach the page; two comments are out of date (`FrancsType`, `DealInvoicesPanel`); `module-billing.md` leaves `InMemoryBillingSystem::VAT_FACTOR` out of the steps for a new VAT rate; a changed line text that is an equal number (`1.0` to `1.00`) is not stored; two data sets of `InvoiceTotalsTest` have wrong names; cancel and refresh of an unknown invoice have no test.
- In `dev` the real adapter is wired: with a token stored there, a transfer writes into the real Bexio.

## Verification

- `tests/Unit/Billing`, `tests/Integration/Billing`, `tests/Application/Billing`, `PostalAddressTest`, `InvoiceCustomerDirectoryTest`, `DealRecordTest`, `ShellTest`, `ExtensionPointsTest`, `ModuleBoundariesProbeTest` and `HostingFilesTest`: green, each run after its step, not once more together at the end.
- Migration up, down and up again. `make db-fresh`, then `make seed` twice: the same 12 invoices. ShellCheck and `dash -n` on `bin/cron-daily` and `tests/Deploy/run.sh`: clean.
- `make cs-fix` and `make lint`: green.
- Pages on the lane's stack (headless Chrome at 1440 and 390 px; the browser extension was not connected): list, form, record, transfer, send, cancel dialog, the picker with the keyboard, the deal's page. No sideways scrolling, no script error. An invoice was written from a demo deal, edited and deleted; a transfer without a token showed its message and the invoice stayed a draft. As Mitarbeiter: 403 on the four addresses tried, no trace of invoices on the deal.
- `make validate-html` on nine pages: no error, one warning (the UI kit's card without a title). `make lighthouse` on five: accessibility and best practices 100, performance 98 to 100.
- CI of pull request 84 on `df4e83e2`: all 11 checks green (the whole suite, `lint`, `ops-lint`, `release`). `make lint` was green again in the review.
- Pending for a human: everything against the real Bexio. No session sent a request to it.
