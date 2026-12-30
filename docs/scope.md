# Hochzeitslocation: scope of the investor MVP (restructure for search)

_Written 2026-12-12 from an interview with the repository owner (Damian) and from the Google workbook "Seitenstruktur_hochzeitslocation", tab "Mentor" (state of 2026-11-07/08). This document says what is to be built next. What the product does today is in `docs/product.md`; how it was built is in `docs/rpi-cycles.md`._

## Problem

hochzeitslocation.ch is online with 249 venues and is pre-launch: it has no paying customer yet, and Googlebot is still blocked. It is built around cantons and a venue vocabulary copied from an event-venue site. Couples do not search that way. The Semrush analysis behind the workbook shows that they search by region ("hochzeitslocation vierwaldstättersee", 1,300 searches a month), by kind of venue ("hochzeitssaal schweiz", 1,900) and by venue name. The site has no page for most of these terms, its URLs are long, and its texts address the reader with "Sie".

The business side is not visible either. The data model has five tiers, none of them sold so far, and no page explains them. The offer to be launched is three packages (Gratis, Standard CHF 250, Premium CHF 650 a year), and nothing in the product shows a venue what it gets for its money.

The owner needs an MVP that shows investors both: a site structured for what couples search, and a package model a venue can see and buy.

## Users

| Role | Who | Device | What changes for them |
|---|---|---|---|
| Couple | Public visitor, no login | Phone first, desktop | Finds venues by region, kind and style; asks several venues at once; states a budget |
| Location manager | Venue staff, `/konto` login | Desktop, phone | Sees the packages and prices; maintains a wedding-specific form; sees what the package unlocks |
| Staff | At most 2 users, `/admin`, password login (2FA built, switched off since 2026-12-30) | Desktop | Sets package and award; maintains regions, landing pages and texts; imports texts |
| Junus | Decides the product (Pick n Roll GmbH) | — | Reads the result; owns the move from the old domain |
| Toni | Writes the texts | — | Delivers texts in the workbook tab "Toni Texte" |
| Investors | Audience of the demo | — | See the public site and the price page |

## Requirements

Each requirement names its priority and the task number of the tab "Mentor" it comes from (`T-n`). **Must** is what the investor demo needs. **Should** is in scope and is built after every Must. The owner named the priority of most groups; where this document assigned one, Open question Q-13 lists it.

"The workbook" is the Google spreadsheet in § Constraints. A tab name in «…» is a tab of it.

### Vocabulary and data model

- **R-1 (Must, T-1).** A venue has exactly one **Haupt-Art** (required) and up to three **weitere Arten**. Both take their value from the 13 kinds in «Kategorien-Mapping»: Hochzeitssaal & Eventlokal, Restaurant & Gasthof, Hotel, Schloss & Burg, Bauernhof & Scheune, Weingut, Villa & Herrenhaus, Schiff, Industrie & Loft, Garten & Pavillon, Berghaus & Alp, Kloster & Kapelle, Besondere Location. The old "Gebäudeart" values no longer exist anywhere: not in forms, filters, pages or the database vocabulary.
- **R-2 (Must, T-2).** **Lage** is a multiple choice: Am See, Am Fluss, In den Bergen, Auf dem Land, In der Stadt, Im Wald. "Am See" is set by the system when the venue has a lake in R-3.
- **R-3 (Must, T-3).** A venue has three new fields: **Stil** (multiple: Romantisch, Rustikal, Elegant, Modern, Industrial, Historisch, Naturnah, Boho, Vintage), **Apéro-Location** (yes/no) and **See / Gegend** (multiple; values in Q-1). The free-text "Ambiente" stays as a one-sentence tagline.
- **R-4 (Must, T-4).** **Regions** are tags, not a tree of cantons. A region has a slug, a name, a type (Hauptregion or Teilgebiet), an optional parent, a main keyword, and the page fields of R-17. A venue belongs to any number of regions. Each region has one assignment rule: a list of cantons, a list of municipalities, or a radius around a place. The canton stays a field of the venue but has no page of its own.
- **R-5 (Must, T-4, T-15).** Each venue has one **primary region**, used for its breadcrumb. The system proposes it; staff can change it.
- **R-6 (Must, T-5).** Every published venue has a municipality and coordinates. A report lists the venues where one is missing or where the coordinates lie outside the municipality's canton. Missing coordinates are derived from postcode and municipality.

