# Hochzeitslocation: scope of the issue batch (entry flow, questionnaires, meta description)

_Written 2026-12-31 from an interview with the repository owner (Damian) and from the GitHub issues 20, 22, 24, 38, 43, 44, 45 and 49. This document says what is to be built next. The scope before it (the investor MVP, R-1 to R-52) is `docs/scope-v2.md`; what the product does today is in `docs/product.md` and the module notes in `.claude/rules/`._

**Reading notes.**

- A GitHub issue is written **GH-n** here (GH-38 is issue 38). A bare `#n` in this repository can also mean a cycle of the plan or a pull request, so this document never uses it for an issue.
- The requirements continue the numbering of `docs/scope-v2.md` and start at **R-53**, so an `R-n` means one thing across both documents and the outcome files.
- The text of each issue with its comments is in `docs/reference/issues/gh-<n>.md` (snapshot of 2026-12-31). The click-through previews of GH-38 and GH-49 are in `docs/reference/previews/`. Where an issue and its preview differ, the issue wins. Where this document and an issue differ, this document wins: it holds the owner's answers.

## Problem

Eight issues are open, filed for Junus (who decides the product) from the guest contributor's GitHub account. They fall into four groups.

1. **Entering a location is hard.** A manager who creates an entry in `/konto` meets six cards with many fields each, two long select lists, and a field "Meta-Beschreibung" that no customer understands (GH-49, GH-44). Against the old site's form, the new one lacks a minimum and an ideal guest number and several food options (GH-43).
2. **Meta descriptions are weak.** When the field is empty, the page uses the short text as it is, whatever its length; a 60-character short text becomes the meta description although Google shows about 150 to 160 characters (GH-44).
3. **Content from professionals arrives by hand.** For a Location-Empfehlung (an "Erfahrungsbericht" by a DJ, photographer or other professional about one venue) the answers come through a Google form, and videos and photos through messages. For a Hochzeitstipp (a guide) Junus keeps the list of planned topics in a document and asks each professional one by one (GH-38, GH-45).
4. **Leftovers.** Three older issues are mostly built and stay open because of single points: a shorter badge text and a renamed award (GH-22), four points of the redesign list (GH-24), and nothing but the closing of GH-20.

## Users

| Role | Who | Device | What changes for them |
|---|---|---|---|
| Location manager | Venue staff, `/konto` login | Phone and desktop | Enters a location one question per screen; no longer sees "Meta-Beschreibung"; states minimum and ideal guest numbers and more food options |
| Professional | DJ, photographer, celebrant, planner, florist and others; **no login**, a personal link | Phone first | Fills in a questionnaire in steps, uploads photos and videos, continues later with the same link |
| Staff | At most 2 users, `/admin` | Desktop | Creates invitations, keeps the topic list, reads submissions, turns one into a draft |
| Couple | Public visitor | Phone first | Sees a better snippet in Google, the ideal guest number and the hosts' photo on a profile, a Premium switch on the map |
| Junus | Decides the product; styles templates and writes texts through the guest contributor's account | — | Gets an answer on each issue and restyles what lands |

## Requirements

Each requirement names the issue it comes from. All are in scope; there is no Must/Should split (see § Smallest version for what a tight run cuts last).

### Already built, to close

- **R-53 (GH-20).** Several regions and lakes can be chosen at once. This is on `main` (commit `6ec6107d`): `/locations?region[]=zuerich&region[]=zuerichsee&region[]=luzern` lists the venues that lie in any of them, a single `region=zuerich` still works, at most 20 regions count, and the filter dialog has the checkboxes and one chip per region. Nothing is built for it. The work is to check these four statements on the running application and to close the issue (R-108).

### Badges and award (GH-22)

- **R-54.** On venue cards and under "Ähnliche Locations" the badge reads **«Profi-Empfehlung»** and fits on one line at 390 px width. On the profile it keeps the text «Von Profis empfohlen» with its rosette.
- **R-55.** The award "Empfehlung" is shown as **«Experten-Tipp»** wherever its name appears: profile badge, back-office choice and lists, price page and e-mails if they name it. Only the label changes; the stored value and which venues carry the award stay.

### Redesign leftovers (GH-24)

