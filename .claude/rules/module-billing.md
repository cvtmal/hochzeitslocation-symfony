---
paths:
  - "src/Billing/**"
  - "tests/{Unit,Integration,Application,Support}/Billing/**"
  - "templates/admin/billing/**"
---

### Billing

Our own record of an invoice (`billing_invoices`, `billing_invoice_lines`), the linked customer per Location (`billing_customers`), and a port to the external system that numbers, sends and books the invoice. Screens: «Rechnungen» (`/admin/rechnungen`) and «Einstellungen → Bexio» (`/admin/bexio`, table `billing_settings`). Owner steps: `docs/operations.md` § Bexio.

#### The port

- **Callers type-hint `Port\BillingSystem`**, never an adapter. Only `Adapter\Bexio` may know Bexio (phpat); no Bexio word in `Port`, `ValueObject`, `Exception` or `Console`. References are opaque strings: store them, never parse them.
- **Exceptions:** `BillingNotConfigured` = the owner must act (token or id missing, 401, 403), do not repeat. `BillingRequestRefused` = this request is wrong, do not repeat it unchanged. `BillingUnavailable` = repeat later, but the write may have happened.
- **After `BillingUnavailable`:** `createDraft` may simply be repeated; `issue` and `cancel`: read the invoice first; `createCustomer`: search first; `send`: the mail may be out, so a person decides.
- **`ownReference` makes `createDraft` repeatable:** one fixed key per invoice, saved before the call. A new key makes a second invoice; a known key returns the existing invoice whatever its state, and ignores the new lines.
- **Money is int Rappen.** `InvoiceLine::$unitPriceRappen` is without VAT, and Bexio adds it. All amounts of the port's `Invoice` are with VAT and rounded by Bexio: store and show them as they are.
- **An existing customer over there is never changed** (owner, 2027-01-02): it may be a person's private entry. Name and address of our invoice go on that invoice only (`InvoiceDraft::$recipient`, Bexio's `contact_address_manual`); only a new customer is created from them, with the country Switzerland. «Zahlbar durch» on Bexio's QR bill is always the customer's own address over there, and empty without a country.
- **Issue before `send`.** The in-memory adapter refuses a draft; the Bexio adapter does not check. Whether Bexio refuses to cancel an invoice with a payment is unknown, so `CancelInvoiceHandler` reads first and refuses.
- **A private person** has two name fields in Bexio and we have one: search finds them by the last name.
- **Access and ids are in the one row of `billing_settings`.** No row and an empty setting are valid states. Only `BexioConfig` gives them to the adapter. It reads the row at each use, never in a constructor: `release-check` builds the container before the tables exist.
- **Two ways in:** the OAuth connection («Mit Bexio verbinden») or, without one, the access token `api_token` (60 days). A connection is always used first. An ended one is an error and never falls back to the token, because nobody would notice.
- **Only `BexioTokenRenewal` renews**, over a database connection of its own and under a row lock: handlers call Bexio inside the transaction of `command.bus`, and its rollback would lose a replaced refresh token. So never change `billing_settings` and call Bexio in one transaction: the renewal would wait for its own caller. A test of a renewal commits its row (`BexioTokenRenewalTest`).
- **The way back from Bexio is a public page** (`/bexio/verbunden`), because the `SameSite=Strict` session cookie is missing on a request from another site. It opens `/admin/bexio/verbinden/abschluss` itself. Its address is registered at Bexio. «Verbinden» is a link and no form, because of `form-action 'self'`.
- **The scopes are in `BexioAuthorization::SCOPES`.** A request that needs another one works only after the admin has connected again.
- **Access token, client secret and `api_token` are clear text** on the owner's word (S34): no encryption, masking or warning. The screen shows `api_token` and the client secret in full, and never the two tokens of the connection. None of them ever goes into an audit summary, a log or an exception. A refused CHECK prints the row, so the form must refuse first what the table would.
- **Every screen is `#[IsGranted('ROLE_ADMIN')]`**, and every new `admin_billing_invoices*` route goes into the list of `InvoicesAreAdminOnlyTest`.
- **No `retry_failed` on `bexio.client`:** it knows only `Retry-After`, and Bexio sends `RateLimit-Reset`. `BexioClient` repeats once, after a 429 with a reset of at most 5 seconds.
- **`app:billing:keep-connection`** (step `billing-connection` of `bin/cron-daily`) renews a connection unused for 7 days; Bexio ends one that is unused for a year.
- **Nothing calls the real API or the login server:** no test, CI job or session. `test` wires the in-memory adapter, dev and prod the Bexio one. A new request goes into `BexioRequestsTest` and `tests/Support/Billing/FakeBexio.php`; behaviour both adapters share goes into `BillingSystemTestCase`. A test of the check screen calls `FakeBexio::connect()` before its first request.

