# Release report: the sales and invoicing flow (#115 to #130)

1 January 2027, for the owner. Numbers with # are cycles, R- are requirements, G and O are open points of the plan and the owner inbox, D- are decisions in `docs/harness/DECISIONS.md`. The third plan's report is `docs/release-report-v3.md`.

## 1. In short

- The 15 cycles #115 to #129 are on `main` and live. This last one, #130, lands with the pull request that brings this report. It walked the whole sale in the browser, fixed what was small and built nothing new.
- All six flows of the scope work with the demo data, as a Mitarbeiter, as an admin and as the venue. All nine "Done means" lines pass. All 25 requirements are built.
- The walk found one real fault: after a refused «Angebot senden» or «Gewonnen», the next logged contact sent the refused form a second time. It is fixed.
- Waiting for you: the phone check of the offer page (you have the steps) and a look at the three texts in section 6.
- Not tried by anybody: a transfer to the real Bexio from this flow. The walk used the built-in stand-in.

## 2. The flows

Walked on 1 January 2027 on freshly seeded demo data, in headless Chrome at 1280 and 1440 px, the public offer page also at 390 px.

| Flow | Result |
|---|---|
| A The sale | Works. One dialog on the Location makes the deal; a logged call moves it to «Kontaktiert»; «In 3 Tagen» makes one task; «Angebot senden» moves it to «Angebot gesendet». |
| B The yes by link | Works. The venue confirms without a login. Sales has the task, the notification in the bell and the e-mail; the admin has «Rechnung stellen»; the deal waits for activation; the Eintrag is unchanged. |
| C The yes by e-mail | Works. Dragging the card to «Gewonnen» opens the dialog, with the same result as in B. Sales gets no mail about a deal it won itself. |
| D Invoice | Works. The form holds the price and the address from B. Transferred to the stand-in, never to Bexio. |
| E Activation | Works, done as a Mitarbeiter: 13 months from 1 January 2027 end on 1 February 2028. The public page shows the badge «Premium». |
| F Renewal | Works. The notice arrives, the admin's task is due on the cancel deadline, «Kündigung erfassen» closes it and writes «Paket zurückstufen». A contract nobody cancelled rolled on once, and a second run changed nothing. |

## 3. "Done means", the nine lines of the scope

| Line | State | Remark |
|---|---|---|
| DM 1 A deal in one dialog, no CHF sums for sales | Pass | A Mitarbeiter sees the value of a single deal, which R-123 allows, and no sum, no invoice and no invoice status on any screen walked. |
| DM 2 Offer mail with package, price, term, link | Pass | |
| DM 3 The link confirms, everybody is told, the package is unchanged | Pass | The bell was clicked: one click opens the deal and clears the count. |
| DM 4 A second deal won by hand | Pass | |
| DM 5 The invoice form is filled in | Pass | |
| DM 6 13 months | Pass | |
| DM 7 Notice, task, cancellation | Pass | |
| DM 8 Every phase at 1280 px, drag to «Gewonnen» | Pass | |
| DM 9 Every phase with one click | Pass | «Verloren» and «Gewonnen» open their dialog first, because they need a reason or a price. |

## 4. The requirements

"Done" means built, reviewed and on `main`.