- **R-56 (point 4).** The map at `/in-meiner-naehe` has a switch **«Nur Premium» / «Alle Locations»**. It decides which pins the map shows and which venues the list below it shows. The state is part of the address, so it can be linked. The home page has a link to the map with «Nur Premium» set; the home page itself loads no Google Maps. Opened without the parameter, the page shows all venues, as today. The address with the parameter is `noindex,follow`.
- **R-57 (point 5).** The inquiry card that follows the scroll on a venue profile has two optional fields, **date** and **number of guests**. What the couple enters there is already filled in when the inquiry form opens.
- **R-58 (point 7).** A landing page **`/zentralschweiz`** exists as a Hauptregion with the cantons Luzern, Uri, Schwyz, Obwalden, Nidwalden and Zug. It is in the sitemap, the home search suggests it for "Zentralschweiz" and "Innerschweiz", and it follows the landing-page rules of `docs/scope-v2.md` (R-17, R-23, R-24: placeholder introduction until a text arrives, indexable from 3 venues). "Zentralschweiz" is no longer a secondary term of `/vierwaldstaettersee`; that page appears under "Verwandte Seiten" of the new one.
- **R-59 (point 8).** Each category tile of the home page shows a **photo** instead of its illustration. The photo is a picture of a published venue of that kind, delivered in the tile's size and within the byte budgets of S11.

### Meta description of a venue (GH-44)

- **R-60.** The field "Meta-Beschreibung" no longer appears under `/konto`, neither in the entry flow nor in the editor. It stays in the back office. A save from `/konto` neither changes nor clears the stored value.
- **R-61.** Precedence: a text stored in the field wins (texts that customers typed before this change count the same and are kept). Without one, the page builds the sentence of R-62.
- **R-62.** The built sentence follows the pattern **«{Name} in {Ort}: {Art} {Lage} für bis zu {Gäste} Gäste{, mit Besonderheiten}. {Abschluss}»**, in "du" where it addresses the reader.

  | Part | Source | When the fact is missing |
  |---|---|---|
  | Name | Name of the venue | always present |
  | Ort | Town; else «im Kanton {Kanton}», with the exception for Liechtenstein that the page titles use | part is left out |
  | Art | Haupt-Art in the singular («Schloss», «Bauernhof», «Hochzeitssaal») | «Hochzeitslocation» |
  | Lage | The venue's lake or area («am Thunersee»); else its main Lage («in den Bergen»). A venue with a lake and mountains names the lake | left out |
  | Gäste | «Gäste Bankett max.» | the clause is left out |
  | Besonderheiten | At most two, in this order, as far as the venue has them: freie Trauung, im Freien (ceremony or meal outdoors), Übernachtung, Garten | left out |
  | Abschluss | «Jetzt Fotos ansehen und anfragen.» | — |

  Seeblick, Panoramablick, Kapelle, Hund and "ohne Sperrstunde" are never part of the sentence. Example with everything present: «Schloss Seeblick in Spiez: Schloss am Thunersee für bis zu 150 Gäste, mit freier Trauung und Übernachtung. Jetzt Fotos ansehen und anfragen.»
- **R-63.** Length: the target is 120 to 155 characters. A sentence shorter than 120 gets the short text appended. A result longer than 155 is shortened by dropping, in this order, the Abschluss, the second Besonderheit, the first Besonderheit, the Lage; what is still too long is cut at a sentence or word boundary, never inside a word.
- **R-64.** The 13 kinds have a singular name in the translation catalogue («Schloss & Burg» → «Schloss»). The session writes them; the answer on the issue names the keys so Junus can change the wording.
- **R-65.** `og:description` and the description in the venue's JSON-LD carry the same value as the meta description.
- **R-66.** The sentence is built from a fixed pattern on every request or save. No text is generated by a language model.

### Fields of a location (GH-43)

Every new field can be maintained in the back office and in the `/konto` editor, goes through the same venue commands (one write path), and survives existing imports.