### Packages

- **R-7 (Must, T-0, Junus 1, 5, 6).** A venue has a **package**: Gratis, Standard or Premium. Separately it may carry an **award**: Empfehlung or Beliebte Location. The package is bought; the award is not. Staff set both in the back office. The single "tier" field of today is gone. No tier has been sold so far, so every existing venue becomes Gratis; a venue whose tier is Empfehlung or Beliebte Location keeps that name as its award. Staff set Standard and Premium by hand. The demo data holds venues of all three packages.
- **R-8 (Must, T-0, T-51, «Ausstattung» column F).** The package decides what the public profile shows. Data above a limit is kept, not deleted; it is only not shown.

  | | Gratis | Standard | Premium |
  |---|---|---|---|
  | Photos shown | 1 | 25 | all |
  | Video link | — | — | yes |
  | Phone, e-mail, website, Instagram | hidden | shown, website link without `nofollow` | as Standard |
  | Rooms | hidden | all | all |
  | PDFs | — | 3 | all |
  | Prices in CHF, "Häufige Fragen" | — | yes | yes |
  | Hochzeitspakete (R-12) | — | 1 | all, highlighted |
  | Partner-Dienstleister (R-13) | — | 3 | all |
  | Google stars | — | yes | yes |
  | "Ähnliche Locations" on the profile | shown | not shown | not shown |
  | Fields marked "Standard" in «Ausstattung» | hidden | shown | shown |
  | Inquiry form (with phone, date, budget) | yes | yes | yes |

- **R-9 (Must, T-0).** Lists rank Premium first (with a badge), then Standard, then Gratis. Within a package the order is shuffled daily, as today.
- **R-10 (Must, T-0).** A public page **`/fuer-locations`** shows the three packages side by side with prices "zzgl. MWST", what each contains, and below them: single blog post CHF 250, founding offer (−50 % in the first year when signed in the first 6 months), contract terms (12 months, automatic renewal, notice 1 month before the end), 30-day trial, −10 % for 2 years in advance, and a short FAQ. Three buttons: "Gratis eintragen" (to the registration), "Eintrag übernehmen" (to the access request), "Standard/Premium anfragen" (a contact form). The texts are staff-editable without a deploy.
- **R-11 (Must, T-0).** "Location eintragen" in the menu and footer leads to `/fuer-locations`. A request sent with "Standard/Premium anfragen" reaches staff by e-mail and is visible in the CRM.

### Location form («Ausstattung»)

- **R-12 (Must, T-51).** New price fields: Saalmiete from–to, Menü ab per guest, Mindestumsatz, and a list of **Hochzeitspakete** (title, price per guest or flat, content, minimum guests). **Preisniveau** (Moderat, Mittel, Exklusiv) is computed from "Menü ab per guest"; without a price staff set it by hand.
- **R-13 (Must, T-51).** New profile content: the three questions "Was ist bei euch einzigartig?", "Wo ist der schönste Fotospot?", "Euer Tipp für Paare", shown as their own block on the profile; a video link; a list of partner service providers (category, name, website).
- **R-14 (Should, T-51).** The form holds exactly the fields of «Ausstattung», in its 15 areas, with its types and values. That includes the internal fields Firmenname and Rechnungsadresse and every field marked "neu".
- **R-15 (Should, T-51, T-40).** Every field in the block "Gestrichen" of «Ausstattung» is removed, and its data is treated as the column "Bestehende Daten" says (delete, re-key, merge). After it, no fact has two sources: Grill, Party, Mobiliar, Catering and Parkplätze each exist once.
- **R-16 (Must, T-51).** A search filter exists only for a field with "ja" in column E of «Ausstattung».

### Pages and URLs