| ID | Requirement | Cycle | State |
|---|---|---|---|
| R-114 | Five phases, «Verhandlung» goes | 115 | Done |
| R-115 | Every phase by hand, on the board and on the deal page | 115, 116, 120 | Done |
| R-116 | Any first contact moves «Neu» to «Kontaktiert» | 115 | Done; a note is no contact and moves nothing (G27) |
| R-117 | A deal starts in one dialog | 117 | Done |
| R-118 | The price is typed, before VAT | 117 | Done, no list prices (G24) |
| R-119 | «Angebot senden» with template, preview and link | 119 | Done |
| R-120 | Public confirmation page, 180 days | 119, 124 | Done with six optional fields (G23). A confirmed link stays open for good, so the venue finds its confirmation again |
| R-121 | A confirmation wins the deal and tells sales in three ways | 118, 124 | Done |
| R-122 | Winning by hand in one dialog | 120 | Done. Replies to an offer go to hallo@hochzeitslocation.ch, not to a mailbox per person: your decision (O-24) |
| R-123 | A Mitarbeiter sees a deal's value, no sum, no invoice | 120, 121, 128 | Done |
| R-124 | The invoice form is filled in from the deal | 126 | Done |
| R-125 | The list «Gewonnen, noch nicht aktiviert» | 125 | Done; an old won deal without an Eintrag is not on it, see section 6 |
| R-126 | «Paket aktivieren» with start and months | 125 | Done |
| R-127 | The term belongs to the activation | 125 | Done |
| R-128 | A term rolls on unless cancelled | 129 | Done. It rolls only while the Eintrag still has the package |
| R-129 | «Verlängerungen» and «Hinweis senden» | 127 | Done |
| R-130 | The admin's task, «Kündigung erfassen», «Verlängern» goes | 127, 129 | Done; a cancellation can be recorded from 60 days before the end (D-088) |
| R-131 | A board that fits 1280 px | 128 | Done |
| R-132 | Cards say what is next, «Meine Deals», filters at once | 128 | Done; a deal without «Zuständig» shows only under «Alle» |
| R-133 | Phase bar on the deal page | 116 | Done |
| R-134 | Contacts with phone and e-mail | 116 | Done |
| R-135 | «Nächster Schritt?» after a contact | 122 | Done |
| R-136 | A dashboard for the sales day | 121 | Done |
| R-137 | One timeline filter, warm texts, «Status» | 122 | Done |
| R-138 | The menu as a drawer at 390 px | 123 | Done |

The two rules across all cycles hold. No step of sales starts a step of administration or the other way round (S36). Nothing from the list "Not building" was built (S31).

## 5. Fixed in this cycle

Found in the browser:

- A refused offer or win could be sent a second time by the page's own reload. Every reload of a deal page now only reads.
- The board's dialog «Gewonnen» did not explain the mark for required fields.

Found by comparing the cycles:

- A deal that leaves «Gewonnen» takes its open «Rechnung stellen» with it, so nobody invoices a sale that was taken back. An open «Rechnung für Verlängerung» is closed.
- «Verlängerungen» no longer offers «Hinweis senden» for a contract that will not renew because its Eintrag has another package. The row stays and says why.
- A contract that was replaced by a later one on the same Eintrag never comes back to life (F-1, D-090). Only a contract whose package the Eintrag has can replace another, so a shorter Premium goes on beside an older Standard.
- The thank-you page promised a mail «sobald es online ist» that nobody sends. The sentence is gone.
- One word for the price (the dialogs that start and win a deal keep the short «Preis»), one set of texts for «Deal verloren?», the hint on required fields in five more dialogs, and the empty line of a dashboard card that spoke of all deals.
- Without a visible effect: one shared rule for who receives a templated mail, unused code removed, wrong comments, the module rules and the runbook corrected, four screens with a test that a Mitarbeiter sees no sum.

## 6. For people

**To do**

- **A real phone, pending:** the offer page `/angebot/…`. You have the steps.
- **G29, the texts.** Please read them once. An admin changes the two mails under «E-Mail-Vorlagen»; the term is one line in the code. The mails say «Sie», as the other CRM mails do; the page behind the link says «du», as the site does.

Offer, template «Angebot mit Link», subject «Unser Angebot für {venue.name}»:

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

The term, in the mail and on the page: «12 Monate ab der Aktivierung. Danach verlängert sich das Paket jeweils um weitere 12 Monate, kündbar bis 30 Tage vor Ablauf.»

The thank-you page: «Dein Angebot ist bestätigt. Die Rechnung schicken wir dir per E-Mail. Wir schalten dein Paket frei.»

Renewal, template «Hinweis zur Verlängerung», subject «Verlängerung Ihres Eintrags {venue.name}»:

```
Guten Tag {contact.first_name}

Die Laufzeit Ihres Eintrags {venue.name} endet am {contract.end}. Ohne Ihre Kündigung verlängert sie sich:

- Neue Laufzeit: {contract.next_term}
- Preis: {contract.price} zzgl. MwSt.
- Kündbar bis: {contract.cancel_until}

Möchten Sie alles so weiterführen, müssen Sie nichts tun. Möchten Sie kündigen oder haben Sie Fragen? Antworten Sie einfach auf diese E-Mail.

Freundliche Grüsse
```

**Settled by a default; say so if you want it otherwise**

| ID | Question | As built |
|---|---|---|
| G23 | The confirmation page in detail | Six optional fields. One more is a small change, without a migration |
| G24 | List prices | None, sales types the price |
| G25 | «Verhandlung» | Dropped |
| G26 | Rolling on | Every night, by the contract's own length; the package stays |
| G27 | Venues that only get the newsletter | A note on the deal |
| G28 | The price at renewal | The price of the running term, can be changed before sending |

