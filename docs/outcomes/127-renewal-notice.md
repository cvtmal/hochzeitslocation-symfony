# #127 renewal-notice — outcome (2027-01-01)

## Delivered

The page «Verlängerungen» lists every won contract that ends within 60 days: end, last day to cancel, and when and to whom the notice went. «Hinweis senden» opens the prepared e-mail with recipient, price, subject and text; the price of the running term is filled in and can be changed. Sending records the notice and gives an admin one task «Rechnung für Verlängerung», due on the last day to cancel (today when that has passed). From the task the invoice form opens with the next term and its price. Sending again updates both. Nothing is sent by itself.

## Interfaces

- Route `admin_crm_deals_renewals` (GET, POST `/admin/crm/deals/verlaengerungen`, `ROLE_EDITOR`, `?deal=<id>` opens a row's dialog). Links: the head of «Deals», the widget «Verlängerungen»
- Table `crm_renewals` (unique `deal_id`, `contract_end_on`; notice and cancellation each whole or absent), entity `Renewal` (`recordNotice()`, `cancel()`), `RenewalRepository::of(dealId, end)`, `add()`
- Command `SendRenewalNotice`, its handler returns `EmailStatus`; `Crm\RenewalNoticeForm`
- `RenewalsQuery::all()`, `RenewalNoticeDraftQuery::forDeal()`, `RenewalWindow::cancelUntil()`
- `ContractPeriod::next(?start, end)`, `ContractPeriod::lengthInMonths(?start, end)`
- `EmailTemplateCode::RenewalNotice`, `MergeFields::RENEWAL_TOKENS`, `renewalAtSending()`
- `TaskRepository::openRenewalInvoiceOf()`, `Task::rename()`, `TaskRow::asksForInvoice()` also for `renewal_invoice`; `InvoicePrefillQuery::deal()` gives a renewal's price and term
- Migration `Version20270101150313`. No package, config or env variable

## How to use it (#129)

- **Roll:** take the next term from `ContractPeriod::next()` and write it through `ContractTermWriter`; the new start must be the old end. Leave `contract_end_on` of the `crm_renewals` rows as it is: `InvoicePrefillQuery` sees from the start that the term has rolled.
- **Price of a term:** the next price of the newest row for an earlier end, else the deal's price (D-086). The roll never changes the deal's price.
- **Cancellation:** `RenewalRepository::of()`, or a new row without a notice, then `Renewal::cancel()`, which has no caller yet. `SendRenewalNoticeHandler` must then refuse a cancelled term, and the list must show it.

## The texts (G29)

Both are the template «Hinweis zur Verlängerung», which an admin edits under «E-Mail-Vorlagen».

Subject: `Verlängerung Ihres Eintrags {venue.name}`

```
Guten Tag {contact.first_name}

Die Laufzeit Ihres Eintrags {venue.name} endet am {contract.end}. Ohne Ihre Kündigung verlängert sie sich:

- Neue Laufzeit: {contract.next_term}
- Preis: {contract.price} zzgl. MwSt.
- Kündbar bis: {contract.cancel_until}

Möchten Sie alles so weiterführen, müssen Sie nichts tun. Möchten Sie kündigen oder haben Sie Fragen? Antworten Sie einfach auf diese E-Mail.

Freundliche Grüsse
```

`{contract.next_term}` is the catalogue line `renewal.next_term`: «12 Monate, vom 15.02.2027 bis 15.02.2028».

## Decisions

- Sending again fills in the price of the last notice of the same term, not the deal's (D-086 as amended by the CTO)
- A task is written when none is open and this term has no notice yet, so a row that #129 writes for a cancellation alone does not swallow it
- While the renewal task is open, «Rechnung erstellen» on the deal page gives the renewal's figures too. Undo: drop the lateral `renewal` in `InvoicePrefillQuery`
- A notice whose end lies after the deal's (a term shortened after the notice) does not count: the form shows the deal's own price and term, and the admin corrects it
- No query for the owner before the deploy: the migration checks the template's name itself (D-084)

## Deviations

- `DealNotRenewable` existed and got one more constructor. The price field is `ChfTextType`, labelled «Preis der neuen Laufzeit ohne MWST», as in the other deal forms

## Carried forward

- «Kündigung erfassen», the roll, the task `downgrade`, the removal of «Verlängern» with `ContractPeriod::after()`: #129
- On a phone the table scrolls inside its frame, so the button «Hinweis senden» is to the right of the first view, as on the other lists of the back office. Not scheduled
- Minor review findings, not scheduled: at 1280 px the fifth item wraps the head of «Deals» into two rows (86 px, not 36; the board of #128 still shows all five phases); a term corrected after the notice leaves the open task on its old due day until the notice is sent again; «Verlängern» after a notice leaves the task open (goes with #129); no single-column index on `deal_id`; untested: a second notice after a corrected end, a row without a notice (#129 relies on it), an unknown deal or contact, `email_sent` on the Location

## Verification

- `make lint` green in its four parts. Green locally: SendRenewalNoticeTest, ContractPeriodTest, RenewalsPageTest, RenewalNoticeDeliveryFailureTest, CrmSchemaMigrationTest, RenewalListQueryTest, RenewalNoticeDraftQueryTest, RenewalWindowTest, MergeFieldsTest, SchemaInSyncTest, EmailTemplatesScreenTest, DealDeleteRulesTest, InvoiceCustomerDirectoryTest, InvoiceTaskLinkTest. The rest is the CI's
- Headless Chrome after `make seed`, as admin and as Mitarbeiter, at 1280, 1440 and 390 px: the list (with and without a recipient, deadline passed), the dialog, its refusal (422, dialog open, text kept, focus on the first wrong field), the template page (admins only, 403 for a Mitarbeiter), board and list of «Deals» with five items in the head (it wraps at 390 and at 1280 px), the dashboard. No page scrolls sideways, no script error
- By keyboard: Enter opens the dialog with the focus on the first field, Tab reaches every field and button, Escape closes it
- Sent as Mitarbeiter with CHF 19'000, then 19'500, for a term of 31.08.2026 to 28.02.2027: both mails name their price and «6 Monate, vom 28.02.2027 bis 28.08.2027», one task with the newer price, no invoice link for the Mitarbeiter; as admin the task's link opens the form with 19'500 and that term
- `make validate-html`: no errors on the list and with the dialog open. `make lighthouse` on the list: accessibility 100, best practices 100, performance 100
- Pending for a human: nothing