- **R-17 (Must, T-14).** One **landing-page template** serves regions, kinds and modifiers. In order: breadcrumb, H1, introduction, the venue list (every matching venue in the server-rendered HTML), two or three sections (H2 and text), FAQ with `FAQPage` structured data, "Verwandte Seiten" (sub-areas, neighbouring regions, fitting kinds). Title and meta description come from the page's own fields. Markdown links in the texts are rendered as links.
- **R-18 (Must, T-8, T-9).** A landing page exists for every row of «Seitenstruktur» of type Region (Hub), Teilgebiet, Art, Modifier and Kombi that has a URL, with the venues its rule in column K selects. Check: Hotel Himmelrich in Kriens is listed on `/vierwaldstaettersee` and on `/luzern`.
- **R-19 (Must, T-10).** URLs are short and sit directly under the domain, with slugs exactly as in «Seitenstruktur» column D: regions `/zuerich`, kinds `/schloss`, venues `/location/<slug>`, the full list `/locations`, the nearby search `/in-meiner-naehe`, guides `/ratgeber/<slug>`, and the combination `/<region>/hochzeitssaal`. No other kind has combination pages.
- **R-20 (Must, T-11).** A region or kind cannot take a slug that is a reserved path (`konto`, `merkliste`, `impressum`, `datenschutz`, `agb`, `ratgeber`, `location`, `locations`, `in-meiner-naehe`, `fuer-locations`, `api`, `admin`, and every other existing first path segment). Saving such a slug is refused.
- **R-21 (Must, T-12).** Every URL of today's site answers with one 301 to its new URL, without a chain: `/hochzeitslocation/<slug>` → `/location/<slug>`; `/hochzeitslocations/<canton>` → the region given by the canton table in «Redirect-Map»; `/hochzeitslocations/<old kind>` → the new kind page (schloss → `/schloss`, eventhalle → `/hochzeitssaal`, restaurant → `/restaurant`, brauerei-weingut → `/weingut`, erlebnis-kreativ → `/besondere-locations`, hotel as in Q-4); `/hochzeitslocation-in-meiner-naehe` → `/in-meiner-naehe`.
- **R-22 (Must, T-13).** Every page has one address. The canonical URL has no `www`; `www.hochzeitslocation.ch` answers with a 301 to the same path without `www`.
- **R-23 (Must, T-18).** A landing page is indexable only when its "index" flag is yes and it lists at least 3 venues; otherwise it carries `noindex,follow`. A URL with filter parameters (`?canton=`, `?guests=`, `?page=`) carries `noindex,follow` and no canonical to another page. Pagination uses real links (`<a href="?page=2">`).
- **R-24 (Must, T-24).** A landing page without its own text shows the placeholder introduction "<count> Hochzeitslocations <in region> – von <min> bis <max> Gäste." No landing page is empty.
- **R-25 (Must, T-21).** `/sitemap.xml` answers 200 and lists every indexable page: venues, regions, kinds, modifiers, guides. (On 2026-12-12 it answers 200; the task reported 500 on 2026-11-07.)
- **R-26 (Must, T-22).** Liechtenstein is a region with its page `/liechtenstein`.
- **R-27 (Should, T-22).** A page `/agb` exists. Its text comes from Toni.

### Search and detail page

- **R-28 (Must, T-19).** The home page search has three inputs: "Wo?" with suggestions (regions, sub-areas, lakes, towns, postcodes), a dropdown of the 10 kinds with search volume (Hochzeitssaal, Restaurant, Hotel, Schloss, Bauernhof & Scheune, Weingut, Villa, Schiff, Garten, Berghaus), and the guest bands. Choosing a region opens its landing page. Choosing a town or postcode opens the list within a radius.
- **R-29 (Must, T-15).** The detail page has the title "<Name> – Hochzeitslocation in <Ort> (<Kanton>)", the name as H1, the full description, gallery, seated and standing capacity, address, map and features, within the limits of R-8. Its breadcrumb goes through the primary region. Its structured data is `EventVenue`/`LocalBusiness` plus `FAQPage` with the 8 standard questions of «FAQ», category "Location-Profil", answered from the venue's data fields.
- **R-30 (Must, T-52).** On every map, the popup of a pin shows the venue's cover photo in a small variant (300–400 px wide, from our own images), then name and town. The whole popup links to the detail page.
- **R-31 (Must, T-53).** Pins show the package: Gratis grey, Standard the normal pin, Premium coloured, larger and always above the others.
- **R-32 (Must, T-20).** Every system text on the public site and in `/konto` addresses the reader with "du". No "Sie", "Ihr", "Ihre" remains as a form of address.

