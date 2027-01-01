# #124 offer-confirmation — outcome (2027-01-01)

## Delivered

A venue opens the personal link of its offer (`/angebot/<token>`), fills in what it wants of six optional fields (company, street, postcode, town and e-mail for the invoice, a remark) and presses «Angebot bestätigen», without a login. In one transaction the offer is confirmed with its answers, the deal is won with the offer's package and price, the timeline gets the entry «Angebot bestätigt» with the answers, and the deal's sales person gets a task due today and a notification; winning the deal gives the admin the task «Rechnung stellen», as since #120. After the commit the sales person gets a mail. The page then thanks the venue, for as long as the link exists. The panel «Angebot» of the deal page shows the time and the answers. The venue's package does not change: activation is #125.

## Interfaces

- Route `crm_offer` `/angebot/{token}`: now GET and POST. 303 to itself after confirming, and for a second POST; 422 with errors; 429 over the limit; 404 for every dead link, as before. No answer sets a cookie.
- Command `Crm\Command\ConfirmDealOffer(offerId, answers)`; its handler returns `OfferConfirmationNotice`, or null when the offer was confirmed before, and throws `OfferNotValid` (gone, replaced, expired, lost deal).
- `Crm\Mailer\OfferConfirmationMailer::send(OfferConfirmationNotice)`: the mail to sales.
- `Crm\OfferConfirmationFields::all()`: the one list of fields, each a `ConfirmationField`; the enum `OfferConfirmationField` holds the six.
- `WinDeal::$actingUserId` and the actor of `DealStageMove` may be null (nobody on staff acted).
- Read models: `PublicOffer` has `id` and `confirmed`; `DealOfferRow` has `confirmedAt` and `confirmation`.
- Timeline type `offer_confirmed`, position 9, priority 55. Migration `Version20270101144607` adds that one row.
- Rate limiter `offer_confirm`: 5 per hour per client IP, used up only by a valid form.

## How to use it

- **Another question for the venue:** one case in `src/Crm/ValueObject/OfferConfirmationField.php` and one label. Form, JSON, timeline entry and panel follow.
- **Reading the answers (#126 does):** `crm_deal_offers.confirmation` is JSON keyed by the values of `OfferConfirmationField`; an empty field has no key. Walk `OfferConfirmationFields`, because the JSON keeps no order.
- **Trying it:** after `make seed`, `/angebot/` plus `CrmStory::OFFER_TOKEN` is an open offer. Once confirmed it stays confirmed until the next `make db-fresh && make seed`.

## Texts for the owner

- Form: «Angebot bestätigen» · «Alle Angaben sind freiwillig. Ohne Rechnungsadresse verwenden wir die Adresse, die wir von dir haben.» · «Wir nutzen deine Angaben für die Rechnung und dein Paket. Datenschutz»
- Errors: «Bitte prüfe deine Angaben.» · «Zu viele Versuche. Bitte warte eine Stunde und versuch es dann nochmals.»
- Thanks: «Vielen Dank! Dein Angebot ist bestätigt. Die Rechnung schicken wir dir per E-Mail. Wir schalten dein Paket frei und schreiben dir, sobald es online ist.»
- Mail to sales, subject «{Firma} hat das Angebot bestätigt»: «{Firma} hat das Angebot bestätigt. Der Deal ist gewonnen. Um die Rechnung kümmert sich die Administration. Zum Deal: {Link}». The notification is its first sentence.
- Back office: task and entry «Angebot bestätigt», filter «Bestätigte Angebote», panel «Bestätigt am {Datum}, {Zeit}».
- `/datenschutz`: «Wenn du über einen persönlichen Link ein Angebot von uns bestätigst, speichern wir den Zeitpunkt und deine Angaben: Firma, Adresse und E-Mail-Adresse für die Rechnung sowie deine Bemerkung, falls du sie angibst. Wir nutzen sie, um die Rechnung zu stellen und dein Paket freizuschalten.»

## Decisions

- **A deal won by hand before the venue confirms keeps its package and price** (S36), so they can differ from the confirmed offer's. The invoice takes the deal's (#126). Undo: dispatch a correction in `ConfirmDealOfferHandler`.
- **A confirmed link does not expire,** so the venue finds the thanks again. Undo: the condition in `PublicOfferQuery`.
- **Not audited:** nobody on staff acts; the timeline entry is the record, and winning the deal is audited by itself.
- **The mail goes out after the commit.** If it fails, the log has the deal's id, and the confirmation, task and notification stay.
- **The mail names no invoice task,** so the text is also true for a deal that was won by hand.
- **No demo row with a confirmed offer.**

## Deviations

- One `overflow-wrap` line on `.crm-side__text` in `crm/_record.scss`: a long word in an answer ran out of the card. The plan allowed for it.

## Carried forward

- Nothing is open for a later cycle. Deploy: one additive row, the old code runs on it, no runbook.

## Verification

- After the rebase onto #126: `make cs-fix`, the four parts of `make lint` and `make admin-test` green. The cycle's new and changed test classes in parallel mode: 401 tests, green.
- The whole flow in headless Chrome with JavaScript off, on a fresh seed: deal won, answers on panel and timeline, both tasks, the notification, one mail; all rows of `venues` unchanged; a second POST changed nothing.
- With #126: after confirming over HTTP, the deal's invoice form holds the five answers and the deal's package and price.
- Open, with an error, and confirmed at 390, 1280 and 1440 px, and by keyboard; the panel at the same widths as admin and as Mitarbeiter. vnu: no errors on the open page, the confirmed page and the deal page.
- Lighthouse (mobile), two runs each: open 99 and 99, confirmed 99 and 99, `/datenschutz` as control 98, 99 and 99; accessibility and best practices 100. SEO 58 is the `noindex`. Earlier runs of 78 and 83 came from a busy machine.
- CI of the pull request on d2fb9368: all 11 checks green, the whole suite and the byte budgets among them.
- Review, on the lane's stack with a fresh seed: four POSTs at the same moment gave one entry, one task, one notification and one mail; an expired, a replaced and a lost offer answered 404 and wrote nothing; a deal already won kept its price and its one «Rechnung stellen». Neither the token nor an answer is in the PHP log (at debug level) or in the audit table. Not looked at: the web server's access log, which normally holds the address of every request.
- Pending for a human: the public page on a real phone.