#### Invoices

- **`InvoiceStatus` is our stored state, `InvoiceState` the port's.** `draft` → `transferring` → `open`, `partly_paid`, `paid` or `cancelled`. Ask `isEditable()`, `isTransferable()`, `isIssued()`, `isSendable()`. Our row is the truth until the invoice is issued; then state, total, paid and open are what the other system answers, and only net and VAT stay ours.
- **A transfer is three commands, each with its own commit:** `PrepareCustomer`, `BeginTransfer`, `CompleteTransfer`. `transferring` is stored before the first request that may create an invoice and means "outcome unknown": no edit, no delete, no other customer, only the same transfer again. Never turn a `BillingUnavailable` into a draft: that can make a second invoice.
- **`CompleteTransfer` returns a refusal (null = issued) and does not throw it:** `command.bus` rolls back on every exception, and the invoice must become a draft again. So check the result, not only for exceptions.
- **Exclude cancelled invoices by state, never by amount:** they keep `open_rappen`, `paid_rappen` and `last_paid_on`. `InvoiceListQuery::OWED` and `OVERDUE` are the SQL for it (alias `i`). `last_paid_on` is the day of the latest payment only; `paid_rappen` is the sum of all.
- **`InvoiceFiguresQuery` (#114, the page «Finanzen» in `Crm`):** `months()` and `outstanding()`, with VAT, over `open`, `partly_paid` and `paid`. Invoiced, open and overdue count by `issued_on`, payments by `COALESCE(last_paid_on, issued_on)`, because an invoice already paid at its transfer may have no date. Only `open` and `partly_paid` count as open, so an overpaid invoice lowers no open figure.
- **`open_rappen` may be negative** (overpaid), so no CHECK; show it and the rounding with `invoice/_amount.html.twig`, because `|chf` cannot write a negative amount.
- **`InvoiceTotals` computes ours**, rounded to 5 Rappen; a total over there that differs by more than 5 Rappen is refused. A new VAT rate changes `VAT_BASIS_POINTS`, the text `invoice.form.vat_hint` and the tax chosen under «Einstellungen → Bexio».
- **`Billing` names no class, route or table of `Crm`.** `company_id` and `deal_id` have no foreign key: a deleted Location or deal leaves its invoices. The customer comes through `Extension\CustomerDirectory`, which `Crm` implements; the deal page shows our `DealInvoicesPanel`.
- **An invoice comes from the form or from `SaveInvoice::draft()`,** which makes the same command from an `InvoicePrefill` (today, `DAYS_TO_PAY` days, one line) and throws on an incomplete one: ask `isComplete()` first. Its one caller is the draft of an accepted self sign-up (`### Crm`, #131). Nothing transfers or sends an invoice by itself.
- **Errors on a page go through `BillingFailure::message()`**; null means rethrow. Of an exception only `BillingRequestRefused::$detail` is shown; the messages are for the console. `staysDraft: true` only while the invoice is a draft.
- **`app:billing:refresh-invoices`** (step `billing-refresh` of `bin/cron-daily`) asks for open and partly paid invoices only, and sends nothing when there are none. An invoice deleted over there stays open here and fails every night; nothing in the back office closes it.
- **Tests:** put `ScriptedBillingSystem` into the container under the id `InMemoryBillingSystem::class` before the first use; the traits `RunsInvoiceCommands` and `ShowsInvoiceScreens` have drafts and issued invoices. `overdue` uses the database's clock, not the mocked one. Demo invoices have references like `demo-1`, which the Bexio adapter never sends, so in dev a refresh reports them as not found.