### Brand

- **R-52 (Must, owner 2026-12-12).** The new logo (`docs/reference/logo/`, delivered 2026-12-06 as SVG and PNG, each for light and for dark ground) replaces the old one everywhere it is shown: header, footer, e-mails, `/konto` and the back office.

### Inquiries

- **R-33 (Must, T-48).** The inquiry form has an optional field "Budget" (format in Q-5). Phone and date stay optional. The e-mail to the venue and the inquiry in the CRM show phone, date and budget, whatever the venue's package.
- **R-34 (Must, T-49).** A couple can send one inquiry to several venues: from the Merkliste ("Alle anfragen", with a choice of which) and by ticking venues in a list. Each venue gets its own e-mail with the same details, and the CRM holds one inquiry per venue. One request reaches at most 10 venues.
- **R-35 (Must, T-50).** `/merkliste` (right after "Location merken") and `/konto` do not show the error page "Da ist etwas schiefgelaufen" on a first request. The cause of the errors seen on 2026-11-08 is found and named; a sleeping database is the suspect.

### Texts and editorial pages

- **R-36 (Must, T-23).** A repeatable import writes the page texts from «Toni Texte» into the landing pages. Key: the URL in column E. Mapping: K title, M meta description, O H1, P introduction, Q/R, S/T, U/V the sections, W the FAQ. Only rows with status "fertig" are imported. A second run with unchanged rows changes nothing; a later delivery overwrites the earlier text.
- **R-37 (Must, T-6).** A repeatable import sets Haupt-Art, weitere Arten, Lage and Stil of all venues from «Location-Zuordnung» (columns E–H), matched by slug (column B) or new URL (column O). It reports every row it could not match. The old free-text "Region" values are replaced by canton and municipality.
- **R-38 (Should, T-16).** A guide template at `/ratgeber/<slug>`: title, meta description, H1, content with H2/H3, an optional embedded venue list by filter (for example "Freie Trauung möglich"), FAQ, author, date. `/ratgeber` lists all guides. Staff create and edit guides in the back office.
- **R-39 (Should, T-45).** Pages `/ueber-uns` and `/ratgeber/autor/toni`. Every guide shows an author box (photo, name, link) with `Person`/`Organization` structured data.
- **R-40 (Should, T-17).** An editorial page `/die-schoensten-hochzeitslocations`: a hand-picked, hand-ordered list of venues with a text per venue. It is not a filter result.
- **R-41 (Should, T-7).** The three venues missing on the new site exist and are published: Klostergarten Rheinau, Lenkerhof Gourmet Spa Resort, SILO Rooftop Basel.

### Location account (`/konto`)

- **R-42 (Should, T-34).** A manager can maintain Haupt-Art, weitere Arten, Lage, Stil and Apéro-Location of their venue.
- **R-43 (Should, T-35).** The required field "Gäste max." stands with the basic data at the top of the form.
- **R-44 (Should, T-36).** Saving does not lose input: either one save button for the whole form, fixed at the bottom, or automatic saving. Leaving the page with unsaved changes asks first.
- **R-45 (Should, T-37).** Coordinates come from street, postcode and town through the swisstopo geocoder. The manager can move the pin on a map. Latitude and longitude as numbers are visible only to staff.
- **R-46 (Should, T-38).** Distance and name of the nearest railway station, motorway exit and airport are computed from the coordinates. A manager can at most correct them.
- **R-47 (Should, T-39).** The canton follows postcode and town and is locked for the manager; only staff can change it.
- **R-48 (Should, T-41).** Long checkbox lists are grouped and collapsible. The top of the form shows "Profil zu X % vollständig" and names what is missing.
- **R-49 (Should, T-42).** Haupt-Art and Lage each carry a one-line explanation of what they decide in the search.

### Badge and partner page

