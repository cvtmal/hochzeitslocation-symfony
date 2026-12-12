# #62 inquiry-budget — outcome (2026-12-12)

Requirement R-33, Mentor task T-48, gate G6 (default taken). Size S, built in one implement session.

## Delivered

The inquiry form on a venue page has an optional select "Budget pro Gast" (unter CHF 120, CHF 120–200, über CHF 200, noch offen). The choice is stored in the new nullable column `inquiries.budget`. The mail to the venue, the copy to the couple and the Anfrage in the CRM inbox show Wunschtermin, Budget pro Gast and Telefon whenever they were given and leave each one out otherwise: no "Wunschtermin: offen", no ", offen," in the venue subject, no "–" in the CRM pane. No package decides any of this (packages do not exist before #65).

## Interfaces

- **Column** `inquiries.budget VARCHAR(20) NULL`, `chk_inquiries_budget CHECK (budget IN ('under_120','120_200','over_200','open'))`; migration `Version20261212205046` (additive, with `down()`).
- **Enum** `App\Inquiries\ValueObject\Budget` (`Under120`, `From120To200`, `Over200`, `Open`), `TranslatableInterface`: label key `budget.<value>` in `inquiries`; print with `|trans`.
- **Entity** `Inquiry::__construct(…, ?Budget $budget)` after `$phone`; `Inquiry::budget(): ?Budget`.
- **Command** `SubmitInquiry::$budget` (`?string`, last constructor parameter, no default). `InquiryFingerprint` hashes the budget only when it is given.
- **Form** `InquiryType` field `budget` (`EnumType`, not required), `InquiryData::$budget`. A POST without the key is accepted; an unknown value is a 422 with `inquiry.budget.invalid`.
- **Mails** `templates/inquiries/email/_facts.html.twig`: macro `facts(…, budget)`; rows Anlass, Gäste, Wunschtermin, Budget pro Gast, Name, E-Mail, Telefon, the three optional ones only when given. `InquiryMailer` uses `email.venue.subject_undated` without a date.
- **CRM** `Crm\ReadModel\InquiryDetail::$budget` (`?Budget`), read by `InquiryInboxQuery` (detail SELECT only); pane `templates/admin/crm/inquiry/_detail.html.twig`, rows Anlass, Anzahl Gäste, Wunschtermin, Budget pro Gast, E-Mail, Telefon.
- **Catalogue keys** `inquiries`: `form.field.budget`, `form.placeholder.budget`, `budget.under_120 | '120_200' | over_200 | open`, `email.fact.budget`, `email.venue.subject_undated`; removed `email.date_open`. `validators`: `inquiry.budget.invalid`. `crm`: `inquiry.detail.budget`.
- **Demo data** `CrmStory`: two of the six inquiries carry date, phone and budget (`120_200`, `open`). `InquiryFactory` default `budget => null`.
- **CSS** `.inquiry-form__row--three` removed from `assets/styles/inquiries/_form.scss` (no user left).

## How to use it

- Show the budget anywhere: pass `Inquiry::budget()` or `InquiryDetail::$budget` to Twig and print `{{ budget|trans }}` inside `{% if budget %}` (`templates/inquiries/email/_facts.html.twig`).
- Build an inquiry with a budget in a test: `InquiryFactory::createOne(['budget' => Budget::From120To200])`; post one: `InquiryFormFields::valid()` with `'budget' => '120_200'` (`tests/Support/Inquiries/InquiryFormFields.php`).
- A new band: add the enum case, the CHECK value in a new migration and the label; `InquiryVocabularyChecksTest` and `BudgetLabelsTest` fail until the three agree.

## Decisions

- **D1 Labels.** Field, mail row and CRM row all read "Budget pro Gast"; empty option "Bitte wählen". Why: the bands are per guest, and the row must read alone in a mail. Undo: catalogue lines. (Accepted by the CTO.)
- **D2 Case names** `Under120`, `From120To200`, `Over200`, `Open`: a case name cannot start with a digit. Case order = option order = CHECK order.
- **D3 "Shows none" covers the date.** Without a date the mail has no Wunschtermin row and the venue subject no date part; the CRM pane omits rows instead of printing "–". Undo: restore the conditions and `email.date_open`, and the tests `test_without_date_phone_and_budget_none_of_the_three_is_shown` (mailer) and `test_without_date_phone_and_budget_the_three_rows_are_absent` (inbox). (Accepted by the CTO.)
- **D4 Fingerprint.** The budget joins the hashed list only when given, so every inquiry without one keeps its hash across the deploy; a changed budget is another inquiry.
- **D5 Form layout.** Two rows of two (Anlass + Anzahl Gäste, Wunschtermin + Budget) with the existing two-column row; no new CSS.
- **D6** `SubmitInquiry::$budget` last and without default; **D7** no runbook section (additive, nullable column); **D8** the CRM list row, widget and timeline do not show the budget.
- "noch offen" counts as given: the row reads "Budget pro Gast: noch offen".

## Deviations

- None from the settled decisions or the requirement. From the plan, small ones only (full list in the changes log): two lines of step 2.1 landed with phase 1 because D6 breaks the controller call otherwise; `CrmStory` got a const `INQUIRY_EXTRAS` and a helper for the two rich inquiries; the mail row order is asserted inside `test_venue_mail_through_the_pipeline`; `InquiryMailerTest` got a helper `sentMails(int)`; the "null without one" query check is its own test.
- The drawn references (`docs/reference/public/Detail.dc.html`, `docs/reference/admin/Inbox.dc.html`) show one row of three and five fixed rows, both without a budget: the built pages differ there by design (D5, D3).

## Carried forward

- **#65 packages:** no package condition may hide phone, date or budget in the mails or the CRM (S19); #65 adds the test for that, since no package exists to test against now.
- **#74 multi-inquiry form:** reuses `InquiryType`, so it gets the budget field without work; check its layout.
- Cosmetic, not scheduled: in row 2 the date input is 45 px high and the select 44 px, so their underlines sit 1 px apart at 1440 px. The control styles were not changed here; that the offset is older is inferred from the diff, not measured.
- For the product owner (`docs/product.md`): the inquiry form now asks for a budget per guest; the venue mail's subject no longer says "offen" for an open date.

## Verification

- `make cs-fix`, `make lint`, `make test`, `make perf-check` on the final tree: each exit 0 (PHPUnit about 6008 tests, Vitest 35 files). Migration up, `migrate prev`, up again: clean. `make db-fresh && make seed`: clean.
- By hand on `localhost:8001`, venue `/location/alpstube-buchenrain`, two inquiries posted through the real form with curl (both 303), mails read through Mailpit's API on `:8026`:
  - With date, phone and "CHF 120–200": venue mail and guest copy list `Wunschtermin: 14.08.2027`, `Budget pro Gast: CHF 120–200`, `Telefon: 079 555 01 01` in HTML and text; the CRM pane lists the six rows in order.
  - With none: subject `Neue Anfrage für Alpstube Buchenrain: Beat Probe, 45 Gäste`; no "Wunschtermin", "Telefon", "Budget" or "offen" in either mail; the pane lists exactly Anlass, Anzahl Gäste, E-Mail.
- Headless Chrome at exactly 390 and 1440 px (screenshots in `.rpi-tracking/screens/`, not committed): the form is two rows of two on desktop and one column on the phone, no horizontal overflow on the form or the pane.
- Keyboard over the DevTools protocol: Tab order Anlass → Gäste → Wunschtermin → Budget → Nachricht → Vorname → Name → E-Mail → Telefon → Anfragen; typing a letter sets the option. Native `<select>` with one `<label for>`.
- `make lighthouse` venue page: 99 / 100 / 100, SEO 69 (the dev `X-Robots-Tag: noindex`, same on `/`); `make validate-html`: 0 errors; `make lighthouse URL=/admin/crm/anfragen ADMIN=1`: Accessibility 100.
- **Pending for a human:** open the budget list with Space or ArrowDown in a real browser and confirm with Enter (headless Chrome on macOS does not draw the native list); optionally look at the two mails in a real mail client.
