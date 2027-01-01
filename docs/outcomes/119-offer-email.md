# #119 offer-email — outcome (2027-01-01)

## Delivered

On a deal, a back-office user (Mitarbeiter too) presses «Angebot senden», edits the prepared e-mail, sees a preview and sends it. The mail holds a personal link, `/angebot/{token}`, valid for 180 days, that opens a public page with Eintrag, package, price and term. Sending moves a deal in «Neu» or «Kontaktiert» to «Angebot gesendet». A second send makes the first link invalid. The panel lists every offer with recipient, sender, date and state, or says what is missing (package, price, contact with an address). Every dead link gets one friendly 404 that says how to reach us. Accepting by a button comes with #124; until then the page says to answer the e-mail.

## Texts for the owner (G29)

Template «Angebot mit Link» (editable under Einstellungen → E-Mail-Vorlagen, cannot be deleted). Subject: «Unser Angebot für {venue.name}»

```
Guten Tag {contact.first_name}

Gerne senden wir Ihnen unser Angebot für {venue.name}:

- Paket: {offer.package}
- Preis: {offer.price} zzgl. MwSt.
- Laufzeit: {offer.term}

Unter diesem Link sehen Sie das Angebot und können es annehmen:

[Angebot ansehen und annehmen]({offer.link})

Haben Sie Fragen? Antworten Sie einfach auf diese E-Mail.

Freundliche Grüsse
```

- **Term** (mail and page, catalogue `crm`, `offer.term`): «12 Monate ab der Aktivierung. Danach verlängert sich das Paket jeweils um weitere 12 Monate, kündbar bis 30 Tage vor Ablauf.»
- **Page:** «Dein Angebot», «Dieses Angebot ist gültig bis {date}.», «Passt alles? Antworte einfach auf unsere E-Mail, dann ist das Angebot angenommen.»
- **Dead link:** «Dieser Link ist nicht mehr gültig» / «Das Angebot ist abgelaufen oder wurde ersetzt. Schreib uns an {email}, dann schicken wir dir ein neues.»

## Interfaces

- **Routes:** `crm_offer` GET `/angebot/{token}`; `crm_offer_fallback` (any method, anything below it); `admin_crm_deals_offer` POST `/admin/crm/deals/{id}/angebot`, `ROLE_EDITOR`.
- **Table `crm_deal_offers`** (migration `Version20270101133549`, additive): the offer's own package and price, recipient, token, `expires_at`, `replaced_at`, `confirmed_at`, `confirmation` (JSON). `uk_crm_deal_offers_open` allows one unreplaced row per deal. Column `crm_email_templates.code` (unique, NULL for a normal template).
- **Write:** `Command\SendDealOffer`; `DealOfferRepository::openOf()`; `DealOffer::{replace,confirm}()`.
- **Read:** `DealOfferQuery::ofDeal()`, `DealOfferDraftQuery::forDeal()`, `PublicOfferQuery::byToken()`.
- **Config:** limiter `offer_view`, 60 per 10 minutes and client IP, over both public addresses. No env variable, package or cron.

## How to use it

- **#120 and every command that sends a CRM mail:** `SendCrmEmail` takes a deal as target and returns `EmailStatus` through `HandledStamp`; on `Failed` write nothing of your own.
- **#124:** the answers are `OfferConfirmationField` (six fields with type, length, label), stored by `DealOffer::confirm()`. Lengths equal the invoice's columns, so #126 can copy them. Nothing calls these two yet, on purpose. `DealOfferFactory::confirmed($answers)` makes a confirmed offer for a test.
- **#125, a form in a panel of the deal page:** on a refusal, a GET sub-request to `DealRecordController::show()` with the form as a request attribute and status 422; never `forward()`, which keeps the POST, and `show()` takes every POST as the win form (`DealOfferController::refused()`, `DealOfferPanel::FORM_ATTRIBUTE`).
- **#127, another fixed template:** a row with a `code`, a case in `EmailTemplateCode` for the tokens its help lists; such a template is out of the composer's list and cannot be deleted. `MergeFields` takes more values as its fourth argument.

## Decisions

- A mail that cannot be sent leaves the earlier offer valid, writes no offer and keeps the phase; the timeline shows the failed entry, the dialog keeps the text. Undo: `SendDealOfferHandler`.
- The page shows the price at sending, not the deal's present one; a later change needs «Erneut senden».
- With several contacts nobody is preselected and the first name is filled in at sending.
- A won deal can get an offer and keeps its phase; a lost one cannot, and its links are dead.
- The limiter counts before the token is looked up, so it also slows guessing.
- The third demo deal is always Premium, so the demo offer has a package. Token: `CrmStory::OFFER_TOKEN`.

## Deviations

- `crm_deal_offers` also has `created_at` and `updated_at` (`database.md`); street 150 and postcode 10 characters instead of 200 and 20, as the invoice.
- The deal page runs 10 statements in test terms, 8 before.

## Carried forward

- The public FAQ of the price page says a notice period of «1 Monat», the offer «30 Tage»: for the CTO.
- After a refused form the browser's address is the POST route, so an inline edit there does not refresh the panel; sending the old text is then refused as stale. Not scheduled.
- Not scheduled, minor: on a short phone a refused form hides the message field's error below the fold (`dialog-open.js`, shared by every dialog); `chk_crm_deal_offers_package` is not pinned to the enum in `CrmVocabularyChecksTest`; `OfferState` and `OfferGap` have `labelKey()` instead of `TranslatableInterface`; a comment in `EmailMergeQuery` still says a deal has no mail step; on a lost deal the unreplaced offer keeps the pill «offen»; a click on the link in the preview leads to a 404, because the address is filled in at sending; «E-Mail» breaks at its hyphen at 390 px on the public page.
- Deploy: read `docs/operations.md` § Offers (#119) first; the migration stops if a template is already named «Angebot mit Link».

## Verification

- In headless Chrome, as Mitarbeiter: sent an offer, opened the link without a login (200), sent again, first link 404, second 200; mail read in Mailpit.
- Panel and dialog at 390, 1280 and 1440 px as admin and Mitarbeiter, public page and 404 at 390 and 1440 px, each also by keyboard: no overflow. After sending, the page reloads and the focus is on the document, not on the button.
- Lighthouse (performance / accessibility / best practices): public page 100 / 100 / 100, deal page 99 / 100 / 100. vnu: no errors on either page.
- Not checked: a real phone, a real mail client, a screen reader, that a 429 page in production holds no token.
- `make lint` (four parts), `make admin-test`: pass. New and touched tests pass through `make test-parallel`.
- After the review `DealOfferTest` also proves: a Mitarbeiter sees each offer's amount and no sum, the panel names the sender and both dates, and each gap alone is named and refused. `DealOfferTest` and `DealOfferQueryTest` pass (34 tests).
- Left to the CI: `PublicCopyAddressTest`, `AdminRoutesAreProtectedTest`, `ExtensionPointsTest`, `EmailDraftApiTest`, `EmailApiDeliveryFailureTest`, `CompanyRecordTest`, `ApplyDealPackageTest`, `SitemapTest`, `PublicRoutesAreLocalizedTest`, `AssetBudgetTest`, `AdminAssetBudgetTest` and the rest.
- After the merge of #120: a refused offer was taken as the win form; `DealOfferTest` proves that only the offer's dialog comes back. It passes with `DealOfferDeliveryFailureTest`, `DealRecordTest` and `DealWinApiTest` (65 tests).
