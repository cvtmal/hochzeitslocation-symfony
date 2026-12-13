# #65 packages — outcome (2026-12-13)

## Delivered
The venue's tier is gone. A venue now has a **package** (`free`, `standard`, `premium`; Gratis by default) and an optional **award** (`empfehlung`, `beliebte_location`). Every list that ranked by tier ranks by the generated `package_rank` (Premium, Standard, Gratis), shuffled per day inside each package. Cards (the listing's and #66's lean landing card), detail page, CMS and Portal previews show a Premium badge and an award badge. Staff set package and award on the CMS card "Paket". The CRM deal sells a package (Standard or Premium; `free` refused) and offers to apply it to the venue. G15: the CRM's invoice task "Rechnung stellen" (due today) is written on every change to a paid package (Gratis → paid, Standard ↔ Premium), no longer on a first publication. #67's `RequestedPackage` is folded into `Package`. The demo data has all three packages, with and without an award. `docs/operations.md` has a runbook § "Packages (#65)" and #59's three corrections.

## Interfaces
- Enums `App\Venues\ValueObject\Package` (`rank()`, `isPaid()`, `hasBadge()`, the R-8 limits `photoLimit()` … `partnerLimit()`, the `shows*()` and `followsWebsiteLink()` switches, `trans()`) and `Award` (`trans()`); catalogue `venues`: `package.<value>`, `award.<value>`.
- Command `Venues\Command\ChangeVenuePackage(venueNumber, package, award)` + handler; event `Venues\Event\PaidPackageSet`, fired through `VenueEvents::paidPackageSet()` (callers: `Cms\Form\VenueCardSaver`, `Crm` `DealPackageController`; the content import fires none). Listener `Crm\EventListener\CreateInvoiceTaskListener` writes the task.
- CMS: card "Paket" (`admin_locations_package`, `POST …/paket` of `VenueEditController`, form `venue_package`); venue list filter and sort by package; `templates/admin/components/_package_badge.html.twig`.
- CRM: `Deal::package` (`?Package`); `Crm\Exception\PackageNotForSale::forPackage()` (422 on the property API); `ApplyDealPackage` + handler, `DealPackageController` (`admin_crm_deals_apply_package`, `POST /admin/crm/deals/{id}/paket`), `DealPackageOfferQuery` → `PackageOffer`, `PackageOfferProps`; board JSON `packageOffer`; timeline entry "Paket geändert".
- Public: `components/_badge.html.twig` takes `variant` (`premium`, `award`); CSS `.badge--premium`, `.badge--award`; token `--c-badge-ground`. `ListingCard`, `SimilarVenue`, `VenueDetail` carry `package` and `award`.
- Portal: `PackageRequestData::requestable()` (Standard, Premium); `PackageRequested` and Crm's `RecordPackageRequest` carry `Package`.
- Schema: M1 `Version20261212231602` (additive: `venues.package` DEFAULT 'free', `venues.award`, generated `venues.package_rank`, `crm_deals.package`, CHECKs). M2 `Version20261213035357` (prints 12 `#65 pre:` lines, copies award tiers to `award` and premium/top_premium deals to `package`, postcondition, then drops `venues.tier`, `tier_rank`, `awaits_first_publish`, `crm_deals.tier` and their CHECKs; `down()` rebuilds them).
- Content format: `tier` out; optional `package`, `award` in.

## How to use it
- Read what a venue may show through `Package`'s methods (`src/Venues/ValueObject/Package.php`); #71/#77 call them instead of comparing values.
- Change a package only through `ChangeVenuePackage`, then call `VenueEvents::paidPackageSet()` when the result is paid and differs (see `src/Cms/Form/VenueCardSaver.php`).
- Badges: `{{ include('components/_badge.html.twig', {label: venue.package|trans, variant: 'premium'}) }}` when `venue.package.hasBadge()`, as in `templates/search/_card.html.twig`.

