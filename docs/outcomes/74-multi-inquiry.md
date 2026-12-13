# #74 multi-inquiry — outcome (2026-12-13; R-34, Mentor T-49)

## Delivered
A couple can ask up to 10 Locations at once. `/anfrage?nr[]=…` lists the chosen venues (each can be unticked) above the single inquiry's fields; the POST stores one `inquiries` row per venue with a shared `batch_id`, sends each venue its own mail through the existing `SubmitInquiry` / `DeliverInquiry`, and sends the couple one confirmation naming all venues instead of one copy each. Two ways in, both without JS: a checkbox "Auswählen" on every card of `/locations`, the landing pages and near-me, with a bar "Ausgewählte anfragen" under the results; and "Alle anfragen" on `/merkliste`. More than 10, unknown, unpublished or non-accepting venues are refused with a message, never dropped silently; the limiter counts a batch once. The single form on `/location/{slug}` is unchanged (its rows keep `batch_id` NULL). `/datenschutz` names the batch purpose.

## Interfaces
- Routes (`Inquiries\Controller\InquiryBatchController`): `inquiry_batch` GET `/anfrage` (`PublicCache::page()`, `X-Robots-Tag: noindex`, reads no cookie); `inquiry_batch_submit` POST `/anfrage` (`private, no-store`, noindex; 303 on success, 422 refusal, 503 venue mail failed); `inquiry_batch_sent` GET `/anfrage/gesendet?nr[]=…[&fehlt[]=…]` (signed URL, invalid signature 404, `PublicCache::page()`, noindex).
- Table: `inquiries.batch_id UUID NULL` + partial index `idx_inquiries_batch_id … WHERE batch_id IS NOT NULL` (`migrations/Version20261213073507.php`; mapped on `Inquiry` for `SchemaInSyncTest`).
- Commands: `SubmitInquiry` gains optional `batchId`; new `ConfirmInquiryBatch(list<string> $inquiryIds)` → `ConfirmInquiryBatchHandler` → `InquiryMailer::sendBatchConfirmation()` (template `inquiries/email/guest_batch.html.twig`, subject `email.batch.subject`).
- `Inquiries\ValueObject\VenueSelection::fromRaw(mixed)`, `numbers()`, `hasInvalid()`, `isEmpty()`, `isOverLimit()`, `MAX = 10`.
- `Venues\ReadModel\InquiryTargetQuery::byNumbers(list<int>, string $locale): array<int, InquiryTarget>` (keyed by venue number, in the order asked, published venues with a slug only) (`number`, `id`, `slug`, `name`, `acceptsInquiries`).
- `InquiryFormFactory::createBatch()` beside `create()`; the shared `field` macro moved to `templates/inquiries/_macros.html.twig`.
- Twig: `search/_card` and `search/landing/_card` take an optional `pick_form` (form id); set, they render `label.card__pick` with `input[name="nr[]"][form=…]`. Partial `templates/search/_pick_bar.html.twig` (form `#anfrage-auswahl`, GET to `inquiry_batch`). Merkliste form `#merkliste-anfrage` with hidden `nr[]` per `[data-merkliste-item]`.
- Styles: `assets/styles/search/_pick.scss`, `assets/styles/inquiries/_batch.scss`, a rule in `favorites/_merkliste.scss`.
- Keys: `inquiries` `batch.*`, `email.batch.*`, `form.message_default_batch`; `search` `card.pick`, pick bar keys; `favorites` "Alle anfragen"; `shared` `legal.privacy.inquiry.batch`.

## How to use it
- Link any venue set to `path('inquiry_batch', {nr: [n1, n2]})`; the page does the checks.
- Give a new list of cards a selection: include `search/_pick_bar.html.twig` after the results and pass `pick_form: 'anfrage-auswahl'` to the card partial.
- Group a batch in a report or the CRM by `inquiries.batch_id`.

