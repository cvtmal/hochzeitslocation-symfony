# Hochzeitslocation: scope of the sales and invoicing flow

_Written 2027-01-01 from an analysis of the deal screens and an interview with the repository owner (Damian). It says what is to be built next in the back office's CRM. The scope before it (the issue batch, R-53 to R-108) is `docs/scope.md`; R-109 to R-113 are worded in `docs/rpi-cycles-v3.md` (S32 to S35). What the product does today is in `docs/product.md` and the module notes in `.claude/rules/` (`module-crm.md`, `module-billing.md`)._

**Reading notes.**

- The requirements continue the numbering and start at **R-114**.
- Screen words are German and in «guillemets». A **Location** is the CRM company, an **Eintrag** its venue on the website, a **deal** one sale of a package to a Location.
- "Sales" is a person with the role «Mitarbeiter». "Admin" is the role with billing rights. "A back-office user" is either.
- Where this document and the code differ, this document says what is wanted; the plan decides how to get there.

## Problem

The deal flow of the CRM (cycle #28) is a copy of HubSpot's default pipeline and was never fitted to how packages are sold here. Sales people are not technical and deal with a lot of rejection; the back office should be simple and friendly to them. Today:

1. **The flow does not match the real sale.** The phases («Neu», «Kontaktiert», «Angebot», «Verhandlung», «Gewonnen», «Verloren») include a negotiation step that does not exist, and nothing in the back office sends an offer or takes the venue's yes.
2. **Winning and activating are mixed.** The board asks at «Gewonnen» whether to apply the package to the Eintrag; the deal page moves to «Gewonnen» with a select and a save button and asks nothing. The action «Paket anwenden» is in the «Aktionen» dropdown. If it is skipped, the Eintrag keeps its old package and no task «Rechnung stellen» is written, because that task is written only when a paid package is set on an Eintrag.
3. **The contract term sits on the deal and is typed by sales**, while in reality administration decides when a listing goes live and for how long. Without a «Vertragsende» there is no renewal reminder. «Verlängern» creates a new deal in «Neu», although contracts renew by themselves.
4. **The board never shows the whole pipeline.** Six columns of 292 px need 1,812 px; the board area is 968, 1,127 and 1,216 px on 1280, 1440 and 1728 px screens. «Gewonnen» and «Verloren» are always off-screen.
5. **Nothing says what to do next.** A card shows name, package, value and close date; no next task, no last contact, no time in the phase. The dashboard has no deal widget.
6. **The deal page is heavy.** The phase is a select, an always visible «Verlustgrund» select and a save button. The contacts show name and role only, although phone and e-mail are stored. Nine filter tabs wrap onto two rows above five composer tabs, and four quick-action icons repeat the composer tabs.
7. **Creating a deal takes two pages**, the name is mandatory (the help text suggests «Premium 2027», so every card has the same title), and «Zuständig» defaults to «Niemand».

## Users

| Who | Role | Does |
|---|---|---|
| Sales person | «Mitarbeiter» | Contacts venues, sends offers, records the yes, sets the next step. Sees deal values, no sums, nothing of billing. |
| Admin | Admin | Creates and sends invoices (Bexio), sends payment reminders, sees the figures. |
| Any back-office user | either | Activates a sold package on the Eintrag and sets its term; sends the renewal notice. |
| Venue (location manager or owner) | none, no login | Gets the offer by e-mail and confirms it through a link, or answers by e-mail. |

At most two people work in the back office at a time, on a desktop browser. The owner does not sell.

## Requirements

### The sale

- **R-114 Phases.** The phases of a deal are «Neu», «Kontaktiert», «Angebot gesendet», «Gewonnen», «Verloren». «Verhandlung» goes (Q-1). Existing deals in «Angebot» move to «Angebot gesendet», deals in «Verhandlung» too.
- **R-115 Every phase can be set by hand.** A sales person can move a deal to any phase at any time, on the board and on the deal page, whatever the automatic moves below did. «Verloren» asks for the reason, as today. No deal is ever set to «Verloren» by the system, and there is no fixed follow-up rhythm.
- **R-116 First contact is not always a call.** A contact can be a call, an e-mail or a meeting; some venues are reached by e-mail only and some only get the newsletter. No screen text and no step may assume a call. Logging the first contact of any kind on a deal in «Neu» moves it to «Kontaktiert».
- **R-117 Starting a deal.** Sales only sells to venues that already have an Eintrag. A deal is started from its Location in one dialog, and from «Deals» with a Location search in the same dialog: Location, package (Standard or Premium), price. The name is generated (package and year) and can be changed later. «Zuständig» is the person who creates it. There is no second page.
- **R-118 Price.** The price of a deal is typed by sales, before VAT. There is no list price yet (Q-2) and no rule for discounts: sales decides alone.
- **R-119 Offer e-mail.** From a deal, sales sends the offer with one action «Angebot senden»: an e-mail from an editable template to a contact of the Location, holding the package, the price, the term in words and a personal link to confirm. Sales sees the e-mail before it goes and may change the text. Sending needs a package, a price and a recipient, and says which one is missing. Sending moves the deal to «Angebot gesendet» and shows on the deal when the offer went and to whom. An offer can be sent again; the earlier link stops working.
- **R-120 Confirmation page.** The link opens a public page without login that shows the venue, the package, the price before VAT and the term. The venue confirms with one button. Before confirming it may give an invoice address (company name, street, postcode, town, invoice e-mail) and a remark; all of these are optional (Q-3). After confirming, the page says thank you and what happens next; opening the link again shows that the offer is confirmed. The link works for 180 days from sending (Q-4). A link that is replaced, expired or belongs to a deal that is lost or deleted shows a friendly page with how to reach us, never an error.
- **R-121 What a confirmation does.** Confirming sets the deal to «Gewonnen», stores what the venue entered on the deal, writes it into the deal's timeline, and tells the deal's sales person in three ways (Q-5): a task due today on the deal, a notification in the back office that they see on their next page, and an e-mail to their own address that names the Location and links to the deal. It then does everything R-122 does.
- **R-122 Winning by hand.** Some venues answer the offer by e-mail in their own words; that e-mail lands in the sales person's own mailbox. Sales then presses «Gewonnen» on the deal or the board and confirms package and price in one dialog, the same dialog in both places. «Gewonnen» by any way writes one task «Rechnung stellen» for an admin, linked to the deal, due the same day, and puts the deal on the list of R-125. It never changes the Eintrag.
- **R-123 Sales and money.** A «Mitarbeiter» sees the value of a deal. They see no sums on the board or the dashboard, no invoice, no invoice status, and cannot create an invoice. This is today's rule (S33) and stays.

### Administration: invoice and activation

- **R-124 Invoice at the yes.** An admin creates the invoice from the task or from the deal. The form is prefilled from the deal (package, price) and from the invoice address of R-120 when the venue gave one, otherwise as today. The invoice does not wait for the activation and the activation does not wait for the payment. Reminders for unpaid invoices stay with the admin and Bexio; sales gets no task for them and no package is switched off automatically.
- **R-125 Waiting for activation.** Won deals whose package is not on the Eintrag yet are shown in one list that every back-office user sees («Gewonnen, noch nicht aktiviert»), and the deal itself shows that state.
- **R-126 Activation.** Any back-office user activates a sold package with the action «Paket aktivieren», on the deal and from the list: it sets the deal's package on the Eintrag and records the term. The user sets the start (default today) and the length in months (default 12; any other length, for example 13, for a customer we treat differently); the end follows from both. Nothing else activates a deal's package: not «Gewonnen», not the invoice, not the payment.
- **R-127 The term belongs to the activation.** Start and end of a contract are no longer typed on the deal by sales. Deals that hold a «Vertragsbeginn» and «Vertragsende» today keep them as their term. The term can be corrected later by a back-office user. Setting a package on an Eintrag outside a deal (the CMS card «Paket») keeps working as today, including its task «Rechnung stellen»; activating through a won deal writes no second invoice task.

### Renewal

- **R-128 Contracts renew themselves.** A term that ends continues by the same length unless the venue cancelled. The cancel deadline is 30 days before the end.
- **R-129 Renewal notice.** Contracts that end soon are shown in one list (today's «Verlängerungen», 60 days ahead). A back-office user decides when the notice goes out and presses «Hinweis senden» on a contract: an e-mail from an editable template to the Location's contact with the end date, the cancel deadline, and the next term and price. The list shows when the notice went. No notice is sent by the system on its own.
- **R-130 After the notice.** Sending the notice writes a task for an admin, «Rechnung für Verlängerung», due on the cancel deadline. A back-office user can record a cancellation on the contract («Kündigung erfassen»); the contract then ends on its end date, the invoice task is closed, and a task «Paket zurückstufen» is written for the end date. Without a cancellation the term rolls on at its end (Q-6). Today's «Verlängern», which creates a new deal in «Neu», goes.

### The screens sales works on

- **R-131 Board that fits.** On a 1280 px screen and wider, all open phases are visible without scrolling sideways, and «Gewonnen» and «Verloren» can be reached by a drag without scrolling. The hint on how to move a card is gone or at the top.
- **R-132 Cards that say what is next.** A card leads with the Location's name and shows package, value, the next open task with its due day or «Kein nächster Schritt», and how long the deal has been in its phase. A due day or expected close in the past is marked. The board opens on «Meine Deals»; a filter applies when it is changed, without a button.
- **R-133 Phase bar on the deal page.** The phases are a row of steps; one click sets a phase. «Gewonnen» and «Verloren» are buttons; the reason for «Verloren» is asked in a dialog and shown nowhere else. The select, the «Verlustgrund» field and «Phase speichern» go.
- **R-134 Contacts within reach.** The deal page shows each contact of the Location with phone and e-mail as links.
- **R-135 Next step.** After a logged contact, the deal offers «Nächster Schritt?» with one-click choices (morgen, in 3 Tagen, nächste Woche, own date) that create the follow-up task for the sales person. It can be skipped.
- **R-136 Dashboard for sales.** The dashboard shows a sales person their day: their deal tasks due today and overdue, their deals without a next step, their deals longest in a phase, and how many deals they won this month (a count, no CHF for a «Mitarbeiter»).
- **R-137 Less noise.** The timeline's nine filter tabs become one filter, and the quick-action icons no longer repeat the composer tabs. Empty states and dialogs speak in a warm, plain tone (for example the lost dialog and «Noch keine Aktivitäten»). The Location's «Phase» is called «Status», so «Phase» means the deal's phase only.
- **R-138 Back office on a phone.** At 390 px the menu is a drawer that opens on demand, so a page starts with its content. Today the whole menu is stacked above every page.

## Flows

**A. The sale.** Sales opens a Location with a free Eintrag → «Deal» → dialog: package, price → the deal is in «Neu», owned by them. They contact the venue (call, e-mail or meeting), log it → «Kontaktiert», pick a next step. «Angebot senden» → preview → send → «Angebot gesendet».

**B. The yes by link.** The venue opens the link → sees package, price and term → may add an invoice address and a remark → confirms → thank-you page. The deal is «Gewonnen», sales has a task, a notification in the back office and an e-mail, an admin has «Rechnung stellen», the deal is on «Gewonnen, noch nicht aktiviert».

**C. The yes by e-mail.** The venue answers in its own words. Sales presses «Gewonnen» → dialog → the same three things happen as in B.

**D. Invoice.** The admin opens «Rechnung stellen» → the prefilled invoice → saves and transfers it to Bexio. Reminders from there.

**E. Activation.** A back-office user opens «Gewonnen, noch nicht aktiviert» → «Paket aktivieren» → start (today), length (12 months) → the Eintrag shows the package on the website, the contract has its term.

**F. Renewal.** A back-office user opens «Verlängerungen» → «Hinweis senden» on a contract → the venue has the e-mail, the admin a task due on the cancel deadline. The venue cancels: «Kündigung erfassen». Otherwise the term rolls on and the admin invoices the next one.

## Smallest version

Agreed by the owner on 2027-01-01. Flows A to E: R-114 to R-127, and of the screens R-133 and R-134. That alone replaces the HubSpot copy with the real sale. The renewal (R-128 to R-130) can land after it, because no contract sold this way ends within a year, and the screens R-131, R-132 and R-135 to R-138 are independent of both.

## Non-goals

- No newsletter sending from the back office, and no newsletter list.
- No reading of a mailbox: a venue's reply by e-mail is recorded by hand.
- No list prices, price rules or discount approval (Q-2).
- No signed contract, no PDF offer, no e-signature.
- No online payment, and no switch-off for unpaid invoices.
- No deal from a «Paketanfrage» or from a new registration: sales is outbound.
- No automatic follow-up mails or automatic «Verloren».
- No new role and no new right for «Mitarbeiter».

## Constraints

- German only on these screens and in these e-mails; «du» or «Sie» as the existing CRM templates have it.
- `CLAUDE.md` and `.claude/rules/` hold for every cycle: modules and their allowed dependencies, commands through `command.bus`, hand-written migrations with a `down()`, the three validation layers, the Vue islands only where a screen needs them.
- Winning (sales) and activating (administration) are two domains: code and screens keep them apart, and neither calls the other's write path.
- The confirmation page is public: it sets no cookie, is not indexed, is rate-limited like the other public forms, and its link cannot be guessed. Production data exists: every migration carries today's deals, phases and contract dates over.
- Keep it simple: at most two back-office users, no concurrency engineering beyond what the deal handlers have, no privacy machinery.
- Invoices go through the `Billing` port as built in #110 to #113; nothing here calls Bexio another way.

## Stack

Fixed: the existing application (Symfony 7.4, PHP 8.5, PostgreSQL 18, Twig, the Vue islands of `admin-ui/`). No new Composer or npm package is expected.

## Done means

The owner checks, on the dev stack with the demo data:

1. A sales login creates a deal from a Location in one dialog and sees no CHF sums anywhere.
2. «Angebot senden» puts an e-mail into Mailpit with package, price, term and a link; the deal is in «Angebot gesendet».
3. The link opens without login, takes an invoice address, and confirms. The deal is «Gewonnen», sales has a task, a notification in the back office and an e-mail in Mailpit, an admin has «Rechnung stellen», the Eintrag's package is unchanged.
4. A second deal is won by hand with the same result.
5. The admin's invoice form holds the price and the address from step 3.
6. «Paket aktivieren» with 13 months sets the package on the Eintrag and an end date 13 months after the start.
7. «Hinweis senden» on a contract that ends soon puts the notice into Mailpit and writes the admin's task; «Kündigung erfassen» closes it.
8. On a 1280 px screen the board shows every phase, and a card can be dragged to «Gewonnen».
9. Every phase can be set by hand from the deal page with one click.

## Open questions

Q-4 and Q-5 are answered by the owner (2027-01-01) and settled. Each of the others has a default; the plan builds the default unless the owner answers otherwise.

- **Q-1 «Verhandlung».** Default: dropped, because discounts need no approval.
- **Q-2 List prices.** Default: none; the price is typed. A price per package can be added later as a setting that prefills the field.
- **Q-3 The confirmation page in detail.** The owner said details will follow. Default: the fields of R-120, all optional, no upload, no choice of another package, no terms checkbox.
- **Q-4 How long an offer link works.** Answered: 180 days from sending; after that the page asks the venue to get in touch.
- **Q-5 How sales learns of a confirmation.** Answered: all three, a task due today on the deal, a notification in the back office, and an e-mail to the sales person. The back office has no notifications today; the plan decides their smallest form (one place in the shell that shows unread ones and marks them read).
- **Q-6 Rolling on.** Default: a nightly job moves the term on by its length on the end date when no cancellation is recorded, and the package stays.
- **Q-7 Newsletter-only venues.** Default: sales logs it as a note on the deal; no «Newsletter» contact type.
- **Q-8 Price at renewal.** Default: the notice names the price of the running term; a back-office user can change it before sending.
