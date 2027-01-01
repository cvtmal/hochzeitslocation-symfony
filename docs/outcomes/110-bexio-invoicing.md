# #110 bexio-invoicing — outcome (2027-01-01)

## Delivered

The site can create and change customers and create, issue, read and e-mail invoices in an external billing system, through one port in the new module `Billing`. Bexio is the first system behind it. Without a token the site runs as before, sends nothing to Bexio, and every call answers "not configured". A console command checks the connection and lists the ids to configure. No screen uses the port yet, and nothing has been tried against the real Bexio.

## Interfaces

`Billing\Port\BillingSystem`, with value objects in `Billing\ValueObject`. Adapters: `Adapter\Bexio\BexioBillingSystem` (dev, prod) and `Adapter\InMemory\InMemoryBillingSystem` (test).

| Port method | Bexio requests, in order |
|---|---|
| `check` | GET `/3.0/users/me`, `/2.0/company_profile`, `/3.0/taxes?scope=active&types=sales_tax`, `/2.0/accounts`, `/3.0/banking/accounts`, `/2.0/payment_type`, `/3.0/currencies`, `/2.0/language` |
| `searchCustomers` | POST `/2.0/contact/search` |
| `createCustomer` | POST `/2.0/contact` |
| `updateCustomer` | GET `/2.0/contact/{id}`, POST `/2.0/contact/{id}` |
| `createDraft` | POST `/2.0/kb_invoice/search?order_by=id_asc`; only without a hit: POST `/2.0/kb_invoice` |
| `invoice` | GET `/2.0/kb_invoice/{id}` |
| `issue` | POST `/2.0/kb_invoice/{id}/issue`, GET `/2.0/kb_invoice/{id}` |
| `send` | POST `/2.0/kb_invoice/{id}/send` |

| Variable (all empty in `.env`) | Needed by |
|---|---|
| `BEXIO_API_TOKEN` | every method |
| `BEXIO_USER_ID`, `BEXIO_LANGUAGE_ID` | `createCustomer`, `createDraft` |
| `BEXIO_BANK_ACCOUNT_ID`, `BEXIO_CURRENCY_ID`, `BEXIO_PAYMENT_TYPE_ID`, `BEXIO_ACCOUNT_ID` (revenue account), `BEXIO_TAX_ID` (sales tax) | `createDraft` |

- Exceptions: `BillingNotConfigured` (the owner must act), `BillingUnavailable` (try later), `BillingRequestRefused` (this request is wrong).
- Console: `app:billing:check`, exit 0 only if all seven ids are set and among their choices.
- Parameter `billing.bexio_base_uri`, scoped client `bexio.client`. No migration.

## How to use it

- **A caller** takes `BillingSystem` in its constructor and stores the references as strings. What to do after each exception stands at the port's methods and in `.claude/rules/module-billing.md`.
- **The owner (G22)** makes the token, fills in the seven ids with the command and renews the token every 60 days: `docs/operations.md` § Bexio.

## Decisions

- **D1** The port has 8 methods: each has a use case, the rest has none. Undo: add a method to the port and both adapters.
- **D2** 401 and 403 count as "not configured": only the owner can fix them. Undo: the `match` in `BexioClient`.
- **D3** Prices go out without VAT and Bexio adds it: the site says "zzgl. MWST". Undo: `mwst_type` and `mwst_is_net` in `createDraft`.
- **D4** `createDraft` looks up our reference first, so it may be repeated after a timeout. Undo: drop the search.
- **D5** The in-memory adapter is for `test` only, where S32 says "tests and dev": it forgets everything after each request. Undo: an alias under `when@dev`.
- **D6** No country and no unit are sent: our records have no country, and the specification requires neither. Undo: add `country_id` and `unit_id` to the bodies.
- **P1** The Bexio adapter is four small classes, not one of about 400 lines. Undo: merge them, nothing outside the folder changes.
- **P2** The ids come in through `#[Autowire(env:)]` on `BexioConfig`, so two of them cannot be swapped. Undo: arguments in `services.yaml`.
- **P3** Only the in-memory adapter refuses to send a draft: whether Bexio refuses is unverified, and a check costs a request. Undo: read the invoice first in `send`.
- **P4** `tests/Support/Billing/FakeBexio` carries the shared behaviour tests. It proves our side, not Bexio. Undo: delete it with `BexioBehaviourTest`; `CheckBillingCommandTest` uses it too.
- **P5** The Bexio adapter is public in the test container, so one test covers base URL, headers and variables. Undo: remove the entry under `when@test`.

## Deviations

- `BexioRecord` has one method the plan does not name, `isTrue()`, for `success` and for active accounts.
- `tests/Support/Billing/FakeBexio` also builds the adapter for the four unit tests that need it (`FakeBexio::adapter()`).

## Carried forward

- **#112 moves token and ids into a database row.** `BexioConfig` is the one class the adapter asks for them, so only that class changes in the adapter. `docs/operations.md` § Bexio is rewritten then.
- **The first invoice from the back office.** Screen: the deal page `admin_crm_deals_show`, a button in `record_actions` with a dialog in `record_dialogs`; the state as an `Admin\Extension\RecordPanel` for `deal`. Command: a new one in `Crm\Command`, which adds the arrow `Crm → Billing`. It runs inside a database transaction like every command on `command.bus`. References: the customer's in a new column of `crm_companies`, the invoice's in one of `crm_deals`; `DeleteDeal` would drop the latter with its row.
- **That cycle must settle:** is `amount_rappen` net or gross; which name and address win (the company's one address line, `venues.legal_name`, `venues.billing_address`); the payment term.
- **Unverified until the owner's first real run** (draft, issue, read, send to the own address, cancel in Bexio): an invoice without `unit_id` and a contact without `country_id`, also on the QR bill; how status 8 and 31 differ; `like` without `%`; rounding; whether an update clears omitted fields; the effect of leaving out language, bank account, currency, payment type, revenue account or tax; whether `send` refuses a draft. That `is_valid_to` is the due date is an inference.
- **Minor review finding, not scheduled:** a private person in Bexio is handled like a company: search shows the last name only, and `updateCustomer` writes the whole name into the last name. It matters once staff pick customers from a search.
- **OAuth** instead of a token that expires after 60 days, if renewing by hand is a burden.

## Verification

- `make cs-fix` and `make lint` (cs-check, PHPStan with the architecture rules, translations, admin lint): green.
- `make test-parallel ARGS="tests/Unit/Billing"`: 80 tests green. `ARGS="tests/Integration/Billing"`: 3 green. `--filter ModuleBoundariesProbeTest`: green when the rules were written.
- `app:billing:check` in dev without a token: "Billing is not configured, set BEXIO_API_TOKEN.", exit 1.
- No page changed, so none was looked at. No request went to `api.bexio.com`.
- Not run locally, left to the pull request's CI: the whole suite, and `make release-check` (the container in `prod` without a token).
- **Pending for a human:** the command against the real Bexio, with a token (G22).