## Decisions
- P1: legacy columns stayed mapped between M1 and M2 (SchemaInSyncTest); M2 drops them all in one step. P2: `venues.package` DEFAULT 'free' in schema and mapping. P3: M2 fills only empty fields, postconditions check "nothing left unconverted". Undo: split or revert M2.
- The deal offer fires whenever the deal's package differs from the venue's, so a Standard deal on a Premium venue offers a downgrade; applying it writes the invoice task (G15: any change to a paid package). Undo: compare `rank()` in `DealPackageOfferQuery` and `ApplyDealPackageHandler`.
- The card "Paket" has no stale check (no 409): `ChangeVenuePackage` carries no token; two staff never edit one venue together (owner memory).
- `ChangeVenuePackage`'s audit summary is always `['package','award']`; the card never dispatches an unchanged pair (the audit middleware logs no-ops too).
- Demo deal names are "Standard 2026" / "Angebot 2026"; the demo mail template keeps its stored name «Verlängerung Tier».
- `TaskDueDate::daysAfter()` kept (#67's `RecordPackageRequestHandler` calls it).
- #59 correction: two runbook-only count rows (L1 fourth kind lost, L2 non-main `special` term lost) instead of one.
- #66's lean landing card (`templates/search/landing/_card.html.twig`) takes both badges of `search/_card` (Premium, award), not only the package's: one rule for every card. Undo: drop its award `if`. `LandingHtmlBudgetTest` keeps every tenth venue Premium (no award), so the 60 KB budget is measured as before.

## Deviations
- `SubmissionReviewTest` lost two cases (accept creating a company; failing CRM during accept: the first-publish chain is gone), four were reworded "publishes, no task".
- Tests edited beyond the plan's list: `DemoStoryTest`, `ContrastTokensTest`, `EmailApiTest`, `TimelineApiTest`, `AuditLogQueryTest`, `InquirySchemaMigrationTest`, `VocabularyCatalogueTest`. `styleguide.badge.heading` reworded to "Badge und Tag".
- Lane sync onto #67–#69 had two conflicts (`templates/venues/detail/_head.html.twig` comment, `VenueDetailControllerTest` helpers); both sides kept.

## Carried forward
- The owner's `content/` folders with `tier:` fail the import until the `sed` line of `docs/operations.md` § Packages (#65) is run; the first import after reports those venues `updated` — owner, before the deploy.
- Before the deploy: run the runbook's count query; V8 > 0 means those venues become Gratis (set their package by hand) — owner.
- `docs/product.md` (lines 7, 17, 18, 29, 66) still speaks of the tier — product owner.
- #71/#77 call `Package`'s methods for the R-8 limits.
- Owner design boards `docs/reference/admin/*.dc.html`, `docs/reference/admin/README.md:45`, `docs/reference/public/Tokens*.dc.html` still name the tier badge — owner, not scheduled.
- `AuditLogQuery::forSubjects()`'s `$changedMustInclude` has no caller in `src/` — not scheduled.
- Review minors, not scheduled: the card "Paket" has no stale check (no 409; staff scale makes it moot); the outcome named the content import as a caller of `paidPackageSet()` (corrected in review).
- Cosmetic, not scheduled: listing/kind cards stack the package badge and the award pill on two lines; company record "Eintrag" card at 390 px keeps a stray `·` and wraps the town; in similar-venue cards an award pill pushes the title one line down.

## Verification
- After the rebase on main with #66 (session 3, 2026-12-13): `make db-fresh` 0, `make cs-fix` 0, `make lint` 0, `make test` 0 (PHPUnit 6694 OK, Vitest 472 in 34 files), `make perf-check` 0 (24 tests). New case `LandingPageTest::test_the_lean_card_shows_the_package_and_award_badges_of_the_listing_card`. After `make seed`, `curl localhost:8003/zuerich`: 200, 3 cards, one Premium and one award badge.
- Final tree (`d24b9ce` + this file): `make cs-fix` 0, `make lint` 0, `make test` 0 (PHPUnit 6493 OK, Vitest 479), `make perf-check` 0; `make db-fresh && make seed` 0 (free 31/3, premium 9/3, standard 21/3 count/awards); `/health` ok; migrations `prev` twice and up again clean, 12 `#65 pre:` lines; runbook labels = M2's labels (script, no difference).
- Pages at 390 and 1440 px (headless Chrome, 32 loads): `/`, `/hochzeitslocations`, a kind page, detail Premium+award / Standard / Gratis, admin editor card "Paket", venue list, deal record, deal board, CMS and Portal previews: no horizontal scroll, no console error, badges next to the name.
- By hand: page 1 of `/hochzeitslocations` = SQL order of `ListingQuery` for 2026-12-13 (9 Premium, 21 Standard, 18 Gratis); another day's seed reorders inside a package. Venue 47 set Gratis → Standard on the card: audit `ChangeVenuePackage`, Verlauf "hat das Paket geändert", task "Rechnung stellen" due today ("Heute" in `/admin/crm/aufgaben`).
- validate-html: no errors (listing, detail, admin editor, admin list, deal record, konto preview). Lighthouse (dev): listing, Premium and Gratis detail 100/100/100/SEO 69; admin editor 99/100/100/58, admin list 100/100/100/58 (SEO: dev noindex, no meta description in admin).
- Pending for a human: a real phone.
- Evidence: `.rpi-tracking/logs/p10-ui.md`, screenshots `.rpi-tracking/screens/p10-*.png`.
