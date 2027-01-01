# #125 deal-activation — outcome (2027-01-01)

## Delivered

Winning a deal changes no Eintrag. A won deal waits until a back-office user activates it with a start and a number of months (1 to 60, 12 by default); the end shows before saving. Activating gives the Eintrag the sold package as a bought one, keeps its award and writes the term. It works from the panel «Aktivierung» on the deal's page and from the new list «Gewonnen, noch nicht aktiviert». «Laufzeit ändern» corrects a term; the inline edit no longer can. «Paket anwenden» is gone with its class, route and keys. Every deal keeps the term it had.

## Interfaces

- Routes (`ROLE_EDITOR`): `admin_crm_deals_activate` (POST `/admin/crm/deals/{id}/aktivieren`), `admin_crm_deals_term` (POST `…/{id}/laufzeit`), `admin_crm_deals_waiting` (GET, POST `/admin/crm/deals/aktivierung`, `?deal=<id>` opens a row's dialog)
- Commands: `ActivateDealPackage(dealId, startOn, months, expected)`, `ChangeContractTerm(dealId, startOn, endOn, expectedStartOn, expectedEndOn)`
- `Crm\ContractTermWriter::write(Deal, ?start, ?end)`: term, renewal task, stage of the Location
- `Crm\ValueObject\ContractPeriod::ofMonths()`, constants `MIN_MONTHS`, `MAX_MONTHS`, `DEFAULT_MONTHS`
- `Crm\ReadModel\DealActivationQuery::ofDeal()` and `waiting()`, both return `DealActivation`
- `Crm\DealActivationForm` (both forms), `Extension\DealActivationPanel` (priority 150), `js/admin/term-end.js`
- Exceptions `DealNotWaiting`, `InvalidContractLength`. Removed: `ApplyDealPackage`, its handler, `DealPackageController`, `DealPackageOfferQuery`, `PackageOffer`, `DealPackageNotApplicable`, `DealProperty::ContractStart` and `ContractEnd`
- No migration, package, config or env variable

## How to use it

- **#129 (roll):** write a term only through `ContractTermWriter`, under the locks company then deal. `ContractPeriod::after()` and `RenewDeal` stay until #129. A **completed** renewal task blocks every later one of its deal (`uk_crm_tasks_renewal`), so a term that is emptied and set again brings no new reminder.
- **#126, #127:** `DealActivationQuery` says whether a deal waits and what its Eintrag has; the rule stands there and in `ActivateDealPackageHandler::waits()`, change both together.
- A refused dialog of a deal panel comes back as `DealActivationController::refused()` does it (a GET sub-request).

## Decisions

- D-1, D-2: the end is the start's day again (01.01.2027 + 13 = 01.02.2028), or the last day of a shorter month
- D-3: the panel also shows on a deal that is not won but holds a date
- D-4: «Laufzeit ändern» may empty a date. Emptying the end of a won deal whose Eintrag has another package makes it wait again
- D-5: a renewal copy has an end before it is won, so it never waits
- D-6: a deal also waits when its Eintrag has the same package only as a granted one; activating makes it a bought one
- D-7: `RenewDeal` stays a writer of its new deal's term until #129
- P-1 to P-4: one SQL rule for panel and list; `expected` is the Eintrag's package; the form service answers a flash or null; the keys are `deal.activation.*`
- A won deal with a start but no end can be activated; its start is replaced

## Deviations

- `crm-record.js` now replaces every panel that names the saved field, each by its `id`. The plan expected no change, but the old code replaced only the first one, so «Aktivierung» or «Angebot» would have gone stale.
- A wrong token answers 422 with the dialog open (the old path: 303 with a flash), as «Gewonnen» does.

## Carried forward

- On a deal that is neither won nor has a date the panel is absent, and an inline edit cannot bring it in before the next page load. Not scheduled.
- Minor review findings, not scheduled: `ActivateDealPackageTest::test_it_writes_no_task` has no admin, so only the two application tests prove that no task is written; no PHP test holds the `data-term-*` attributes and the panel's `data-crm-refresh`; no test shows the panel of a won deal without a package or without an Eintrag; the list's POST has no test of its own for a changed package or a wrong token.

## Verification

- `make lint` in its four parts and `make admin-test`: green. `git grep` for the old path: nothing.
- Green locally: ActivateDealPackageTest, ChangeContractTermTest, ContractPeriodTest, DealActivationQueryTest, DealActivationTest, WaitingDealsTest, DealRecordTest (10 statements), DealCommandsTest, DealPropertyApiTest, CompanyStageSyncTest, CreateRenewalTaskTest, CrmFormsCsrfTest, CrmTranslationKeysTest, PropertyConstraintsTest, CloseMonthTest, AdminRoutesAreProtectedTest, ExtensionPointsTest.
- The CMS card «Paket» still writes «Rechnung stellen»: `VenuePackageCardTest::test_standard_on_a_gratis_venue_is_stored_audited_and_writes_the_invoice_task_due_today` exists and was not run locally.
- Both queries of the runbook ran in the lane's database.
- Looked at in headless Chrome after `make seed`, as admin and as Mitarbeiter, at 1280, 1440 and 390 px: the panel (waiting, with a term, not won but with a date, won without an Eintrag, won without a term), both dialogs, a refusal in each, the list empty, filled and with `?deal=`, the button «Noch nicht aktiviert» on the deals page. No page scrolls sideways, no script error. Nothing had to be fixed.
- By hand: 13 months from 01.01.2027 end on 01.02.2028, from the deal (as Mitarbeiter) and from the list (as admin), shown before saving and the same in the database; activating makes a granted Premium a bought one; the panel follows an inline edit of «Paket» both ways and its dialog still computes the end; the dialogs of the deal and of the list by keyboard only (Tab, Enter, Escape; on the deal the focus returns to the button).
- `make validate-html`: no errors on the list, a waiting deal and a deal with a term. `make lighthouse` on the list: accessibility 100, best practices 100, performance 86 (dev mode).
- Review, after the rebase onto #119, #123 and #126: `make lint` green; `_scripts.html.twig` and `module-crm.md` hold the lines of all four cycles. The page checks above were made before that rebase and not repeated.
- Pending for a human: nothing.