- **R-50 (Should, T-47, T-34).** A public page `/backlink` offers the hochzeitslocation.ch badge for download (SVG and PNG, light and dark) and a form: own logo, name, website, e-mail, category (a venue with one of the 13 kinds, or a service provider: Fotograf, Floristik, DJ/Musik, Catering, Planung, Trauredner, Mode/Beauty, Sonstiges), region. After sending, the sender gets the embed code: the badge linked to hochzeitslocation.ch, or to the venue's profile, with the anchor text "hochzeitslocation.ch". A manager finds the same code for their venue in `/konto`.
- **R-51 (Should, T-47).** Each submission appears in the back office with the status "eingereicht". A job fetches the given website and records "Link gefunden" or "nicht gefunden" with the time of the last check. Only after staff approve it does the partner appear, with logo and link, on `/partner`, grouped by category. Nothing is published automatically. The form has spam protection (a challenge and a rate limit) and a privacy notice.

## Flows

**F-1 Couple finds a venue by region.** Home page → types "Vierwald…" in "Wo?" → picks the suggestion "Vierwaldstättersee" → lands on `/vierwaldstaettersee`: introduction, all venues of the region with Premium first, sections, FAQ, related pages → opens a venue at `/location/<slug>` → breadcrumb leads back to the region.

**F-2 Couple asks several venues.** Saves four venues to the Merkliste → opens `/merkliste` → "Alle anfragen" → unticks one → fills in date, guests, budget, message, contact → sends → sees a confirmation naming the three venues. Each venue receives its own e-mail; staff see three inquiries in the CRM.

**F-3 Couple uses the map.** Opens `/in-meiner-naehe` → shares the location → sees grey, normal and coloured pins → taps a coloured pin → the popup shows photo, name, town → taps it → detail page.

**F-4 Venue learns the offer and signs up.** Clicks "Location eintragen" → `/fuer-locations` → compares the three packages → "Gratis eintragen" → registers in `/konto` and creates the entry, or "Standard/Premium anfragen" → sends the contact form → staff get the request and set the package once the deal is closed (invoice outside the application).

**F-5 Staff upgrades a venue.** Opens the venue in the back office → changes the package from Gratis to Standard → the public profile now shows 25 photos, contact details, rooms and Google stars, and no "Ähnliche Locations".

**F-6 Texts arrive.** Toni sets rows in «Toni Texte» to "fertig" → staff (or the owner) run the text import → the landing pages show title, H1, introduction, sections and FAQ; pages without a row keep the placeholder.

**F-7 Old link.** A visitor opens `/hochzeitslocations/luzern` or `/hochzeitslocation/<slug>` → one 301 → `/luzern` or `/location/<slug>`.

## Non-goals

- **The move from deine-hochzeitslocation.ch.** T-25 to T-33 and T-46: Search Console, Semrush, the 535 redirects of the old domain, the target check, the go-live checklist, DNS, the address change, monitoring. The move is Junus's responsibility. This scope is software only.
- **Google Tag Manager, GA4 and a consent banner** (T-44, T-54, T-55). Postponed by the owner on 2026-12-12 and marked "zurückgestellt" in the workbook. The settled decision stands: no consent banner, only the site's own cookieless statistics, which already count views, clicks, Merkliste adds and inquiries per venue.
- **The Partnertool** (T-56, service-provider sign-up). A later scope. Its handout (`https://claude.ai/artifact/TnvaWQiZN4X9Kb6PBn761m`) could not be read when this document was written. R-50 and R-51 are written so that it can extend them.
- **French and Italian texts** (T-43), until Junus decides.
- **The points of the tab «Junus» that are not Mentor tasks:** crawled venues (about 1,200) with a "not yet verified" mark and a claim button, short texts generated from facts, noindex for thin entries, the outreach in waves.
- **Package features that are services or later builds:** the monthly report by e-mail, the blog post, the Instagram post, links from guides, the special offer for free dates as its own page. The price page names them (Q-9).
- **Automatic awarding** of Empfehlung and Beliebte Location by rules. Staff set the award.
- **Online payment.** Invoices are written outside the application, as today.
- **Writing the texts.** Toni writes them; the application imports them.
- **Combination pages other than `/<region>/hochzeitssaal`**, and regions abroad (`/ausland/<land>`). The region model must not prevent them.
- **Letting Googlebot in.** `robots.txt` stays as it is; the owner decides when.
- **Deploying.** Deploys are the owner's alone.

## Constraints