- **R-67.** Capacity has three statements: **«Mindestens»** (the smallest party the venue takes; the data model has it, `/konto` must ask it), **«Ideal für»** (a range, for example 60 to 90, new) and **«Höchstens»** («Gäste Bankett max.», as today). Refused: a minimum above the maximum, an ideal range outside minimum and maximum, a range whose start is above its end. The profile shows the ideal range («Ideal für 60 bis 90 Gäste») beside the capacity.
- **R-68.** The food options gain: **Bio, Diabetiker, Laktosefrei, Ohne Schweinefleisch, Regional und saisonal, Flying Dinner / Fingerfood, Mitternachtssnack, Brunch am Tag danach**. **«Alles möglich»** is not a stored option but a button in the form that ticks every diet form (vegetarisch, vegan, glutenfrei, laktosefrei, Allergien, halal, koscher, Bio, Diabetiker, ohne Schweinefleisch). None of the new options gets a search filter.
- **R-69.** A feature **«Eigene Küche»** exists under Infrastruktur.
- **R-70.** **«Mobiliar»** is a further category of partner service providers.
- **R-71.** A free text field **«Hinweis ans Team»** exists in `/konto`. Staff read it on the venue in the back office and in the review of a new location. It is never shown on the public site.
- **R-72.** Three free-text additions from the old form: a **salutation** of the contact person (Frau, Herr, or none); a **free-text kind** that a manager can type when the Haupt-Art is «Besondere Location», shown on the profile in place of that label and used nowhere in filters; **further languages** as free text beside the four fixed ones.

### Entering a location in `/konto` (GH-49)

Reference for flow, wording and look: `docs/reference/previews/49-location-eintragen.html`. Its photos, packages and saving are placeholders.

- **R-73.** After "Neue Location eintragen" the manager goes through **three chapters**. Each begins with an intermediate page: title, two sentences, and the chapter's animated picture from `docs/reference/illustrations/08-eintragen-animiert/` (SVG without script, still when the device asks for reduced motion).

  | Chapter | Screens, in order |
  |---|---|
  | 1 · Erzähl uns von deiner Location | Art · Lage · Name und Adresse · Gästezahlen und Nutzung |
  | 2 · Zeig, was deine Location besonders macht | Trauung · Ausstattung · Essen · Fotos · drei Wörter zum Stil · Text |
  | 3 · Prüfen und veröffentlichen | Gastgeber und Kontakt · Paket · Übersicht |

- **R-74.** Each screen asks **one question**, with one grey sentence below it («Das kannst du später ergänzen»).
- **R-75.** Haupt-Art and Haupt-Lage are chosen from **tiles with line icons**, not select lists. Trauung, Essen and Stil are chosen as **chips**. The Stil screen takes at most three of the nine Stil values.
- **R-76.** A **fixed bar at the bottom** holds «Zurück» on the left and «Weiter» on the right, with a progress bar in three segments above them.
- **R-77.** **«Speichern & beenden»** at the top right saves the current screen and leaves. «Weiter» saves too. When the manager comes back, the flow opens at the screen they left.
- **R-78.** Every screen lets the manager **go on without filling anything in**. Checking happens on the Übersicht: it lists every point with its value or what is missing and a link «Ändern» to its screen. What a location needs to be submitted stays as today (short text, Haupt-Art, one photo, an inquiry e-mail address), and the first publication is still accepted by staff.
- **R-79.** The Text screen shows a **proposed text** built from Art, Lage, the Stil words and the guest number by a fixed pattern (no language model). The manager can change it freely; a character counter shows the length. The flow has no meta description (R-60).
- **R-80.** The guest screen asks «Mindestens», «Ideal für» and «Höchstens» (R-67). The Essen screen has the options of R-68 with «Alles möglich».
- **R-81.** The screen "Wer sind die Gastgeber?" offers an optional **photo of the hosts** above contact person and contact details, with the text of GH-49 point 8. Every venue can upload one, whatever its package, and every profile that has one shows it beside the contact. The editor can replace and remove it.
- **R-82.** The Fotos screen has one large drop area. The first picture is marked **«Titelfoto»**. The order is changed by dragging, and also by buttons, so it works with a keyboard and on a phone.
- **R-83.** The Paket screen shows Gratis, Standard and Premium with the services the price page `/fuer-locations` names. Choosing Standard or Premium sends the same request to staff as "Standard/Premium anfragen" there (e-mail and CRM); the entry stays Gratis until staff set the package.
- **R-84.** The flow asks only what the table of R-73 names. Rules, service, table layouts, languages, rooms, documents and FAQ stay in the editor and are filled in after publishing.
- **R-85.** The six-step wizard of today is gone. An entry begun in it opens in the new flow at the first screen without a value, and loses nothing.
- **R-86.** Every screen works at 390 px and 1440 px, with the keyboard alone, and in "du". Going forward, going back and saving work without JavaScript.

