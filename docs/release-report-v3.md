# Release report: the third plan (#88 to #114)

31 December 2026, for the owner. Numbers with # are cycles, R- are requirements, G and O are open points of the plan and the owner inbox.

## 1. In short

- The 21 cycles #88 to #108 are on `main`. This last one, #109, lands with the pull request that brings this report. It walked through the whole site, fixed eleven small defects and built nothing new.
- All seven flows of the scope work with demo data. All 56 requirements are built. Section 4 says where one has a limit.
- What is left is with people: photos for the home tiles, a few answers, and checks on real devices.
- `make lint` is green, and the 10 new or changed tests ran green. The full test suite ran in the checks of its pull request (#77): all 11 are green on `05772da4`. After that commit only documents changed.
- **The deploy follows.** You asked for one deploy when the plan is finished. Nothing of this cycle is deployed. Ten database migrations go with that deploy (nine of the cycles and one of the fix for GH-45), and all of them only add. The one of #93 is live already. No setting on the server changes, and no count on the production database is needed first.
- The last deploy on record (31 December, 18:28) already held #89, #90, #93, #94 and #95. The other 16 cycles are new with the next one.

## 2. The flows

| Flow | Result |
|---|---|
| F-1 A manager enters a location | Works, from the first tile to the published profile, at 390 px and with the keyboard alone. One defect found and fixed: a refused «Veröffentlichen» looked as if nothing had happened. |
| F-2 A manager stops and comes back | Works. The entry opens on the screen that was left. |
| F-3 Staff invite a professional | Works. The mail button on a questionnaire already sent is gone. |
| F-4 The professional answers | Works, also on a second device. A 40 MB video was interrupted twice and went on. The scope speaks of three videos of 400 MB; that size was not tried. |
| F-5 Staff turn a submission into a draft | Works. The take-over publishes nothing. |
| F-6 A Hochzeitstipp from the topic list | Works to its end. The questions become subheadings, and the topic shows «Veröffentlicht». |
| F-7 A couple finds a venue in Google | Works on the site: the description, the profile, and date and guests carried into the inquiry. What Google itself shows can only be seen later. |

## 3. "Done means", the eleven lines of the scope

| Line | State | Remark |
|---|---|---|
| 1 Several regions at once | Pass | GH-20 is closed. |
| 2 «Profi-Empfehlung», «Experten-Tipp» | Pass | One line at 390 px. |
| 3 Map switch, `/zentralschweiz`, home tiles, card | Pass, except the tile photos | No photo is chosen yet (G18). With test photos the tiles showed them. The real Google map was not seen. |
| 4 Built meta description | Pass | The same text in all three places for all 65 demo locations; every built text has 120 to 155 characters. |
| 5 New fields of a location | Pass | The note to the team was on no public page checked. |
| 6 F-1 and F-2, old addresses, begun entries | Pass | One defect fixed, see F-1. |
| 7 F-3 to F-5, interrupted upload, mails, locked and expired link | Pass | Tried with a 40 MB file. |
| 8 The 21 topics and F-6 | Pass | Junus asked for 22 more topics later; a fix after #109 added them, the list has 43. |
| 9 Uploaded files are closed | Pass, with one difference | With a wrong token the address answers 404. A staff address without a login leads to the login page (302) instead of 403 or 404. No byte of the file is sent. |
| 10 `make lint`, tests, page checks | Pass | Lint is green, and all 11 checks of the pull request (#77) are green on `05772da4`. Lighthouse was not run again; each cycle recorded its own. |
| 11 Comments on the eight issues | Pass, two comments to come | Every cycle up to #108 has its comment. GH-20, 22, 24, 38, 43, 44, 45 and 49 are closed. The final word is yours. |

## 4. The requirements

"Done" means built, reviewed and on `main`.

| ID | Requirement | Cycle | State |
|---|---|---|---|
| R-53 | Several regions at once: check and close | 88 | Done, it worked already; checked, nothing was built |
| R-54 | «Profi-Empfehlung» on cards, one line at 390 px | 88 | Done, Junus has not confirmed the new label (G17) |
| R-55 | Award shown as «Experten-Tipp» | 88 | Done, Junus has not confirmed the new label (G17) |
| R-56 | Map switch «Nur Premium» / «Alle Locations», link from home | 91 | Done, the real Google map has not been seen: there is no map key on the developer's computer |
| R-57 | Date and guests in the scroll-along card, handed to the inquiry form | 92 | Done, the two fields show from 1024 px width, not on a phone |
| R-58 | Landing page `/zentralschweiz` | 93 | Done, the page has no text of its own yet (O-15) |
| R-59 | Photos on the home category tiles | 94 | Done, no photo chosen yet (G18, O-14): every tile keeps its illustration |
| R-60 | No "Meta-Beschreibung" under `/konto`; a save keeps the value | 89 | Done |
| R-61 | Stored text wins, else the built sentence | 89 | Done |
| R-62 | Pattern of the sentence and its parts | 89 | Done, narrower than written: mountains win over «Am See» unless the lake has a name; the site has no region «Thunersee» yet. Junus has not confirmed the guest clause (G17) |
| R-63 | 120 to 155 characters; fill up and shorten in order | 89 | Done, a location with few facts and a very short text can stay under 120 |
| R-64 | Singular names of the 13 kinds | 89 | Done, Junus has not confirmed the names (G17) |
| R-65 | Same value in `og:description` and JSON-LD | 89 | Done |
| R-66 | Fixed pattern, no language model | 89 | Done |
| R-67 | Mindestens, Ideal für, Höchstens | 90 | Done |
| R-68 | Eight food options, «Alles möglich» | 90 | Done |
| R-69 | «Eigene Küche» | 90 | Done |
| R-70 | Partner category «Mobiliar» | 90 | Done |
| R-71 | «Hinweis ans Team» | 96 | Done |
| R-72 | Salutation, free-text kind, further languages | 96 | Done |
| R-73 | Three chapters with intermediate pages and animated pictures | 97 | Done |
| R-74 | One question per screen | 97, 100 | Done |
| R-75 | Tiles for Art and Lage; chips for Trauung, Essen, Stil | 97, 100 | Done |
| R-76 | Fixed bottom bar with progress | 97 | Done |
| R-77 | «Speichern & beenden», resume at the screen left | 97 | Done |
| R-78 | Go on without filling in; checking on the Übersicht | 97, 104 | Done |
| R-79 | Proposed text, character counter | 100 | Done |
| R-80 | Guest screen and Essen screen | 97, 100 | Done |
| R-81 | Photo of the hosts | 96, 104 | Done |
| R-82 | Fotos screen: drop area, «Titelfoto», order by drag and buttons | 101 | Done, dragging by touch waits for a real phone |
| R-83 | Paket screen; Standard or Premium sends the request | 104 | Done |
| R-84 | The flow asks only what R-73 names | 100 | Done |
| R-85 | Old wizard gone; begun entries continue | 104 | Done |
| R-86 | 390 and 1440 px, keyboard, "du", works without JS | 97, 100, 101, 104 | Done, checked in a desktop browser at both widths; a real phone and a screen reader are open |
| R-87 | Invitation with a personal link, 60 days, extend, lock, delete | 95 | Done |
| R-88 | `noindex`, not in the sitemap, no shared cache | 95 | Done |
| R-89 | «Link kopieren», «Einladung per E-Mail senden» | 95 | Done |
| R-90 | States and the list of invitations | 95 | Done |
| R-91 | Steps saved one by one; continue on any device; required fields | 98 | Done |
| R-92 | Photos, videos in pieces, link fields | 102, 105 | Done, HEIC has no preview (G20); the largest video tried was 40 MB; two rare kinds of video fail, see part 7 |
| R-93 | Files are not public; staff view and download | 102, 105 | Done, a staff address without a login leads to the login page (302), not to 403 or 404; an HEVC video may not play in every browser, downloading works |
| R-94 | Thank-you page, confirmation mail, notice to staff | 98 | Done |
| R-95 | Submission shown with its invitation | 98 | Done |
| R-96 | «Als Entwurf übernehmen» with a new or existing author | 106 | Done |
| R-97 | Retention | 107 | Done. A fix after #109 added a reminder mail 14 days before the videos go, their date in the panel «Dateien», and a button that deletes a single file |
| R-98 | Upload limits per invitation | 102, 105 | Done, with the default limits (G19) |
| R-99 | Area «Einladungen», what creating one asks | 95 | Done |
| R-100 | Seven steps | 98 | Done |
| R-101 | Questions by profession; answers survive a change | 98 | Done |
| R-102 | Erfahrungsbericht as a draft | 106 | Done |
| R-103 | Topic list with questions and state | 99 | Done; the measured search terms were filled in by a fix after #109 |
| R-104 | The 21 topics | 99 | Done; now 43, with the 22 Junus asked for on 31 December (GH-45, a fix after #109) |
| R-105 | «Einladung erstellen» on a topic; the state follows | 99, 108 | Done, but deleting the invitation of a published guide sets the topic back to its stored state |
| R-106 | Four steps, two ways to write | 103 | Done |
| R-107 | Hochzeitstipp as a draft | 108 | Done |
| R-108 | A German comment per landed piece; close what is finished | every cycle (S26), CTO | Done for #88 to #108; the comments for this cycle follow after it lands |
| R-109 | Invoices through a port, with Bexio behind it | 110 | Done without a token; not tried against the real Bexio (G22), see part 8 |
| R-110 | «Redaktion» becomes «Mitarbeiter»: «Konten» and three deletes, no «Einstellungen», no money totals | 111 | Done, see part 9 |
| R-111 | The Bexio token and the account ids in the back office | 112 | Done; no real token was ever entered (G22), see part 9 |
| R-112 | Write, transfer and manage invoices in the back office | 113 | Done without a token; not tried against the real Bexio (G22), see part 9 |
| R-113 | The page «Finanzen» for admins | 114 | Done, see part 9 |

## 5. Fixed in the acceptance

1. A refused form in the entry flow now says so in a line above the fields. On the Übersicht the line names the missing tick at the bottom.
2. The screens Fotos and Kontakt say again what the location's package shows and what it does not.
3. «Höchstens» explains again which guests are meant: at the banquet, seated.
4. A wish for a package is forgotten once staff accept the location. Before, the old wish came back later, and asking again sent nothing.
5. The dialog «Einladung löschen?» says that answers, photos and videos go too.
6. The last step of a questionnaire warns when a video is not fully uploaded. Sending stays possible.
7. «Einladung per E-Mail senden» is gone once the questionnaire has been sent.
8. The number of tips and couple questions in a Hochzeitstipp is set in one place instead of three. Nobody sees a difference today.
9. A location without a street stands on its town's centre. When the town is corrected, the pin now follows. *Older than this plan.*
10. Profiles say «Flughafen Zürich», no longer «Flughafen Flughafen Zürich». *Older than this plan.*
11. False lines in the developers' rule files are corrected.

The changed pages were looked at in headless Chrome at 390 and 1440 px (some at 1440 px only), with demo data.

## 6. For people

### Open questions, and what holds until somebody answers

- **G17, Junus:** one wording of the guest clause, which card gets date and guests, the singular names and the new labels. Until Junus answers, the scope's decisions stand. A different answer becomes a small fix.
- **G18 and O-14, you or Junus:** which photo goes on which of the 13 home tiles. Until then each tile keeps its illustration.
- **G19, you:** how much disk uploads may use at Hostpoint. Until then: 30 photos, 10 videos of at most 2 GB each, 12 GB per invitation. Look at the free space and at the quota in the Hostpoint panel before you invite many people.
- **G20, you:** whether Hostpoint can convert HEIC photos. Until then they are stored as sent, staff download them, and the preview is a placeholder.
- **G21:** answered. The issues were commented on and closed on your word. Reopen one if you see it differently.
- **G22 / O-19, you and Junus:** the connection to Bexio needs a token and seven values from your account. Create the token on developer.bexio.com/pat. In the back office open «Einstellungen» → «Bexio», paste it, press «Speichern», then «Verbindung prüfen». The page then offers the entries of your Bexio account: choose the seven values, save, and check again until it says «Alles ist eingerichtet.» The token ends after 60 days; then paste a new one. Before the first invoice to a customer, do the eight steps of «Bexio» in `docs/operations.md`. Until a token is stored the site sends nothing to Bexio.
- **The Flipnote sales board, you:** `app:stats:sales-board` publishes turnover to a page that anyone with its link can read, outside the back office. Do not give a Mitarbeiter that link.

### The deploy

- The harness's CTO session triggers it once, after this cycle is on `main` and the checks there are green. You need to do nothing.
- **Invitations (O-16):** send none before this deploy. After it, both kinds have their questionnaire and may go out.
- **Zentralschweiz (O-15):** where texts of the site link the word «Zentralschweiz» to `/vierwaldstaettersee`, the link should go to `/zentralschweiz`. One was seen in the text workbook (Luzern); production was not checked. Staff change it under `/admin/landingpages`. The new page also waits for a text of its own.
- **Count after the deploy of #93 (O-15), open:** #93 went live on 31 December at 18:28 with `41edc676`, so its count before the deploy no longer applies. One read-only count is left, step 2 of "Region Zentralschweiz (#93)" in `docs/operations.md`: it shows whether a location now names Zentralschweiz as its main region. No source says that it was run.

### To check after the deploy

On a real iPhone and a real Android phone:
- [ ] Enter a location through all three chapters.
- [ ] Drag photos into another order by touch.
- [ ] In a questionnaire, choose several photos at once. See whether the iPhone sends JPEG or HEIC; both are accepted.
- [ ] Upload a video, and lock the screen in between. Choose the same video a second time. Play an iPhone video (HEVC) in the back office, in the browser that staff use.
- [ ] Type a location in step 2 of the Location-Empfehlung: do suggestions appear? If not, the field takes free text and staff pick the location.
- [ ] Open the questionnaire of a Hochzeitstipp, and the topic list in the back office.
- [ ] Look at a profile with the ideal guest range and the food options, and at the editor of a location.
- [ ] Paste an invitation link into WhatsApp without opening it. The invitation must stay «offen».

On a computer:
- [ ] With a screen reader, go through chapters 1 and 2 and change the order of the photos.
- [ ] `/in-meiner-naehe`: the real Google map shows fewer pins after «Nur Premium».
- [ ] A real photo of the hosts sits well in the round crop on a profile.
- [ ] Take over a Hochzeitstipp with many photos. Each click copies ten; if that is too slow, the number can be lowered.

From the earlier plan, as its notes list them (some may be done already):
- [ ] Phone: `/anfrage`, `/ratgeber`, `/ueber-uns`, `/die-schoensten-hochzeitslocations`, `/agb`.
- [ ] Computer: the map with the real key; a look at `/zuerich`, `/hochzeitssaal` and `/bodensee`; Google's Rich Results test for a guide.
- [ ] Keyboard and screen reader: the location editor in the back office, with its area index and chips.
- [ ] Keyboard: open the budget list of the inquiry form with Space or the down arrow, and choose with Enter.

## 7. Not scheduled

Nobody works on these unless you ask.

**Asked for after the scope was written**
- **A web address per topic of the Hochzeitstipps.** The 22 topics that Junus asked for on GH-45 are in the list, in the order of the search numbers. Junus also named an address for each of them (`/ratgeber/…`). A topic has no field for it: staff set the «Slug» on the draft of the Hochzeitstipp before it goes live, because an old address does not forward.

**Two that a person can meet**
- **A video whose name holds `/` or `\`** uploads, but staff can neither play nor download it. Before sending, the person can remove it, rename the file and upload it again; after sending, ask for a link.
- **The product description** does not name the new things yet: labels, guest range and food options, home tile photos, the five new facts of a location (note, salutation, free kind, languages, photo of the hosts), and the new entry flow. The product owner updates it.

**Entering a location**
- «Ändern» on the Übersicht opens a screen whose «Weiter» goes on through all later screens, not back. It follows Junus's preview, so the CTO left it.
- «Foto hinzufügen» without a chosen file reloads the page without a word. The refusal on the Übersicht says «Haupt-Art, Kurztext» where the list says «Art, Text».
- «Ansprechperson» and «Kontaktperson» mean the same person, and the inquiry address has three names. «Ideal für» is also «Ideal von», and «Exklusiv» explains itself twice. The wording is for Junus.
- A manager cannot delete a draft; an empty one is used again. A page left open in a second tab overwrites its own fields.
- The Übersicht shows a phone number as stored. The review queue does not show the package asked for; the mail and the CRM do. A ticked chip gets a little wider. Without scripts a hint names «Alles möglich», though the button is hidden.

**Invitations and questionnaires**
- A few MP4 files from Sony cameras and editors are refused. More than 20 photos in one go without scripts are cut without a word.
- A very large photo (above 40 megapixels, PNG 25) is left out of a draft, with advice that does not fit. Answers that make a draft of more than 50,000 characters cannot be taken over.
- Only the videos of a sent questionnaire are announced before the nightly clean-up deletes them (a fix after #109). Invitations never sent and unfinished uploads go without a word. After a server failure a leftover file can stay on the disk.
- Two authors with the same name look the same in a list. In the preview of a draft, the author's link leads to an error page until something of theirs is published.
- A full disk shows two error sentences. An altered link from a robot can put its secret into the error log. This was accepted.

**Public pages**
- A new location with few ticks gets a meta description that says the same twice. Changing this changes R-63.
- The inquiry card is taller, so its button starts below the first screen at 1440 × 900. Its heart is invisible until the location is saved. The page has almost no room left for another script.
- The Premium map shows pins but no list until a place is given. The 11 region chips on the home page need a second row. Renaming «Zentralschweiz» or «Vierwaldstättersee» can change the main region of some locations.

**Inside the code, invisible to visitors**
- Two file controllers have nearly the same name, and one line fills in a profession that is never there. The hosts' photo is not part of the command that rebuilds all pictures. Some tests of the old wizard became weaker, and a few new ones are missing.

**Ideas for later:** the ideal range in the guest filter, filters for the new food options, several videos per article, a HEIC converter, date and guests in the phone's bottom bar.

## 8. Added afterwards: invoices through Bexio (#110)

You asked for this on 1 January 2027, after the plan was finished.

- **What exists:** the site can find, create and change a customer in Bexio, and create, issue, read and e-mail an invoice. The command `app:billing:check` tests the connection and lists the ids to choose from.
- **Nobody has tried it against the real Bexio.** It is built from Bexio's specification. The first real run is yours (G22).
- **The screens came the same night:** part 9.

## 9. Added afterwards: Mitarbeiter, Bexio settings, invoices, «Finanzen» (#111 to #114)

You asked for these four in the night of 1 January 2027. All four are on `main`; part 6 says what you and Junus do with the token.

- **«Mitarbeiter» (#111, R-110).** The role «Redaktion» is now called «Mitarbeiter»; nobody's stored role changed. A Mitarbeiter works in «CMS» and «CRM», manages «Konten» (moved out of «Einstellungen»), and may delete an unpublished venue, a Location without deals and a deal. Closed to a Mitarbeiter: «Einstellungen», the CSV exports, the sums on the deal board, and everything about invoices. Single deal amounts and package prices stay visible, so somebody can add them up by hand. A deal can always be deleted, so a Mitarbeiter can delete a Location's deals and then the Location; both are in the audit log.
- **«Einstellungen» → «Bexio» (#112, R-111).** An admin enters the token and the seven account values there and tests the connection with «Verbindung prüfen». The token is stored in clear text and shown in full to admins, as you decided; the audit log names what changed, never the value. The `BEXIO_*` env variables of #110 are gone.
- **«Rechnungen» (#113, R-112).** Admins write an invoice with up to 20 lines, from the list or with «Rechnung erstellen» on a deal or a Location. «Übertragen» makes Bexio issue it and give it its number, then «Senden» mails it. Payments are recorded in Bexio; the site takes them over every night, or at once with «Stand abrufen». The invoices are kept in our own database, so the screens work before a token exists; a transfer then says that billing is not set up. Prices are net, with 8.1 % VAT added.
- **«Finanzen» (#114, R-113).** One page for admins, below «Rechnungen»: two tiles for what is open and overdue today, what was invoiced and paid by month and year, and from the CRM the won deals and the open pipeline. Invoice figures include VAT, deal amounts do not, and every tile and heading says which. The page reads our own tables and never calls Bexio, so payments are as fresh as the last nightly run or the last «Stand abrufen».
- **Nobody has tried any of it against the real Bexio.** It is built from Bexio's specification and tested against a stand-in. Your first real run must settle: which fields Bexio accepts (a customer without a country, `&` and line breaks in a line, a private person as customer), the PDF and the mail, a part payment, cancelling with and without a payment, and that a refused transfer leaves no draft in Bexio.
- **Known and not fixed (minor):** a double click on «Senden» mails the invoice twice, and a double click on «Speichern» makes two drafts; a billing address that cannot be split into street and town is replaced by the venue's address without a hint, so read the address in the form before you transfer; an issued invoice must be cancelled in Bexio, never deleted there, or it stays open here; two part payments in two months both count in the later month on «Finanzen»; without JavaScript the customer picker of «Neue Rechnung» does not work.
- **The calls the CTO made, which you can reverse:** one port for everything (D-070); the account values on the settings screen instead of env variables (D-073); invoices kept in our database and transferred, not read live from Bexio, and each invoice remembers its deal (D-074); prices net with 8.1 % VAT.