- **Deadline: Wednesday 16 December 2026**, the day the MVP is shown. Four days from the date of this document. The plan builds every Must before any Should and cuts from the end of the list (Q-14).
- **Pre-launch.** The site is online, but there is no paying customer and no sold tier (owner, 2026-12-12), and Googlebot is blocked. The 249 venue entries, their photos and the manager accounts are real content all the same: every migration keeps existing data unless a requirement says "removed" (R-15). The owner takes a database backup before deploying the form change (T-51 asks for it).
- **Source data lives in a Google workbook:** "Seitenstruktur_hochzeitslocation", id `1VZ-YeXqrP1hxeWA7KgiwI4NKkGAOubcFgm9z1BDyckk`. The harness reads it through the Google Sheets connector: the CTO session snapshots the tabs «Mentor», «Seitenstruktur», «Kategorien-Mapping», «Location-Zuordnung», «Ausstattung», «Toni Texte», «FAQ» and «Redirect-Map» into the repository before the first cycle, and teammates work from the snapshots only. The tabs «backlink adressen», «eventlokale Kunden» and «Backlinks» hold third parties' contact data and are not copied.
- **The harness keeps the tab «Mentor» current** through the same connector (owner, 2026-12-12). It writes only column F (Status) and column G (Bemerkung) of the task rows 16–72: "in Arbeit" when the cycle that covers a task starts, "erledigt" when it has landed on `main`, and a short dated remark in German when a task is only partly covered. Postponed tasks carry "zurückgestellt". It changes no other cell and no other tab.
- **`Kategorien_hochzeitslocation.xlsx`** (sheet "Wo-Kategorien": lakes and areas) is cited by T-3 and T-19 and is neither in the repository nor in the workbook (Q-1).
- **Language:** German only. Address form "du". Texts by Toni where a requirement says so; until they arrive, placeholders.
- **Staff:** at most two users. Keep it simple (`docs/product.md` § Principles).
- **One write path:** every change to a venue goes through the same commands, whether staff, a manager or an import makes it.
- **Data protection:** Swiss DSG. No new tracking. The badge form (R-50) stores a name, an e-mail address and a logo and needs a privacy notice.
- **Earlier settled decisions** in `docs/rpi-cycles.md` § Settled decisions stay in force unless a requirement here contradicts one. Known contradictions the plan must record: the tier model (R-7), canton landing pages and their threshold of 5 (R-4, R-23), the detail and listing URLs (R-19).
- **The workbook mentions Next.js** in T-54. That is a mistake of the task's author; the application is Symfony and Twig.

## Stack

Fixed: the existing application. Symfony 7.4 on PHP 8.5, PostgreSQL 18, Doctrine with hand-written SQL migrations, Twig and AssetMapper on the public site without Node, Vue islands only in the back office, the module boundaries of `CLAUDE.md`.

Named by the tasks: the **swisstopo geocoder** for addresses (R-45). Open, decided in the plan: the data source for stations, motorway exits and airports (R-46), and the challenge used against spam (R-51).

## Done means

The owner checks, on the local stack with the seeded and imported data:

1. `/fuer-locations` shows the three packages with prices and the three buttons, and "Location eintragen" in the menu leads there.
2. One venue each as Gratis, Standard and Premium: the profile shows what R-8 says, and changing the package in the back office changes the profile (F-5).
3. `/vierwaldstaettersee` and `/luzern` both list Hotel Himmelrich; `/hochzeitssaal` lists only venues of that kind; Premium venues come first with a badge.
4. Every Prio-1 row of «Seitenstruktur» of type Region, Teilgebiet and Art answers 200 at its URL with a title, an H1 and either Toni's text or the placeholder.
5. The old URLs of F-7 answer with one 301 each; `/sitemap.xml` lists the new URLs and none of the old.
6. The home search opens a region's landing page from a suggestion (F-1).
7. The map shows three kinds of pins and a popup with a photo (F-3).
8. An inquiry with a budget arrives in Mailpit with phone, date and budget; a multiple inquiry to three venues produces three e-mails and three CRM inquiries (F-2).
9. No public page and no `/konto` page addresses the reader with "Sie".
10. `make lint` and `make test` pass, and the UI checks of S11 hold for the changed pages.
11. For each Should that was built: its requirement, checked the same way. The outcome files name the Mentor task numbers they cover, and the tab «Mentor» shows the same state.