### Invitations and questionnaires: the common base (GH-38, GH-45)

Both questionnaires use the same parts: invitation, personal link, saving per step, uploads, the mails and the view of a submission. They are built once.

- **R-87.** An **invitation** belongs to one person and one piece (one Location-Empfehlung or one topic). It has a **personal link** without a password: an address with a random secret that cannot be guessed. The link is valid for **60 days**; staff can extend it, **lock** it and delete the invitation. A locked or expired link shows a short page that says so and names no personal data.
- **R-88.** The pages behind the link are `noindex`, are not in the sitemap, and are not cached by a shared cache.
- **R-89.** After creating an invitation the back office shows the link with **«Link kopieren»**. When an e-mail address is stored it also offers **«Einladung per E-Mail senden»**.
- **R-90.** An invitation has a **state**: offen (created), geöffnet (the link was opened), begonnen (a step was saved), abgeschickt. The list of invitations shows name, piece, state and the time of the last activity, and per row: copy the link again, lock, delete.
- **R-91.** The questionnaire is a sequence of steps. **Each step is saved** when the person goes on. With the same link, on any device, they continue where they stopped, with everything they entered and uploaded. Required fields are marked with *; a step with a missing required field is not left forwards.
- **R-92.** **Photos** upload from the form: JPEG, PNG, WebP and HEIC, each up to the size the venue photos allow. **Videos** upload from the form in pieces, so a file of up to 2 GB from a phone goes through, and an upload that was interrupted continues instead of starting again. One submission holds at most 10 videos and 30 photos. Beside the uploads there are fields for **links**, several of them (YouTube, Vimeo, WeTransfer, Dropbox).
- **R-93.** Uploaded files are **not public**. They can be opened only with the personal link (the person sees what they uploaded and can remove it) and by staff in the back office, who can **view and download** each photo and video. Public pages go on embedding YouTube and Vimeo links only: staff put the videos they want on YouTube or Vimeo themselves.
- **R-94.** After sending: a **thank-you page**, a **confirmation by e-mail** to the person, and a **notice by e-mail** to staff. From then on the link shows only the thank-you page.
- **R-95.** In the back office a submission is shown **with its invitation**: every answer readable, photos and videos to view and download.
- **R-96.** **«Als Entwurf übernehmen»** creates a draft (R-102, R-107) and an **author**: either a new one from the answers (name, short portrait, role, website, Instagram, author photo) or an existing one that staff pick. Nothing is published by it; publishing stays by hand, as today.
- **R-97.** **Retention.** A questionnaire that was never sent is deleted with its files 30 days after its link has expired. Uploaded video files of a sent questionnaire are deleted 90 days after sending; answers and photos stay until staff delete the invitation. Deleting an invitation deletes its answers and files.
- **R-98.** Uploads through a link are limited per invitation (count and total size), so a leaked link cannot fill the disk.

### Questionnaire for a Location-Empfehlung (GH-38)

Reference: `docs/reference/previews/38-fragebogen-location-empfehlung.html` (wording of every question, the questions per profession).

- **R-99.** The back office has an area **«Einladungen»** under Location-Empfehlungen. Creating one asks: name of the person (required; the questionnaire greets with it, «Hallo Anna»), e-mail, profession and location from the venue list (both optional, both prefill the questionnaire), internal note (staff only).
- **R-100.** The questionnaire has **seven steps**:
  1. **Über dich:** first and last name*, company, e-mail*, phone, website, Instagram, profession* (DJ und Musik / Fotografie und Video / Freie Trauung / Planung, Catering und Dekoration / Andere Tätigkeit; with "Andere" a required field «Was ist deine Tätigkeit?»), «Wer bist du, und was bietest du an?»* (two to three sentences), author photo.
  2. **Die Location:** location* (chosen from the list of published venues, with free text as a way out), number of weddings there, why they like it and what makes it special, for which couples and party sizes, for whom rather not.
  3. **Ablauf und Praktisches:** where ceremony, apéro, meal and party take place; plan B in rain; best season and time of day; arrival, parking, public transport; overnight stay.
  4. **Deine Erfahrung:** three most important tips; most frequent mistake; a wedding that stayed with them; three to five frequent questions of couples with answers.
  5. **Dein Fachgebiet:** four extra questions by profession (one for "Andere"), with the wording of the preview.
  6. **Videos und Fotos:** several videos, 6 to 10 photos of the location, links (R-92), name for the photo credit.
  7. **Rechte und Absenden:** rights to photos and videos*, exclusivity of the text*.
