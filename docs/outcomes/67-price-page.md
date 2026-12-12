# #67 price-page — outcome (2026-12-12)

## Delivered

The public price page `/fuer-locations` (Mentor T-0): three packages side by side (Gratis, Standard, Premium) with prices, "zzgl. MWST" on the two paid ones, contents, a section with the single blog post, the founding offer, the trial and the advance discount, the contract terms, five FAQ entries and three buttons. Ten text blocks make every text staff-editable in `/admin/textbausteine`; with an empty table the page shows catalogue defaults. A session-free contact form on the page (plain POST, stateless CSRF, honeypot, rate limiter, post/redirect/get) mails the request to staff and, when the mail went out, records it in the CRM as a `package_request` timeline entry plus an open task on a Location. "Location eintragen" in header, phone menu and footer leads to the page, and `/datenschutz` names the form. No payment code, no feature of a package is built (G8, G9).

## Interfaces

- Routes: `portal_offer` GET `/fuer-locations` (`public, s-maxage=86400`, no cookie); `portal_offer_request` POST `/fuer-locations/anfrage` (always `private, no-store`, `X-Robots-Tag: noindex, nofollow`; GET is 405). Answers in order: honeypot filled → 303 (nothing sent); invalid or cross-site → 422; limiter → 429 + `Retry-After`; mail failed → 503, no event; success → 303 to `/fuer-locations?…anfrage=gesendet#anfrage`, signed with `UriSigner`.
- Portal: `ValueObject\RequestedPackage` (`standard`, `premium`); `Event\PackageRequested` + `PortalEvents::packageRequested()`; `Form\PackageRequestData|Type|FormFactory`; `Twig\OfferRequestExtension` (`offer_request_form()`); `PortalMailer::sendPackageRequestNotice()` (to `site.contact_email`, reply-to the sender); `Controller\OfferController`, `OfferRequestController`; ten `Extension\Offer*Block` classes with keys `fuer_locations.{intro,price_free,price_standard,price_premium,contents_free,contents_standard,contents_premium,offers,terms,faq}`.
- Crm: activity type `package_request` (position 8, priority 60, icon `file-text`, tone `pink`; migration `Version20261212212235`), `ReadModel\PackageRequestLocationQuery`, `Command\RecordPackageRequest` + handler, `EventListener\RecordPackageRequestListener`.
- Config: limiter `portal_package_request` (sliding window, 5 per hour per client IP), pool `cache.portal_package_request`.
- Templates and styles: `templates/site/offer/{show,_form,_confirmation}.html.twig`, `templates/portal/email/package_request.html.twig`, `assets/styles/portal/_offer.scss`. Catalogue: `offer.*` in `portal`, `package_request.*` in `validators`, `legal.privacy.crm.request` in `shared`.
- No new table, package, module, firewall or env variable.

## How to use it

- Change a text or a price: `/admin/textbausteine`, rows `fuer_locations.*`. Defaults live in `translations/portal+intl-icu.de.yaml` under `offer.`; a new block is one class in `src/Portal/Extension/` plus its keys (pattern `OfferTermsBlock.php`).
- React to a request elsewhere: listen to `App\Portal\Event\PackageRequested` (pattern `src/Crm/EventListener/RecordPackageRequestListener.php`). Its `requestId` is the id of the CRM timeline entry.
- A new public POST route: both route walkers need a body for it (`posted()` in `PublicCacheHeadersTest` and `PublicPagesStartNoSessionTest`) and its limiter pool in `tests/Support/Http/PublicRouteFixtures.php`.

## Decisions

- D3: "Gratis eintragen" → registration; "Eintrag übernehmen" → `portal_claims_search` (an anonymous visitor passes the login first); "Standard/Premium anfragen" → `#anfrage`. Undo: change the hrefs in `show.html.twig`.
- D4: one form with name, location, e-mail, phone, package, message; honeypot `website`; token id `submit`. D7: ten coarse blocks, not one per list item. D10: the listener matches a Location by e-mail (company or contact, oldest first), else exactly one venue with that inquiry e-mail and no Location (a Location is created for it), else a new Location.
- P1 Crm reads `venues.inquiry_email` itself. P2 "zzgl. MWST" is the fixed key `offer.vat_note`, so an edited price cannot lose it. P3 the command carries activity and task id. P4 each walker has its own `posted()`. P5 the staff mail has facts and the message, no CRM button. P6 `robots.txt` untouched. P7 `.claude/rules/module-shared.md:74` corrected although it is Shared's file. P8 default wording from Mentor T-0, five FAQ entries.
- Implement: "exactly one venue" is counted over all venues with the address (undo: one line of SQL and its test). Company match folds case with `lower()`. Name and location refuse a line break. The e-mail check is strict. The confirmation heading is an `h3`.