## Open questions

Each has the default the plan uses until the owner or Junus says otherwise. Q-2 (tiers to packages) and Q-16 (who updates the workbook) were answered by the owner on 2026-12-12 and are now part of R-7 and § Constraints; the other numbers are unchanged.

| # | Question | Default |
|---|---|---|
| Q-1 | `Kategorien_hochzeitslocation.xlsx` with the lakes and areas is missing. What are the values of "See / Gegend" (R-3) and the lake suggestions (R-28)? | The lakes and areas that are Teilgebiet rows in «Seitenstruktur» (Bodensee, Zürichsee, Vierwaldstättersee, Rhein, Sempachersee, Hallwilersee, Murtensee, Lago Maggiore, Emmental and the others). The owner adds the file to `docs/reference/` when he has it. |
| Q-3 | T-2 lists five Lage values, «Ausstattung» six (with "Im Wald"). T-3 lists seven Stil values plus two free ones, «Ausstattung» nine. | The newer tab «Ausstattung» wins: six and nine. |
| Q-4 | T-9 asks for a page per kind "with a landing page (10)", but «Seitenstruktur» has no row for `/hotel`, Garten & Pavillon or Berghaus & Alp; it has `/mit-uebernachtung`, `/im-freien` and `/berge` instead. T-12 redirects the old hotel page to `/hotel`. | «Seitenstruktur» column D wins. Kinds without a row are filters on `/locations` only. The old hotel page redirects to `/mit-uebernachtung`. |
| Q-5 | Format of the budget field (T-48: "per guest in 3 steps or total"). | A select with the three price bands per guest that «FAQ» defines (under CHF 120, CHF 120–200, over CHF 200) and "noch offen". |
| Q-6 | Colours and size of the three pins (T-53: "clarify with Junus or the designer"). | Gratis the neutral grey of the design tokens, Standard today's pin, Premium the accent colour at 1.25 times the size. |
| Q-7 | How does a venue pay (T-0: "clarify with Junus")? | By invoice outside the application, as today. |
| Q-8 | The blog post, the founding offer and the contract terms (tab «Junus» 2–4) are not yet decided, but T-0 puts them on the price page. | The page shows them as T-0 says. The texts are staff-editable (R-10), so Junus can change them without a deploy. |
| Q-9 | The price page names package features that this scope does not build (monthly report, "Mehrfachanfragen ähnlicher Locations", special offer for free dates, links from guides). | The page names them as part of the offer. None is built here. |
| Q-10 | Should venues enter French or Italian texts (T-43, a question to Junus)? | No. German only. |
| Q-11 | Does "du" (R-32) also apply to e-mails? | Yes: to every e-mail to couples and to managers. Not to the back office. |
| Q-12 | Where does the content of the three missing venues come from (R-41)? `docs/product.md` counts 249 live venues, the workbook 247 plus 3 missing. | The owner's Wix export in `content/owner/`. The cycle first checks whether the three already exist under another slug. |
| Q-13 | Priorities this document assigned without the owner naming them. | Must: T-5, T-13, T-21, T-23, T-50, the Liechtenstein part of T-22, and from T-51 the package limits, the price fields, the Hochzeitspakete and the three questions. Should: T-7, T-34, the `/agb` part of T-22, the rest of T-51 and T-40. |
| Q-14 | The deadline leaves four days for 35 Must requirements (17 more are Should). | Every Must before any Should, in the order of the sections above. What has not landed by 16 December stays in the plan and is built after it. The demo shows what has landed. |
| Q-15 | The Partnertool handout and the document "Locationeinträge: Vergleich und Vorschläge" are not readable from a harness session. | Not needed for this scope. For the Partnertool scope the owner puts the handout's text into the repository. |
| Q-17 | The Hochzeitssaal page's rule is "kind = Saal, capacity ≥ 80" («Seitenstruktur»). Does a hall for 60 guests appear nowhere under its own kind? | As the tab says: it is not on `/hochzeitssaal`, and it is found on `/locations` with the kind filter. |