- **R-101.** The steps after step 1 that depend on the profession show the questions of the profession chosen there; changing the profession later keeps the answers already given.
- **R-102.** «Als Entwurf übernehmen» creates an **Erfahrungsbericht as a draft**, linked to the location and the author (R-96). When the person typed a location as free text, staff pick the venue first. The team writes the text from the answers. A link the person gave to YouTube or Vimeo can be taken as the report's video link.

### Topic list and questionnaire for Hochzeitstipps (GH-45)

- **R-103.** The back office has a **topic list** under «Hochzeitstipps». A topic has: topic and search term, searches per month, wanted profession, working title, its **questions** (free to edit, add, remove and reorder), and a **state**: Offen, Angefragt, In Arbeit, Eingereicht, Veröffentlicht. Topics can be created, edited and deleted. The list is sorted by searches per month.
- **R-104.** The list starts with the **21 topics** of GH-45, each with its state, profession, working title and questions exactly as in `docs/reference/issues/gh-45.md`.
- **R-105.** A topic offers **«Einladung erstellen»**: name (required), e-mail and internal note (optional), then R-87 to R-90. Several invitations to one topic are possible. The topic's state follows by itself: Angefragt when the first invitation is created, In Arbeit when a step is saved, Eingereicht when a questionnaire is sent, Veröffentlicht when the guide made from it is published. Staff can set the state by hand as well.
- **R-106.** The questionnaire has **four steps**:
  1. **Über dich:** first and last name*, company, profession*, e-mail*, phone, website, Instagram, short introduction* (two to three sentences), author photo.
  2. **Dein Beitrag:** topic and working title at the top. The person chooses how to write: **«Frei schreiben»**, one large text field (guide value 600 to 900 words) with the topic's questions beside it as prompts, or **«Entlang der Fragen»**, one text field per question. No question is required. Switching between the two keeps what was written in each. Optional in both: an own title proposal, five short tips, frequent questions of couples with answers.
  3. **Bilder und Videos:** several pictures, several videos, links (R-92), name for the photo credit.
  4. **Rechte und Absenden:** rights to pictures and videos*, recognisable persons agree*, the text is not published elsewhere*.
- **R-107.** «Als Entwurf übernehmen» creates a **Hochzeitstipp as a draft** with the author (R-96). With «Entlang der Fragen» each question becomes a subheading and its answer the paragraphs below it; with «Frei schreiben» the text is taken as it is. The title proposal, the tips and the frequent questions go into the draft. The uploaded pictures become "Bilder für Beiträge", so the text can show them.

### Answering the issues

- **R-108.** When a piece of this scope has landed on `main`, the session writes a short comment in German on its issue, for Junus: what is new, where to see it, which templates and style files to edit, which translation keys hold the wording. An issue is closed when nothing of it is left: GH-20 right away; GH-22 and GH-24 when their points here have landed; the others when their requirements have.

## Flows

**F-1 A manager enters a location.** `/konto` → "Neue Location eintragen" → chapter page 1 → taps the tile «Schloss & Burg» → «Weiter» → taps «Am See» → name and address → guests: at least 30, ideal 60 to 90, at most 150 → chapter page 2 → chips for the ceremony → features → food, «Alles möglich» → uploads five photos, drags the best to the front → three style words → reads the proposed text and changes a sentence → chapter page 3 → uploads a photo of the hosts, enters contact person and e-mail → chooses «Gratis» → Übersicht shows everything complete → submits → staff accept the first publication, as today.

