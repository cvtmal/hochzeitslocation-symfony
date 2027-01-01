---
paths:
  - "src/Billing/**"
  - "tests/{Unit,Integration,Application,Support}/Billing/**"
  - "templates/admin/billing/**"
---

### Billing

Customers and invoices in an external system. Table `billing_settings`, screen «Einstellungen → Bexio» (`/admin/bexio`, check at `/admin/bexio/pruefen`). No caller for invoices yet. Owner steps: `docs/operations.md` § Bexio.

- **Callers type-hint `Port\BillingSystem`**, never an adapter. Only `Adapter\Bexio` may know Bexio (phpat); no Bexio word in `Port`, `ValueObject`, `Exception` or `Console`. References are opaque strings: store them, never parse them.
- **The first caller adds its arrow** (`Crm → Billing`) to `ModuleBoundariesTest`, `CLAUDE.md` § Architecture and `php-architecture.md`. Today `Billing` is forbidden to every module.
- **Exceptions:** `BillingNotConfigured` = the owner must act (token or id missing, 401, 403), do not repeat. `BillingRequestRefused` = this request is wrong, do not repeat it unchanged. `BillingUnavailable` = repeat later, but the write may have happened.
- **After `BillingUnavailable`:** `createDraft` may simply be repeated; `issue`: read the invoice first; `createCustomer`: search first; `send`: the mail may be out, so a person decides.
- **`ownReference` makes `createDraft` repeatable:** one fixed key per invoice, saved before the call. A new key makes a second invoice; a known key returns the existing invoice whatever its state, and ignores the new lines.
- **Money is int Rappen.** `InvoiceLine::$unitPriceRappen` is without VAT, and Bexio adds it. `Invoice::$totalRappen` and `$openRappen` are with VAT and rounded by Bexio: show them, never compute a total.
- **Issue before `send`.** The in-memory adapter refuses a draft; the Bexio adapter does not check.
- **Token and ids are in the one row of `billing_settings`.** No row and an empty setting are valid states. Only `BexioConfig` gives them to the adapter. It reads the row at each use, never in a constructor: `release-check` builds the container before the tables exist.
- **The token is clear text and shown in full** on the owner's word (S34): no encryption, masking or warning. It never goes into an audit summary, a log or an exception. A refused CHECK prints the row, so the form must refuse first what the table would.
- **Every screen is `#[IsGranted('ROLE_ADMIN')]`.** `BillingNotConfigured::$translationKey` is a key of the catalogue `billing`; the exception message is for the console.
- **No `retry_failed` on `bexio.client`:** it knows only `Retry-After`, and Bexio sends `RateLimit-Reset`. `BexioClient` repeats once, after a 429 with a reset of at most 5 seconds.
- **Nothing calls the real API:** no test, CI job or session. `test` wires the in-memory adapter, dev and prod the Bexio one. A new request goes into `BexioRequestsTest` and `tests/Support/Billing/FakeBexio.php`; behaviour both adapters share goes into `BillingSystemTestCase`. A test of the check screen calls `FakeBexio::connect()` before its first request.
