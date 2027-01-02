# #131 self-signup — outcome (2027-01-02)

## Delivered

A venue from the newsletter opens the price page, signs up with a traceable link, orders a package at a price the code knows and submits its entry. «Annehmen» wins its deal in the CRM and writes the invoice as a draft; a person transfers and sends it. The deal has no «Zuständig», so deal, task and notifications reach everybody in the back office. «Konten» shows every sign-up with its source, its package and how far it got.

## Interfaces

- `/fuer-locations?quelle=<a-z0-9->` and `/konto/registrieren?paket=standard|premium&quelle=…`; no new route, no new menu entry
- `App\Portal\ValueObject\PackagePrice`: every price of the code, and the last day of the founding offer, 30 June 2027. `PackageOrder::of()` quotes before the submit, `PackageOrder::placed()` says what was ordered
- Events of Portal: `PackageRequested` (now with the amount), `PackageWithdrawn`, `LocationSubmitted` (now with package and amount), `LocationAccepted`
- Crm: `SignupLocation`, `SignupDeal`, `SignupTimeline`, `SignupDealQuery`, `NotifyEverybody`, `TaskAssignee::ofDeal()` and `adminOfDeal()`; commands `RecordSelfSignup`, `NoteSignupWithdrawn`, `WinSelfSignup`, `DraftSignupInvoice`; `WinAcceptedSignupListener`. `CreateDeal::$starterId` may be null
- Billing: `SaveInvoice::draft()`, `InvoicePrefill::isComplete()`. Admin: `AdminUserRepository::active()`
- «Konten» asks `Portal\Extension\OrderedPackages` for ordered packages that are not active yet; Crm implements it (`WonDealPackages`)
- `SubmitLocation` takes the moment the page checked the price for
- Migrations `Version20270102122509` (`portal_users.signup_source`, `signup_package`, `portal_submissions.first_submitted_at`; sends unfinished entries without a package back to «Paket»; writes the two `current_screen` CHECKs in the new screen order) and `Version20270102124621` (`crm_tasks.assignee_id` may be NULL = «Alle»). Runbook: `docs/operations.md` § Selbstanmeldung (#131)

## How to use it

- A newsletter link: `https://…/fuer-locations?quelle=news-januar`. The source shows in «Konten» and can be filtered there
- A new price or a new end of the offer: the constants in `PackagePrice`. They also price orders still in review and tell the renewal which deals were founding ones, so first empty the queue and think of the old deals at 125 / 325
- A task for everybody: `TaskAssignee::ofDeal()` answers null for a deal without a «Zuständig»; a notification for everybody: `NotifyEverybody`

## Decisions

- D-093 to D-096 are built as written. An old wish (submitted before this release) has no `first_submitted_at` and is no order; the queue and «Konten» show it as «nur angefragt». Undo: fill the column
- **An upgrade beside a won deal is a task.** A venue whose deal is won and that chooses another package gets «Paketanfrage beantworten», as before; the won deal does not change, and nothing else would show the request. Undo: the condition in `RecordPackageRequestListener`
- **A deal won by hand before «Annehmen» gets no draft.** The order leaves its entry and the notification there; price and invoice stay with sales. Undo: `WinSelfSignupHandler`
- **The draft's customer name is the one of the order**, before the Location's own legal name. Undo: `DraftSignupInvoiceHandler::prefill()`
- **The form for the second year's invoice starts with the regular price** when a founding invoice was already issued, even if no notice was sent. Undo: `InvoicePrefillQuery`
- **The package is asked again after a break.** A new location starts with «Paket» stored, and without a stored screen a location without a paid package goes there. Undo: `CreateOwnLocationHandler`, `EntrySummary`
- **The offer's date is the day the entry is sent in**, so the texts say «bei Einreichung bis 30. Juni 2027»
- **The trial month is asked for by e-mail before the order.** Only the FAQ says so; to drop the trial, take out `offer.faq.default.trial` with its line in `OfferFaqBlock`, and `offer.offers.default.trial` with its line in `OfferOffersBlock`
- A prospect without an Eintrag whose address is the account's gets the Eintrag, also for a confirmed claim

## Deviations

- Nobody active in the back office: a deal without a «Zuständig» still gets its task, where the plan kept the exception
- The plan's "one click from the dashboard" holds only while the task is among the five that the dashboard shows. From the bell it is two clicks (deal, then task), because the notification leads to the deal, which a Mitarbeiter may open
- One old display fault fixed: a stray frame around the request form on the price page (`_offer.scss`)

## Carried forward

- «+ n weitere» on the board and the list view leave out deals without a «Zuständig»
- A Location taken offline after «Annehmen» shows as «Eintrag angefangen» in «Konten»
- Minor review findings, not scheduled: F-m7 to F-m14 of the review (claimed location without a bell, ended contracts, the first day after a second submission, hand-made deals at the founding price, the amount under «Verlängerungen»)
- A claimed Location has no submission, so its choice is a deal on the board and no firm order

## Verification

- `make phpstan`, `cs-check`, `lint-translations`, `admin-lint` and `make admin-test` are green on the last PHP and Vue change; after it only one line of SCSS changed
- Run and green at the time: the touched classes of phases 1 to 3 (453 tests), `SelfSignupTest` and its neighbours (28), 39 files of the phase 4 work (642; 7 fixtures corrected, their 5 files run again), 15 files of Billing, wishes and renewal (200), 13 files of link, price and seed (245)
- `make db-fresh && make seed` clean
- Walked in headless Chromium from the newsletter link to the draft over CHF 325 net, as admin and as Mitarbeiter, with the mails read. Price page, Paket, Übersicht at 390 and 1440 px; board, tasks, «Konten» at 1280 and 1440 px and at 390 px: no horizontal scroll
- `make validate-html`: no errors on `/fuer-locations`, `/admin/konten`, `/admin/crm/aufgaben`. Lighthouse: performance 99 and 100, accessibility 100, best practices 100; SEO 69 on the price page because dev sends `noindex`, 54 on «Konten» (cause not read)
- **Not run, the CI decides:** the whole suite in one run, the byte budgets (`offer` CSS, admin JS, «Konten»), `release-check`
- After the review's rework: `make lint` green; 8 touched classes run (134 tests), their 9 failures were all in `EntrySummaryTest`, corrected and green. The migration's new UPDATE checked with rows of six shapes, rolled back. «Konten», Paket and price page looked at again at 390 and 1280 / 1440 px
- Re-review (Complete): walked over HTTP from the Premium link to «Annehmen», with a break after chapter 1: «Paket» is asked with Premium ticked, deal won and draft invoice at CHF 325, «Konten» shows «Premium bestellt»
- Review: both migrations up and down on a copy with rows of every old shape; «Annehmen» twice at once, and with a failing draft or win: one deal, at most one draft, the task stays; a Mitarbeiter gets 403 on every invoice page
- **Pending for a human:** transfer and «Senden» of a draft in the real Bexio