**F-2 A manager stops and comes back.** On the Essen screen → «Speichern & beenden» → `/konto` shows the entry as begun → next day "Weiter eintragen" → the Essen screen opens with yesterday's choices.

**F-3 Staff invite a professional for a Location-Empfehlung.** Back office → Location-Empfehlungen → Einladungen → "Einladung erstellen": Anna Muster, DJ, Moschti Stäfa → «Link kopieren» → sends the link by WhatsApp. The list shows "offen".

**F-4 The professional answers.** Opens the link on the phone → «Hallo Anna», profession and location are filled in → steps 1 to 4 → closes the browser → opens the link on the laptop in the evening, lands on step 5 → answers the DJ questions → uploads three videos of 400 MB each; the connection drops, the upload continues → adds a YouTube link → ticks the rights → sends → thank-you page and a confirmation mail. The list shows "abgeschickt"; staff get a notice mail.

**F-5 Staff turn a submission into a draft.** Opens the invitation → reads the answers, watches and downloads the videos → «Als Entwurf übernehmen» → picks "new author" → the Erfahrungsbericht exists as a draft with author, author photo and location → staff write the text, upload the chosen video to YouTube, set the link, publish.

**F-6 A Hochzeitstipp from the topic list.** Back office → Hochzeitstipps → Themen → "Brautstrauss" (Angefragt) → «Einladung erstellen» for a florist → she opens the link, chooses «Entlang der Fragen», answers six of eight questions, uploads pictures, sends → the topic shows "Eingereicht" → staff take it over as a draft: the questions are subheadings → staff edit and publish → the topic shows "Veröffentlicht".

**F-7 A couple finds a venue in Google.** Searches "schloss thunersee hochzeit" → the snippet reads «Schloss Seeblick in Spiez: Schloss am Thunersee für bis zu 150 Gäste, mit freier Trauung und Übernachtung. …» → the profile shows «Ideal für 60 bis 90 Gäste» and the hosts' photo beside the contact → the scroll-along card takes date and guests → the inquiry form opens with both filled in.

## Smallest version

Everything above is wanted, and nothing is cut: there is no time limit (§ Constraints). The parts are worth using on their own, in this order of value per effort:

1. The closings and small labels: R-53 to R-55, R-108 for GH-20.
2. The meta description: R-60 to R-66. It changes every venue's snippet and needs nothing else.
3. The new fields: R-67 to R-72.
4. The entry flow: R-73 to R-86. It needs R-60 and R-67/R-68 first.
5. The redesign leftovers: R-56 to R-59. Independent of everything else.
6. The questionnaire base with the Location-Empfehlung questionnaire: R-87 to R-102.
7. The topic list and its questionnaire: R-103 to R-107. It needs the base of 6.

Within 6, the smallest useful cut is the questionnaire with photo uploads and link fields; the upload of large videos in pieces (the second half of R-92) is the part that can land after it without changing what was built. The owner named no preferred order (2026-12-31), so the plan orders by dependency and runs independent parts in parallel lanes.

## Non-goals

- **Playing uploaded videos on public pages.** Uploaded videos are material for staff; the public site embeds YouTube and Vimeo only (owner, 2026-12-31). No transcoding, no own player.
- **Pushing videos to YouTube automatically.** Staff upload them by hand.
- **More than one video in an Erfahrungsbericht or a Hochzeitstipp.** Both keep their one video link (Q-3).
- **A login for professionals.** The personal link is the only access.
- **Publishing a submission automatically.** A draft is created on a click; staff write, check and publish.
- **Texts written by a language model**, for the meta description (GH-44 says so) and for the proposed text of the entry flow.
- **Final look and wording.** The sessions build with the existing components and the wording of the issues and previews. Junus restyles templates, styles and texts afterwards through pull requests.
- **New search filters** for the new fields (ideal guest number, food options, Eigene Küche).
- **Prices on the Paket screen beyond what `/fuer-locations` shows**, and online payment.
- **The other open issue, GH-18** (a database connection error report), and everything in `docs/product.md` § Open product questions.
- **Deploying.** Not part of this scope; the owner's rules for deploys apply unchanged.

## Constraints