## Decisions
- Venue numbers travel as plain `nr[]` inputs, not a form field (P1): `InquiryType` and `InquiryData` stay unchanged. Undo: a `CollectionType`.
- A 422 re-render lists only the ticked venues (P2).
- The confirmation page is a signed GET with no personal data, so it is cacheable (P3); `fehlt[]` names venues that became unavailable between check and dispatch (P4 race).
- Order: honeypot → form → selection → fill time → limiter once → `SubmitInquiry`×N → `DeliverInquiry`×N → `InquirySubmitted` per row (one `finally`) → `ConfirmInquiryBatch` → 303. Any venue mail failed → 503 with the form kept and no couple mail yet; `DeliverInquiryHandler` turns a batch row's guest status `skipped` back to `pending` when its venue mail goes out on a retry, so the confirmation still names it.
- `ConfirmInquiryBatchHandler` names only rows whose venue mail is `sent` and guest mail `pending`, claimed in sorted id order.
- Refusals: unknown and unpublished venues share one counted message (`batch.error.unavailable`); only a venue without an inquiry address is named (`batch.error.not_accepting`). GET with > 10 lists all, ticks the first 10, with a notice; at most 100 posted numbers are looked up; numbers above 2147483647 are invalid (`venues.number` is INTEGER, it was a 500).
- Batch mail links are built in the template (`url('venue_show')`), venues passed as `{name, slug}`.
- Checkbox accessible name: "Auswählen" + visually hidden venue name; the box sits right in `.card__top` beside the Merken pill.
- Landing budget (D-031): 58,272–58,382 B gzip with checkboxes (250 lean cards) vs 54,878–55,055 B without; 3,058 B headroom, so no fallback: landing pages keep the selection.

## Deviations
- Lighthouse SEO on `/anfrage` is 66, not ≥ 95: the only failing audit is `is-crawlable`, which `noindex` (D1) fails by design.
- The P8 bar is one partial (`_pick_bar.html.twig`) included by listing, landing and near-me, not three copies; its button is `components/_button` primary.
- Sticky rule is `.listing__results:has(.card__pick :checked) + .pick-bar` (sibling), because near-me has no `.listing` parent.
- Merkliste hidden inputs sit inside each item with `form="merkliste-anfrage"`, so a card removed by JS leaves the selection; CSS hides the form when the list is empty.

## Carried forward
- Ticks do not survive pagination and there is no live "N ausgewählt" counter: needs JS (listing JS 12,943 of 15,360 B). Product backlog.
- CRM view grouping a batch by `batch_id`: not required now; a later CRM cycle.
- Stats per batch: each row already counts as an inquiry through `InquirySubmitted`.
- The landing page has only ~3 KB HTML headroom left (noted in `module-search.md`); the next landing change must measure.
- Minor, not scheduled (screenshot review): "Alle anfragen" shows even when no saved venue takes inquiries (`/anfrage` then names each and shows no form); the empty `/anfrage` hint mentions the Merkliste, which has no single-venue pick; cards of venues without an inquiry address still show "Auswählen" (refused by name on `/anfrage`); no "N ausgewählt" count; at 390 px about 6 px between "Auswählen" and the Merken pill. Review: the outcome's `byNumbers` return type and the missing Mentor number were corrected in review. The round boxes on `/anfrage` follow the filter dialog's round check (`_filter-more.scss`), unlike the native box on cards.

## Verification
- `make cs-fix`, `make lint` 0; `make test` OK (PHPUnit 6841 tests, 74935 assertions; Vitest 34 files); `make perf-check` OK (24 tests); after the meta-description fix `InquiryBatchControllerTest` OK and `make lint` 0 again.
- `make validate-html`: no errors on `/anfrage?nr[]=…`, `/locations` (one existing warning, region tooltip), `/zuerich`, `/in-meiner-naehe`, `/merkliste`, `/datenschutz`; the signed `/anfrage/gesendet?…&fehlt[]=…` checked by hand with vnu (the make target appends `_profile=0`, which breaks the signature): no errors.
- Lighthouse `/anfrage?nr[]=20&nr[]=6`: performance 98, accessibility 100, best practices 100, SEO 66. SEO fails only `is-crawlable`, because the page is `noindex` on purpose (D1); the missing meta description found on the first run (SEO 58) is fixed for `/anfrage` and `/anfrage/gesendet`.
- Browser (headless Chrome over CDP, `localhost:8002`, 390 × 844 mobile and 1440 × 900): `/locations` 48 checkboxes; 3 ticked by keyboard (focus + Space), Tab moves on to the Merken button; bar sticky at the viewport bottom while ticked; Enter on "Ausgewählte anfragen" → `/anfrage?nr[]=38&nr[]=20&nr[]=6`, all 3 ticked; one unticked by Space, form filled, Enter → `/anfrage/gesendet` "Danke! Deine Anfrage ist unterwegs." Mailpit per width: 2 venue mails + 1 couple mail "Deine Anfrage an 2 Locations". `/merkliste` with 2 saved venues → "Alle anfragen" → `/anfrage?nr[]=1&nr[]=29` (both without an inquiry address: each named, no form). Screenshots reviewed by a subagent (`.rpi-tracking/research/2026-12-13/subagents/impl-p8-screens.md`): no layout breakage, `/anfrage` form matches the detail form; its "venue dropped" finding was the script's own untick; minors under Carried forward.
- Pending for a human: a real phone (touch on the 24 px boxes, sticky bar under a mobile browser's toolbar).