## Deviations

- Location is capped at 150 characters, not the plan's 160, and phone at 40, because `crm_companies.name` / `.phone` are that wide and Crm does not truncate.
- The handler resolves the task's assignee before the first persist (the plan's order left an entry without its task when nobody is active).
- `ActivityType::PACKAGE_REQUEST` is untyped like its neighbours; the price blocks' `fallback()` is not nullable (PHPStan); `ClientIpKey` is an injected service; the pool is cleared in `PublicRouteFixtures.php`, a file the plan did not name; one extra key `offer.claim.lead`.
- The privacy sentence also names the chosen package. `CompanyRecordTest` (tab labels) was a pin the plan missed.
- The phase 4 commit also holds Steps 5.1–5.3; Steps were paired per subagent.

## Carried forward

- `/fuer-locations` is in no sitemap and not in `llms.txt`: `Seo\PagesSitemap` was #66's this wave (`SitemapTest.php:103,143`). Next Seo cycle.
- S10's text says 600 seconds, the code sends 86400 for this page as for the legal pages. CTO: correct the text in `docs/rpi-cycles.md`.
- The texts are default wording until #75 (Toni's texts). `docs/product.md` needs the page (product owner).
- Not built: a public access request without login, FAQPage JSON-LD, `FillTimeToken` in `Shared` (the form has no fill-time check). Not scheduled.
- With no active staff user, a Location the listener has just created stays without entry and task (logged). A venue that gets a Location between lookup and command makes the command fail (logged). Not scheduled; staff scale.
- Invalid UTF-8 in a field shows two error sentences (422). Not scheduled.
- "Standard anfragen" and "Premium anfragen" jump to the form and do not preselect the package (D3: no JS). Not scheduled.
- A real phone: pending human verification.
- Review, minor, not scheduled: a venue whose Location has another e-mail than the venue's inquiry e-mail gets a second, manual Location (D10 looks at venues without a Location only); 14 of the 48 default keys of the blocks and the staff branches of intro and FAQ have no test; "per client IP" of the limiter has no test; e-mail and phone rules are looser than the inquiry form's; the "tampered flag" test cannot fail for the signature; the route walkers do not walk the CRM write; no test for the honeypot's limiter budget and the mailer's failure log.

## Verification

- Final run, all exit 0: `make cs-fix` (0 files changed), `make lint`, `make admin-build`, `make admin-lint`, `make admin-test`, `make test` (PHPUnit 6208 tests, then Vitest), `make perf-check`. The same four PHP gates were green after Phase 4 and after Phases 5–6.
- `make db-fresh`, `make seed`, `/health` ok. `make validate-html URL=/fuer-locations`: no errors.
- Lighthouse, mobile, dev stack, `/fuer-locations`: performance 95 and 100 on two warm runs (74 on the first run right after the reseed, cold cache, root document 5.7 s), accessibility 100, best practices 100, SEO 69. SEO 69 is the dev stack's noindex and missing `llms.txt` audit; `/impressum` scores 99 / 100 / 100 / 69 there. A prod-mode figure (`make perf-lighthouse`) was not taken.
- Headless Chrome at exactly 390, 1024 and 1440 px (`window.innerWidth` measured): three cards side by side at 1440 and 1024, stacked at 390 without horizontal scroll; header, phone menu and footer link to `/fuer-locations`; keyboard walk with real Tab events, focus visible on every stop; a sent request → 303, confirmation, one mail in Mailpit with reply-to the sender, the Location with the entry "Paketanfrage" and an open task in `/admin/crm`; an empty name → 422 with the field error; `fuer_locations.intro` edited in `/admin/textbausteine` changes the page, clearing it brings the default back. Evidence: `.rpi-tracking/findings/step-8.3.md`.
- Found there and fixed: the package legend sat 2 px right of the other labels.
- Beyond P7, `.claude/rules/module-shared.md:50,52` were corrected too (this cycle made them false), and `templates/site/offer/**` is in the `paths` of `module-portal.md`.
- Review (2026-12-12): Complete, no critical or major finding. Checked again on the lane stack: headers, a sent request with mail, Location, entry and task, the refused cases, 390 and 1440 px in headless Chrome; `make admin-build` and `make perf-check` green.
- Pending for a human: a real phone.