- **Effort, not a deadline.** There is no date and no time limit (owner, 2026-12-31: "If it takes longer, then it takes longer"). The owner's measure is "don't do a PhD: if it works, it works". Each requirement gets the simplest build that meets it: no extra research rounds, no engineering for unrealistic input, no option that nobody asked for. The plan keeps cycles small and uses the four lanes in parallel.
- **Upload limit in production:** 25 MB per file and 26 MB per request (`public/.user.ini`; nginx and PHP locally the same). A video of a phone is far larger, so R-92 cannot be a plain file field. Production is shared hosting at Hostpoint with a disk quota; `sh bin/deploy check` shows the free disk.
- **Images are processed with gd**, which does not read HEIC. R-92 asks for HEIC all the same (Q-5).
- **The public site has no Node and no JS framework** (S1, S3). The entry flow and the questionnaires are server-rendered forms with small scripts for what needs one (drag order, upload in pieces, «Alles möglich», copy link).
- **Existing data is real.** Over 900 published venues, their photos, the manager accounts and meta descriptions typed by customers. Every migration keeps existing data; entries begun in today's wizard continue (R-85).
- **One write path:** every change to a venue goes through the same commands, whether staff, a manager or an import makes it.
- **Language:** German only, "du" on the public site, in `/konto`, in the questionnaires and in the mails to managers and professionals. The questions of GH-45 address the professional with "du"; the guide made from them addresses couples.
- **Staff:** at most two users, never on the same thing. Keep it simple; no privacy machinery beyond a short notice on the questionnaire and one sentence in the privacy page about what a professional's submission stores.
- **Module boundaries and settled decisions** of `CLAUDE.md` and `docs/rpi-cycles.md` § Settled decisions stay in force. The plan records where a requirement here changes one (the wizard of S16, the award's name of S19).
- **The guest contributor works on `main` through pull requests** on templates, styles and translations. A cycle that rewrites a template says so in its issue comment, so open pull requests can be rebased.
- **GitHub account:** the sessions act as `cvtmal` (owner, 2026-12-30).

## Stack

Fixed: the existing application. Symfony 7.4 on PHP 8.5, PostgreSQL 18, Doctrine with hand-written SQL migrations, Twig and AssetMapper on the public site without Node, Vue islands only in the back office, the module boundaries of `CLAUDE.md`.

Open, decided in the plan:

- How a large file is uploaded in pieces and resumed (an existing protocol such as tus, or an own endpoint that takes numbered parts), and where the parts and files lie on the server outside the public folder.
- Which module holds invitations, questionnaires and the topic list (an existing back-office module or a new one), and how the public questionnaire pages fit the rule that no public module depends on the back office.
- How HEIC is read (Q-5).
- Whether the entry flow reuses the editor's cards and forms or has screens of its own (GH-49 question 1).

## Done means

The owner checks on the local stack with the seeded data:

1. `/locations?region[]=zuerich&region[]=luzern` lists venues of both; GH-20 is closed with a comment.
2. A card of a venue with an Erfahrungsbericht shows «Profi-Empfehlung» on one line at 390 px; a venue with the award shows «Experten-Tipp».
3. `/in-meiner-naehe` has the switch, the home page links to the Premium view, and the list follows the switch. `/zentralschweiz` answers 200 and lists a venue from Luzern and one from Zug. The home tiles show photos. The scroll-along card on a profile takes date and guests and hands them to the inquiry form.
4. A venue without a stored meta description has a built one of 120 to 155 characters in `<meta name="description">`, `og:description` and JSON-LD; a venue with a stored one shows that. `/konto` shows no field "Meta-Beschreibung".
5. In `/konto` and the back office a venue takes minimum, ideal range and maximum, the new food options, «Eigene Küche», a Mobiliar partner, a note to the team, a salutation, a free-text kind and further languages. The profile shows the ideal range; the note appears nowhere public.
6. F-1 and F-2 work at 390 px and with the keyboard alone; the old wizard's addresses lead into the new flow; an entry begun before the change continues.
7. F-3, F-4 and F-5 work, including an interrupted upload of a file larger than 26 MB that continues, both mails in Mailpit, a locked link and an expired link.
8. The topic list holds the 21 topics; F-6 works, and the draft has the questions as subheadings.
9. An uploaded file's address answers 403 or 404 without the link or a staff login.
10. `make lint` and `make test` pass, and the UI checks of S11 hold for the changed pages.
11. Each of the eight issues carries a German comment for what landed, and the issues with nothing left are closed.

## Open questions

**The owner accepted every default below on 2026-12-31** ("rest I follow your recommendations"). They are decisions for the plan; no cycle waits for an answer. A row changes only if Junus says otherwise on its issue, which matters most for Q-2, Q-8, Q-9 and Q-16. Q-1 (the time limit) was answered and is now § Constraints, "Effort, not a deadline"; the other numbers are unchanged.

Answered in the interview before that and therefore not listed: where videos go (upload, staff move them to YouTube), which points of GH-24 and which optional fields of GH-43 are in (all), the hosts' photo (all packages), customers' old meta descriptions (kept), comments on issues (comment and close).

| # | Question | Decision (the proposed default) |
|---|---|---|
| Q-2 | GH-44's second example reads «Restaurant für deine Hochzeit mit bis zu 80 Gästen», its other two «… für bis zu 120 Gäste». Two forms of the same clause? | One form everywhere: «für bis zu {n} Gäste». A short sentence is filled up with the short text (R-63). |
| Q-3 | Junus wants professionals to send several YouTube links. Should an Erfahrungsbericht or a Hochzeitstipp show more than one video? | No. The submission lists every link; the draft takes the first YouTube or Vimeo link as its one video. Several videos per article is a later extension. |
| Q-4 | Limits of the uploads (GH-38 proposes "up to 10 videos"). | 10 videos of at most 2 GB each and 30 photos per submission (R-92); 12 GB in total per invitation (R-98). |
| Q-5 | HEIC from an iPhone: the server's image library cannot read it. | Accepted and stored as sent. Staff see the file name and download it; the browser preview shows a placeholder. An author photo must be JPEG, PNG or WebP, because it is published. If the plan finds a converter that runs at Hostpoint, HEIC is converted to JPEG instead. |
| Q-6 | How long do unfinished questionnaires and uploaded files stay (GH-38)? | R-97: unsent ones 30 days after the link expires; videos 90 days after sending; answers and photos until staff delete the invitation. |
| Q-7 | GH-24 point 4 asks for the Premium venues "as the default" of the map. | Only the link from the home page opens the Premium view. `/in-meiner-naehe` itself opens with all venues, so the nearby search keeps finding every venue. |
| Q-8 | GH-24 point 5: Junus has not confirmed that he means the scroll-along card. | He does. If he means another card, the requirement moves there. |
| Q-9 | GH-24 point 8: which photo on which tile? Junus has not named them. | The session picks, per tile, the cover photo of a published Premium venue of that kind, checks each picture by eye, and lists the choices in the issue comment. Junus names others when he wants. |
| Q-10 | GH-24 point 7: `/zentralschweiz` competes with `/vierwaldstaettersee` for the word. | Build it (owner, 2026-12-31). The word leaves the lake page's secondary terms; the two pages link to each other. |
| Q-11 | R-55: should venues that carry "Empfehlung" keep it under the new name, and is the text also changed on the price page? | Yes to both: only the label changes, everywhere it is shown. |
| Q-12 | The ideal guest number "would also be valuable for card and search" (GH-43). | Profile only. The card and the guest filter stay as they are; using the ideal range in the search is a later decision. |
| Q-13 | GH-49 question 2: which facts are required to publish? | As today: short text, Haupt-Art, one photo, and an inquiry e-mail address to submit. Minimum and ideal guest numbers are optional. |
| Q-14 | R-83: what does choosing Standard or Premium in the flow do? | It sends the request to staff (e-mail and CRM) and tells the manager that the team will get in touch. The entry is submitted as Gratis. |
| Q-15 | R-72: is the free-text kind shown publicly? | Yes, on the profile in place of «Besondere Location», after staff have accepted the entry. Lists, filters and the meta description use the fixed kind. |
| Q-16 | Singular names of the kinds (R-64) and the wording of new labels: Junus offered to deliver them. | The session writes them now; Junus changes them in the translation files afterwards. |
| Q-17 | The back-office menu says «Location-Empfehlungen» and «Hochzeitstipps» since the renaming; GH-38 still says «Profi-Empfehlungen». | The current names are used. |