**Settled**

- G30, the count before #115: read in the deploy of 1 January 2027, 14:43. One deal in «Verloren», every other phase empty, so no deal moved. The query is in `docs/operations.md` § Deal phases (#115).
- O-24, the reply address: closed. It stays hallo@hochzeitslocation.ch, because everybody works in that mailbox.
- O-21, the notice period: closed. The public text «1 Monat vor Ablauf» and the «30 Tage» of offer and notice both stay.

**Three counts, if older deals are ever imported.** They only read. A session runs them, as in `docs/operations.md` § Deal phases (#115), step 1.

```sql
-- won deals without an Eintrag: not on the waiting list; link an Eintrag first, then activate
SELECT count(*) FROM crm_deals WHERE stage_code = 'won' AND venue_id IS NULL AND contract_end_on IS NULL;
-- open deals without «Zuständig»: on nobody's board, only under «Alle»
SELECT count(*) FROM crm_deals WHERE stage_code IN ('new', 'contacted', 'offer') AND owner_id IS NULL;
-- two won contracts on one Eintrag: of those whose package the Eintrag has, only the one that ends last renews
SELECT venue_id, count(*) FROM crm_deals
WHERE stage_code = 'won' AND venue_id IS NOT NULL AND contract_end_on IS NOT NULL
GROUP BY venue_id HAVING count(*) > 1;
```

## 7. The deploy

From `docs/harness/STATE.md` of 1 January 2027:

- #115 to #129 are live. The last of these deploys ran at 16:39 (run 53159413261 at `cc816835`), green, `/health` ok.
- The dry run of the nightly roll on production said «0 contracts to roll», so the first night changes nothing.
- #130 is not live before it lands. It has no migration and no new setting, and needs no count first. The CTO deploys it after the landing.

## 8. Not scheduled

Known, small, and left as they are. The CTO decides whether one becomes a cycle.

**Found by this cycle**

- **Public venue page, from 1024 px:** the heart in the button «Location merken» cannot be seen, because it has the button's own colour. Not part of this plan; one line of CSS (`assets/styles/venues/detail/_actions.scss`, the icon has to take the button's text colour). Worth doing first.
- The timeline shows a sent mail as it was typed, so the offer's link appears in its raw form, `[Angebot ansehen …](…)`.
- «Rechnung stellen» from the package card of an Eintrag goes to the Location's owner, who may be a Mitarbeiter without access to invoices. A won deal's task always goes to an admin. R-127 keeps the card as it is (D-089).
- An open «Rechnung für Verlängerung» stays as it is when somebody changes the contract's end afterwards.
- A deal that left «Gewonnen» and is won again gets no second «Rechnung für Verlängerung»; reopen the closed task by hand.
- S-7: the board's dialog «Gewonnen» shows no «CHF» in front of the price; the one on the deal page does.
- «MwSt.» on the new screens and mails, «MWST» on older ones. Long e-mail addresses break in the middle in the side column. A message at the top right covers the bell until it goes.
- S-12: `docs/product.md` is out of date in lines 3, 7, 18, 29, 35, 38 and 76. It belongs to the product owner.

**From the cycles' own outcome files** (`docs/outcomes/`)

- #115: nothing open.
- #116: the reason of a lost deal that was reopened is kept and shown nowhere.
- #117: after a refusal on «Deals», the focus needs one Tab to reach the dialog.
- #118: nothing open.
- #119: in the preview the offer's link leads nowhere, because the address is made at sending; on a lost deal the last offer still says «offen».
- #120: three cases of the win form have no test; after a cancelled drag the focus is on the page, not on the card.
- #121: an overdue deal task stands in three dashboard cards.
- #122: the field for an own date can be just below the fold on a low screen.
- #123: the manager portal `/konto` keeps its stacked menu on a phone; Tab can leave the open drawer.
- #124: nothing open.
- #125: some panel states of a won deal have no test of their own.
- #126: saving the invoice does not tick off «Rechnung stellen», as planned.
- #127: on a phone the button «Hinweis senden» is right of the first view; the table scrolls.
- #128: on Windows an arrow key on a closed filter reloads the page at each step.
- #129: a cancellation that arrives more than 60 days before the end is kept as a task until the contract is on the list (D-088).
