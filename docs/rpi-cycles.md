# Hochzeitslocation: RPI cycles

_Last updated: 2026-12-12 · Source of scope: `docs/scope.md` · Who runs it: the CTO playbook (skill `dark-factory:cto-playbook`)_

We are restructuring hochzeitslocation.ch, a Swiss wedding-venue listing site that is online with 249 venues, for an investor demo on **Wednesday 16 December 2026**: pages for what couples search (regions, kinds of venue, short URLs) and a package model (Gratis, Standard, Premium) that a venue can see and buy. The scope document is the scope. This file turns it into `/rpi` cycles and sets the order.

The application exists. Cycles #0–#57 built it under an earlier plan, which is archived unchanged as `docs/rpi-cycles-v1.md`. Nobody reads that file as a whole. Cycle numbers below #58, gate IDs `Q1`–`Q20` and requirement IDs such as `LP-5` or `MK-1` in `CLAUDE.md` and `.claude/rules/` point into it. What those cycles built is described in the module notes `.claude/rules/module-<name>.md`, which are the handoff for everything before #58.

One cycle = one slug = one pass through Research → Plan → Implement → Review. A cycle ends with the gates green and exactly one commit on `main`. Cycles are grouped in **waves**: cycles in the same wave depend only on earlier waves, so they run in parallel, each in its own **lane** (git worktree + ports).

**Reading guide (context budget).** A session working on a cycle reads: this file from the top down to the end of **Settled decisions**, then the rows of **Requirements** for the IDs in its cycle's overview row (each row names the section of `docs/scope.md` to read), **Reference material**, its own cycle section, and the outcome files `docs/outcomes/<nn>-<slug>.md` of the cycles in its "Depends on" column. Nothing else from this file, no section of the scope document beyond those the requirement rows name, and nothing from `docs/rpi-cycles-v1.md` beyond a section this file names.

## How to run a cycle

The CTO session assigns cycles to teammates (the CTO playbook, skill `dark-factory:cto-playbook`); a teammate follows the teammate guide (skill `dark-factory:teammate`). The RPI commands come from the `rpi` plugin.

1. `/rpi-research <slug>`: the task description is the cycle's section below plus **Settled decisions**. Cycles marked **Plan** in the overview start at `/rpi-plan <slug>`.
2. Then `/rpi-plan <slug>` → `/rpi-implement <slug>` → `/rpi-review <slug>`. RPI asks for `/clear` between phases. A teammate cannot clear itself, so **a phase boundary is a session boundary**: the CTO ends the teammate and starts a fresh one for the next phase. The artifact on disk is the only handoff.
3. RPI's "the human reviews before `/clear`" checkpoints go to the CTO, never to the owner. The teammate ends each phase with the short report from the teammate guide; the CTO accepts it or sends it back.
4. If the review says `Needs Rework`, the cycle re-enters the phase the review names. A cycle counts as done only when its review says `Complete` and its commit is on `main`.
5. The implementation session writes `docs/outcomes/<nn>-<slug>.md`, and the review session corrects it before it lands the cycle, so the file is part of the cycle's commit: interfaces, names, commands, deviations, decisions taken, the Mentor task numbers (`T-n`) it covers fully or partly, and what is carried forward. It is the handoff to later cycles, so write it for a reader who has not seen the code. Keep it under 80 lines.
6. The CTO then sets the cycle's row in the overview to `✅ Done`. Only the CTO edits this file.

Artifacts land in `.rpi-tracking/{research,plans,changes,reviews}/<date>/<slug>-*.md` inside the lane's worktree (git-ignored). `harness lane close` copies them to the main checkout before it removes the worktree.

## Important

- **Never ask the owner to decide.** Apply your own recommendation, record it (research artifact, then the outcome file) and move on. The only exceptions are the **Owner gates** below, and each of those has a default.
- **One commit per cycle**, made by `harness land`. The subject is `<slug>: <what it delivers>`. Rework after landing goes in a new commit on top. Commit rules: `CLAUDE.md` § Git.
- **The app stays runnable.** After every cycle, `make init` works in a fresh lane, `make db-fresh && make seed` loads the demo data, and `http://localhost:${NGINX_HOST_PORT}/health` answers `{"status":"ok"}`.
- **Tests are part of the cycle**, not of a later one. Every rule a cycle implements has a test in it.
- **No secrets and no personal data in the repository.** The real venue content (`content/`, `CONTENT_ROOT`, `MEDIA_ROOT`) is git-ignored and exists only in the main checkout. A lane has the demo data only: tests and checks use fixtures in the shape of the real data, never the real data.
- **Scope is the scope document.** A cycle that finds a gap writes it under "Carried forward" in its outcome file; the CTO decides whether it becomes a cycle.
- **Must before Should.** #58–#78 and #87 are Must, #79–#86 are Should. The CTO opens a Should lane only when no Must cycle is ready and waiting for a lane.
- **Existing data is real.** 249 venues, their photos and the manager accounts are live. A migration keeps data unless a requirement says "removed". A migration that re-keys, merges or deletes rows gets a section in `docs/operations.md` with a read-only count query the owner runs before the deploy, and says what each outcome means. Never state what production holds; the count decides.
- **Nobody deploys, and nobody changes `robots.txt`'s block of Googlebot.** Both are the owner's.
- **The workbook.** Before W0 the CTO snapshots the tabs «Mentor», «Seitenstruktur», «Kategorien-Mapping», «Location-Zuordnung», «Ausstattung», «Toni Texte», «FAQ» and «Redirect-Map» of the Google workbook (id in `docs/scope.md` § Constraints) into `docs/harness/workbook/<tab>.csv` and commits them with the harness files (S23, G2). Teammates read the snapshots only and never call the Sheets connector. The tabs «backlink adressen», «eventlokale Kunden» and «Backlinks» are never copied.
- **The tab «Mentor».** Only the CTO writes to the workbook, and only columns F (Status) and G (Bemerkung) of rows 16–72 of «Mentor»: "in Arbeit" when the first cycle covering a task starts, "erledigt" when the last one has landed, a short dated remark in German when a task is only partly covered. The Requirements table below maps each requirement to its `T-n`.
- **UI cycles** build from the existing components and tokens (`templates/components/`, `assets/styles/`, the styleguide) and compare each changed page at 390 px and 1440 px with a neighbouring existing page; `docs/reference/public/` is the drawn reference for the pages that existed before. Back-office screens follow `docs/reference/admin/`. With no browser tools in the session, run `make lighthouse` and `make validate-html` and say so in the outcome file.
- **New copy is German, addresses the reader with "du"**, and goes into the module's catalogue (S4). Placeholder texts are plain and short; Toni's texts replace them through the import (#75) or the back office.

## Running cycles in parallel

1. **One lane per cycle.** `harness lane open <slug> --no-install` (local rule L-1) creates the worktree `.claude/worktrees/<slug>` on branch `<slug>` from `origin/main` and assigns a lane letter and port. A session enters it with `EnterWorktree` and its `path`. Two cycles never share a working tree, and nobody builds in the main checkout.
2. **Ports.** Each lane is its own Compose project with its own containers, Postgres volume and `app_test`. Export the lane's ports before `make init` or `make up` (`CLAUDE.md` § Local ports and parallel lanes). `harness land` runs the gates in the lane, so the lane's stack must be up.

   | Lane | `NGINX_HOST_PORT` | `DB_HOST_PORT` | `MAILPIT_HOST_PORT` |
   |---|---|---|---|
   | main checkout (CTO, read-only use) | 8080 | 5432 | 8025 |
   | A | 8001 | 5433 | 8026 |
   | B | 8002 | 5434 | 8027 |
   | C | 8003 | 5435 | 8028 |
   | D | 8004 | 5436 | 8029 |

   Never run two `phpunit` processes in one lane (`CLAUDE.md` § Testing). If a new lane fails at network create, pin a `10.247.x.0/24` subnet in the lane's `compose.override.yaml`; never prune networks.
3. **Finishing.** After the review is `Complete`: `harness land -m "<slug>: <subject>"` in the lane. It rebases onto `origin/main`, squashes to one commit, runs the gates (`make lint`, `make test`), and pushes to `main`; if the push is rejected it rebases, tests and pushes again. Then the CTO runs `harness lane close <slug>`.
4. **Migrations.** Name each migration `VersionYYYYMMDDHHMMSS` from the wall clock at the moment it is written. Hand-written SQL, each with a `down()`. The **Schema** column of the overview says which cycle may create or alter which table; no table has two such cycles in one wave. The tables `venue_reviews` and `venue_rating_highlights` wait for the owner's drop (branch `google-rating-drop`): no cycle touches them.
5. **Hotspot files.** Some files are owned by one cycle per wave. The others fill the slots it left and never restructure it:

   | File | Owner | Others may |
   |---|---|---|
   | `composer.json`, `composer.lock`, `admin-ui/package*.json`, `Makefile`, `compose.yaml`, `.github/workflows/*` | #58 | add a dependency only with a one-line reason in the outcome file (none is expected); on a lock conflict take `main`'s file and run the add command again |
   | `tests/Architecture/ArchitectureRules.php` (`MODULES`), `config/packages/security.yaml` | nobody: no new module and no new firewall in this plan | nothing; a need for one goes to the CTO |
   | `templates/base.html.twig`, `templates/layout/*` (header, phone menu, footer) | W0 #87 (the logo lines only) · W1 #67 | W4+: append one footer link for their own page |
   | `templates/search/_card.html.twig` | W0 #59 · W1 #65 · W2 #74 | nothing |
   | `templates/venues/detail/*` and the detail read model | W0 #59 · W1 #69 · W2 #71 · W3 #77 · W4 #79 | #65 changes only the badge call |
   | `src/Search/ReadModel/SearchCriteria.php`, `ListingSql`, the filter overlays `templates/search/filter/*` | W0 #59 · W1 #66 · W3 #78 · W4 #79 | #65 changes only the `ORDER BY` and the card's package fields; #71 only limits the card's photo query; #72 and #74 read them |
   | `translations/*`: wording of existing lines | #61 | add keys for their own feature in "du", in their module's file; delete keys of a feature they remove. On a rebase conflict the later cycle keeps its own lines and applies "du" to them |
   | `src/Story/DemoStory.php`, `src/Factory/VenueFactory.php`, `docs/content-format.md` with its schema, the venue content import | W0 #59 · W1 #65 · W2 #70 · W4 #79 · W5 #83 | add a story or factory file of their own and one line in `AppStory` |
   | `src/Cms/ValueObject/VenueCard.php` (card registry) and `src/Cms/Form/VenueEditorForms.php`, `assets/styles/app.scss`, `assets/styles/admin.scss`, `admin-ui/src/islands.js` | as before (v1) | append one line for their own card, partial or island |
   | Sitemap (`Seo\PagesSitemap`, `Seo\Extension\LandingPageCatalogue`) | #66 | #80, #81, #84 add their pages through the extension point #66 leaves |
   | `docs/operations.md` | — | append their own runbook section |
   | `CLAUDE.md`, `.claude/rules/*` | v1 #0 | append to their own module's rule file; correct a line there that their cycle made false |
   | `docs/product.md` | the product owner | nothing; what should change goes into the outcome file |
   | `docs/rpi-cycles.md`, `docs/rpi-cycles-v1.md`, `docs/harness/*` | CTO | nothing |

6. **Concurrency.** Four lanes at most. The rebase step and the CTO's attention are the bottleneck beyond that.

## Overview and order of execution

Size is a guess for budgeting sessions: S, M, or L (L may need a mid-phase handoff). Requirements are the `R-n` of `docs/scope.md`.

| # | Slug | Wave | Requirements | Depends on | Schema | Gate | Start at | Size | Status |
|---|---|---|---|---|---|---|---|---|---|
| 58 | `ci-harness-shape` | W0 | — (harness) | — | — | G1 | Plan | S | ✅ Done |
| 59 | `venue-kinds` | W0 | R-1, R-2, R-3 | — | `venues` (main kind, apéro), `taxonomy_terms`, `venue_terms` | G4 | Research | L | ✅ Done |
| 60 | `regions` | W0 | R-3, R-4, R-5, R-6, R-20, R-26 | — | creates `regions`, `venue_regions` | G3 | Research | L | ✅ Done |
| 61 | `du-tone` | W0 | R-32 | — | — | G10 | Plan | M | ✅ Done |
| 62 | `inquiry-budget` | W0 | R-33 | — | `inquiries` (budget) | G6 | Plan | S | ✅ Done |
| 63 | `first-request-errors` | W0 | R-35 | — | — | — | Research | S | ✅ Done |
| 64 | `url-move` | W0 | R-19, R-21, R-22 | — | — | — | Plan | M | ✅ Done |
| 65 | `packages` | W1 | R-7, R-9 | 59 | `venues` (package, award; drops tier), `crm_deals` (tier → package) | G8, G15 | Research | L | ✅ Done |
| 66 | `landing-pages` | W1 | R-17, R-18, R-19, R-20, R-21, R-23, R-24, R-25, R-26 | 59, 60 | creates `landing_pages`; `content_blocks` (old landing keys) | G5, G14, G16 | Research | L | ✅ Done |
| 67 | `price-page` | W1 | R-10, R-11 | — | `crm_activity_types` (one row) | G8, G9 | Research | M | ✅ Done |
| 68 | `venue-classification` | W1 | R-2, R-37 | 59, 60 | — (data only) | — | Plan | S | ✅ Done |
| 69 | `detail-head` | W1 | R-29 | 59, 60, 64 | — | — | Research | M | ✅ Done |
| 70 | `venue-form-prices` | W2 | R-12, R-13 | 65 | `venues` (prices, video), `venue_translations` (three answers), creates `venue_wedding_packages`, `venue_partners` | — | Research | L | ✅ Done |
| 71 | `profile-by-package` | W2 | R-8 | 65, 69 | — | — | Research | M | ✅ Done |
| 72 | `home-search` | W2 | R-28 | 59, 60, 66 | — | G3 | Research | M | ✅ Done |
| 73 | `map-pins` | W2 | R-30, R-31 | 64, 65 | — | G7 | Research | M | ✅ Done |
| 74 | `multi-inquiry` | W2 | R-34 | 62, 65, 66 | `inquiries` (batch) | — | Research | M | ✅ Done |
| 75 | `text-import` | W2 | R-36 | 66 | — (data only) | G16 | Plan | S | ✅ Done |
| 76 | `landing-admin` | W2 | R-4, R-5, R-20 | 60, 66 | creates `landing_page_slug_history` (D-033) | — | Research | M | ✅ Done |
| 77 | `profile-prices-content` | W3 | R-8, R-12, R-13 | 70, 71 | — | — | Plan | M | ✅ Done |
| 78 | `filter-set` | W3 | R-16 | 59, 66, 70 | — | — | Research | M | ✅ Done |
| 79 | `form-ausstattung` | W4 | R-14, R-16 | 70, 77, 78 | `venues`, `taxonomy_terms`, `venue_terms`, `rooms`, `venue_translations` (offer text, D-039) | — | Research | L | ✅ Done |
| 80 | `guides` | W4 | R-38, R-39, R-19, R-25 | 66, 67 | creates `guides`, `authors` | — | Research | M | ✅ Done |
| 81 | `curated-list` | W4 | R-40, R-27 | 64, 66, 67 | creates `curated_list_entries` | — | Research | S | ✅ Done |
| 82 | `missing-venues` | W4 | R-41 | 68 | — (content only) | G11 | Research | S | ✅ Done |
| 83 | `form-cleanup` | W5 | R-15 | 79 | `venues`, `taxonomy_terms`, `venue_terms`, `rooms`, `venue_translations`; creates `venue_faq_entries` | — | Research | L | ✅ Done |
| 84 | `badge-partner` | W5 | R-50, R-51 | 59, 60, 67 | creates `partner_submissions` | — | Research | L | ✅ Done |
| 85 | `geo-auto` | W6 | R-45, R-46, R-47 | 60, 83 | `venues` (distances), creates `transport_points` | — | Research | L | ✅ Done |
| 86 | `konto-form` | W7 | R-42, R-43, R-44, R-48, R-49 | 83, 85 | — | — | Research | M | ✅ Done |
| 87 | `logo` | W0 | R-52 | — | — | — | Plan | S | ✅ Done |

### Waves at a glance

```
W0  #59 venue-kinds  ‖  #60 regions  ‖  #61 du-tone  ‖  #64 url-move   then in freed lanes: #87 logo, #58 ci-harness-shape, #62 inquiry-budget, #63 first-request-errors
W1  #65 packages  ‖  #66 landing-pages  ‖  #69 detail-head  ‖  #67 price-page  ‖  #68 venue-classification
W2  #71 profile-by-package  ‖  #70 venue-form-prices  ‖  #72 home-search  ‖  #74 multi-inquiry   then: #73 map-pins, #75 text-import, #76 landing-admin
W3  #77 profile-prices-content  ‖  #78 filter-set                          (last Must)
W4  #79 form-ausstattung  ‖  #80 guides  ‖  #81 curated-list  ‖  #82 missing-venues   (Should from here)
W5  #83 form-cleanup  ‖  #84 badge-partner
W6  #85 geo-auto
W7  #86 konto-form
```

A wave may hold more cycles than lanes. The CTO starts them in the order written and fills a lane as soon as it is free.

**Critical path:** #59 → #65 → #70 → #77 (the `venues` table changes once per wave), and #59 + #60 → #66 → #72. Start #59 and #60 first.

**Milestones.** To look at the result, the owner pulls `main` in the main checkout and runs `make db-migrate && make admin-build` (and the imports of #68 and #75 for the real data).
- After W0: the new logo; the new kinds, Lage and Stil; regions with their venues in the back office; `/location/<slug>`; "du" everywhere; the budget field.
- After W1: packages in the back office and in the ranking; every landing page of «Seitenstruktur» at its short URL; `/fuer-locations`; the old URLs redirect. Items 1, 3, 4, 5 and 9 of the scope's "Done means".
- After W2: the profile follows the package; home search; pins; multiple inquiry; Toni's texts. Items 2, 6, 7 and 8.
- After W3: every Must.

**What can move.** #58, #62, #63, #64, #67 and #87 depend on nothing and fill any free lane. #68, #73, #75 and #76 are not on the critical path and may slip past the demo. #80, #81 and #82 need only W1 and may start as soon as no Must waits for a lane; they create tables of their own and alter none.

**Cut line.** The demo of 16 December shows what has landed (G13). If time runs short, cut from the end of this list: #76, #75, #73, #78, #77, #74, #72. Never cut #59, #60, #65, #66, #67 or #71: they are the two things the investors come to see. #87 is small and lands in W0. W4–W7 land after the demo.

## Owner gates

Every gate has a default, so no cycle is blocked as a whole. The CTO records answers here and in `docs/harness/DECISIONS.md`. "Q-n" is the open question of that number in `docs/scope.md`.

| ID | Question | Default until answered | Affects |
|---|---|---|---|
| G1 | Where does the repository live? | Answered: `origin` is `github.com/cvtmal/hochzeitslocation-symfony`. A push that answers "Repository not found" means the wrong `gh` account is active: Owner inbox ("`gh auth switch` to cvtmal"), never a token. | all |
| G2 | Can the CTO session read and write the workbook through the Google Sheets connector? | Yes. If a tab cannot be read, or a snapshot's row or column count does not match the sheet, the owner exports that tab with File → Download → CSV into `docs/harness/workbook/`; until then the cycles that need it build against fixtures in the tab's shape. If writing fails, the «Mentor» updates wait in the Owner inbox. | CTO, #59, #60, #66, #68, #75 |
| G3 | Q-1: the file with the lakes and areas is missing. | The lakes and areas are the Teilgebiet rows of «Seitenstruktur» that are not a canton, a town or a district: they are the regions with `stated = true` (S20). | #60, #72 |
| G4 | Q-3: five or six Lage values, seven or nine Stil values? | «Ausstattung» wins: six and nine (S18). | #59 |
| G5 | Q-4: kinds without a row in «Seitenstruktur» (Hotel, Garten & Pavillon, Berghaus & Alp, …). | No page of their own; they are filters on `/locations`. The old hotel page redirects to `/mit-uebernachtung`. | #66, #72 |
| G6 | Q-5: format of the budget field. | A select: under CHF 120, CHF 120–200, over CHF 200 per guest, "noch offen". | #62 |
| G7 | Q-6: colours and size of the pins. | Gratis the neutral grey token, Standard today's pin, Premium the accent colour at 1.25 times the size and on top. | #73 |
| G8 | Q-7: how does a venue pay? | By invoice outside the application. No payment code. | #65, #67 |
| G9 | Q-8, Q-9: undecided offers and unbuilt features on the price page. | The page shows them as T-0 says, as staff-editable text. None of them is built. | #67 |
| G10 | Q-11: "du" in e-mails too? | Yes, in every e-mail to couples and managers. The back office keeps its wording. | #61 |
| G11 | Q-12: source of the three missing venues. | The owner's Wix export in the main checkout's `content/owner/`. The cycle first checks whether each exists under another slug. | #82 |
| G12 | Q-13: priorities the scope assigned itself. | As the scope lists them. | all |
| G13 | Q-14: four days for 35 Must requirements. | Every Must before any Should; the demo shows what has landed; the rest follows. | all |
| G14 | Q-17: a hall for fewer than 80 guests is on no kind page. | As «Seitenstruktur» says: not on `/hochzeitssaal`, found on `/locations` with the kind filter. | #66 |
| G15 | v1 wrote the CRM task "Rechnung stellen" 30 days after the first publication of a new entry, because new entries were paid (v1 Q20). New entries are now Gratis. | No task on a first publication any more. Setting a venue's package to Standard or Premium writes the task, due the same day. | #65 |
| G16 | Toni's texts are not all there. | Every landing page shows the placeholder of R-24 until the import brings its text. | #66, #75 |

## Settled decisions

Settled now so that parallel cycles do not each decide them differently. A cycle that finds strong evidence against one records it in its research and continues on the settled path. A settled decision changes only by a CTO edit to this file.

S1–S17 keep the numbers of the earlier plan, because `CLAUDE.md` and `.claude/rules/` cite them. Each is given here in short, with what this scope changes marked **Changed**. The full text is the section of the same number in `docs/rpi-cycles-v1.md`; read it only when your cycle works inside that topic.

### S1. Stack

Symfony 7.4 on PHP 8.5, PostgreSQL 18 (`pg_trgm`, `unaccent`, `cube`, `earthdistance`), Doctrine ORM 3 / DBAL 4, Twig, AssetMapper, Sass through the dart-sass binary, Docker Compose for everything. No Node at runtime; no JS framework or library on the public site. Vue 3 islands only in `/admin`. The only third-party scripts are Google's on the near-me page and in the rating box of a venue page. No new Composer or npm package is expected in this plan.

### S2. Architecture

Module-first monolith, `src/<Module>/<Layer>/`. Modules, layers and allowed dependencies are the tables in `CLAUDE.md` § Architecture; phpat enforces them in `make phpstan`. Public reads go controller → `ReadModel` (DBAL, `final readonly` view objects); writes go command → `command.bus` → handler; no query bus. **No new module in this plan.** A public page that a back-office module must know about is published as an event or through a `Shared\Extension` interface, never by a dependency of a public module on `Admin`, `Cms`, `Crm` or `Portal`.

### S3. Frontend

Twig components under `templates/components/`, one Sass partial per component, design tokens as CSS custom properties, vanilla ES modules loaded only on the pages that need them, an inline Lucide sprite. Progressive enhancement: every form and every filter works without JS. Details: `.claude/rules/frontend.md`.

### S4. Internationalisation

German only. One ICU catalogue per module, no user-facing string outside a catalogue. Fixed vocabularies are enums or code-keyed rows with labels in catalogues. Every public route is declared in the localized form (`path: ['de' => '/…']`). Query parameters are language-neutral codes. Details: `.claude/rules/i18n.md`.

### S5. URLs

**Changed (R-19 to R-22).** Every public address sits directly under the domain:

| Path | Page | Was |
|---|---|---|
| `/` | home | same |
| `/locations` (`?page=`) | the full list with every filter | `/hochzeitslocations` |
| `/location/{slug}` with `/anfrage`, `/telefon`, `.md` | venue | `/hochzeitslocation/{slug}` |
| `/in-meiner-naehe` | near-me | `/hochzeitslocation-in-meiner-naehe` |
| `/{slug}` | landing page of a region, kind or modifier | `/hochzeitslocations/{canton or building}` |
| `/{region}/hochzeitssaal` | the only combination | — |
| `/fuer-locations`, `/ratgeber`, `/ratgeber/{slug}`, `/ratgeber/autor/{slug}`, `/ueber-uns`, `/agb`, `/die-schoensten-hochzeitslocations`, `/backlink`, `/partner`, `/anfrage` | fixed pages | — |

- Slugs are exactly those of «Seitenstruktur» column D.
- **Route names do not change** (`home`, `listing`, the venue routes, …). Templates and tests link by name, so a path changes in one attribute.
- The landing route is the last public route. Fixed paths always win; an unknown slug is a 404.
- A slug is refused when it equals a first path segment of any route or one of the names in R-20. `Shared\Routing\ReservedPaths` (built by #60) answers that from the router, so the list is never typed twice.
- Old URLs answer with **one** 301, as Symfony routes with tests, never as a chain. `www` and `http` stay in `public/.htaccess`, which already redirects them in one hop.
- A URL with a filter parameter carries `noindex,follow` and no canonical to another page. Pagination uses real links.

### S6. Ranking

**Changed (R-9).** Lists order by `package_rank` (Premium 1, Standard 2, Gratis 3), then by the daily shuffle `md5(venue_id || seed)` with the seed today's date in Europe/Zurich, then by id. An award is a badge only and does not rank.

### S7. Merkliste without login

Unchanged: the cookie `merkliste` holds venue numbers, public pages never read it server-side, `/merkliste` is `private, no-store` and `noindex`.

### S8. Content files, then the CMS

Unchanged: the database is the master; the file import is a bulk path that dispatches the same `Venues` commands and never overwrites a CMS edit unasked. A cycle that changes the venue model changes the content format (`docs/content-format.md` and its schema) in the same commit.

### S9. Images

Unchanged: originals outside `public/`, derivatives generated at import or upload time at 360/640/960/1280/1920 px, `<picture>` with AVIF, WebP and JPEG.

### S10. Caching

Unchanged: public GET pages start no session, set no cookie and send `Cache-Control: public, s-maxage=86400, stale-while-revalidate=86400` (`PublicCache::page()` since #19; corrected by CTO-6 from "600" after #67's review). Every write that changes a public page purges the cache. Only `/admin` and `/konto` have a session. Every new public page follows this, including the pages with forms (S22).

### S11. Budgets and quality gates

Unchanged, and no budget is raised: mobile Lighthouse ≥ 95 in all four categories, LCP ≤ 2.0 s, CLS ≤ 0.05, TBT ≤ 100 ms; listing HTML ≤ 60 KB gzip; CSS ≤ 25 KB gzip; our own JS ≤ 15 KB gzip per page; ≤ 2 font files; uncached p95 ≤ 200 ms for a list and ≤ 120 ms for a venue. The group `overlay.js + live-count.js + region-filter.js` has 12 bytes left: nobody adds to those three files. Every cycle: `make cs-fix` → `make lint` → `make test` → `make perf-check`. Every public UI cycle also: the 390 / 1440 px comparison, `make lighthouse URL=…` and `make validate-html URL=…` on the pages it touched, and a keyboard-only walkthrough. Every back-office UI cycle instead: `docs/reference/admin/` at 1440 px, usable at 390 px, Lighthouse Accessibility ≥ 95 on one screen, `make admin-lint` and `make admin-test`.

### S12. Back office (`/admin`)

Unchanged: staff only, 2FA switched off but kept (`ADMIN_TOTP_REQUIRED`, owner 2026-12-30), roles `admin` and `editor`, server pages with Vue islands where interaction pays off, extension points in `Admin\Extension` (navigation item, dashboard widget, record tab, record panel, search provider, timeline activity type), the audit log for every `AuditableCommand`, stale-edit checks. A new screen plugs in through an extension point and does not edit the shell. Details: `.claude/rules/module-admin.md`.

### S13. CRM model

Unchanged, except **Changed (R-7):** a deal sells a package (`standard`, `premium`), no longer a tier. A Location is a company with at most one Eintrag; contacts are a card on it; couples exist only as Anfragen.

### S14. Owner data

Unchanged and historical: the Wix CSV was the only production source. "Nothing is inferred" still holds: a fact is set only when a venue or staff stated it. **Changed:** the building vocabulary of S14 is replaced by S18, and the workbook is the source for the re-keying.

### S15. Brand design

Unchanged look: warm, light, one strong pink, Figtree, the tokens and contrast pairs of v1 S15. **Changed:** the tone of address is "du" again (R-32); the home search gets a "Wo?" field with suggestions (R-28); `/ratgeber` and `/partner` exist (R-38, R-51).

### S16. Location-Konten (`/konto`)

Unchanged: module `Portal`, own users, firewall and session; registration by e-mail link; the first publication and every return from offline go through staff; one write path through the `Venues` commands; `Portal` reuses `Cms\Form`, so a form change in the back office changes the manager's form too. **Changed:** a new location starts with the package `free`; package and award stay with staff; the invoice task follows G15.

### S17. Statistik

Unchanged: cookieless, the beacon writes to a day file and never opens the database, one ingest job. No new tracking in this plan.

### S18. Vocabulary (R-1 to R-3)

- **Kinds** (`Venues\ValueObject\VenueKind`, labels in the `venues` catalogue): `hall` Hochzeitssaal & Eventlokal, `restaurant` Restaurant & Gasthof, `hotel` Hotel, `castle` Schloss & Burg, `farm_barn` Bauernhof & Scheune, `winery` Weingut, `villa` Villa & Herrenhaus, `ship` Schiff, `industrial_loft` Industrie & Loft, `garden_pavilion` Garten & Pavillon, `mountain_lodge` Berghaus & Alp, `monastery_chapel` Kloster & Kapelle, `special` Besondere Location.
- A venue has one **Haupt-Art** in `venues.main_kind` and up to three **weitere Arten** as terms of the group `kind`; the Haupt-Art is not repeated there. A published venue has a Haupt-Art. The card and the head of the venue page show the Haupt-Art; the breadcrumb is R-29's (Home → primary region → venue) and does not name it. The kind filter and a kind's landing page match the Haupt-Art and the weitere Arten alike. The query parameter is `kind[]`.
- The term group `building`, its 39 codes, its filter, its pages and its catalogue keys are removed by #59; every venue is re-keyed by «Kategorien-Mapping».
- **Lage** is the term group `setting` with `lake`, `river`, `mountains`, `countryside`, `city` (existing) and `forest` (new). `lake` is added by the system when a venue belongs to a region with `is_lake` (#68).
- **Stil** is the new term group `style`: `romantic`, `rustic`, `elegant`, `modern`, `industrial`, `historic`, `natural`, `boho`, `vintage`. Parameter `style[]`.
- **Apéro-Location** is `venues.apero_location` (boolean). The free text `ambience` stays as the one-sentence tagline.
- **See / Gegend** is not a term group: it is the venue's stated regions (S20).

### S19. Packages and awards (R-7 to R-9)

- `venues.package`: `free`, `standard`, `premium` (`Venues\ValueObject\Package`, labels Gratis, Standard, Premium). `venues.award`: NULL, `empfehlung`, `beliebte_location` (`Venues\ValueObject\Award`). `venues.tier`, `tier_rank` and `Tier` are gone after #65; `package_rank` is a generated column.
- Data migration: every venue becomes `free`; a venue whose tier was `empfehlung` or `beliebte_location` keeps it as its award. A deal's tier `premium` or `top_premium` becomes the package `premium`; any other deal tier becomes NULL.
- **What a package shows is decided in one place:** `Package` answers the table of R-8 through methods (`photoLimit()`, `documentLimit()`, `weddingPackageLimit()`, `partnerLimit()`, `showsContact()`, `showsRooms()`, `showsPrices()`, `showsFaq()`, `showsGoogleRating()`, `showsVideo()`, `showsSimilar()`, `followsWebsiteLink()`, `showsStandardFields()`, and `isPaid()`, `hasBadge()`, `highlightsWeddingPackages()`). #65 builds and unit-tests it; #71 and #77 only call it. No template and no SQL holds a package rule of its own.
- Limits hide, they never delete. The back office and `/konto` always show everything a venue has, and say what the package hides. A list card never shows more photos than the venue's profile would.
- The inquiry form is shown for every package, with phone, date and budget.

### S20. Regions (R-4 to R-6)

- `regions` (module `Geo`): `slug` (unique), `name`, `type` (`hub`, `area`), `parent_id`, `main_keyword`, `is_lake`, `stated` (a venue may state it as its See / Gegend), and one rule. A rule has up to three parts, and a venue matches when any part matches: canton codes, town ids, circles (a town and a radius in km). "Gemeinde" in the scope is a row of `towns`.
- `venue_regions` (module `Venues`): `venue_id`, `region_id`, `source` (`rule`, `stated`), `is_primary`, `primary_locked`. One Venues handler writes it: whenever a venue is created, relocated or imported, and for every venue when a region's rule changes. A stated region is added by staff or a manager and survives a recomputation.
- A venue belongs to any number of regions and has exactly one primary region when it has any. Proposal: an `area` before a `hub`; among several, the one with the narrowest rule in the order town list, circle, canton list; then by name. Staff can set another one; `primary_locked` keeps it.
- The canton stays `venues.canton`. Cantons have no page; the `canton` filter stays.
- Regions and their rules are seeded by a migration from «Seitenstruktur» (types Region (Hub) and Teilgebiet with a URL). The migration resolves towns by official name and canton and fails loudly on a miss. Staff maintain them in the back office afterwards (#76).
- The region model allows regions abroad and more combination pages later; nothing of either is built.

### S21. Landing pages and editorial pages (R-17 to R-26, R-36, R-38, R-40)

- `landing_pages` (entity in `Cms`; public pages read it with DBAL read models in `Search`, as with `content_blocks`): `slug` (unique; `zuerich`, `schloss`, `zuerich/hochzeitssaal`), `name` (the label for the fallbacks and the breadcrumb), `type` (`region`, `kind`, `modifier`, `combo`), `region_id`, `criteria` (a canonical `SearchCriteria` query as JSONB), `parent_id`, `main_keyword`, `indexable`, `title`, `meta_description`, `h1`, `intro` (Markdown), `sections` (JSONB list of heading and Markdown body, at most three), `faq` (JSONB list of question and answer), `updated_at`.
- A region's page has a `region_id` and no criteria; a kind or modifier page has criteria only; a combination has both. The list on the page is `ListingQuery` for that selection: every venue, no pagination, in S6's order, as cards with one photo.
- One row per row of «Seitenstruktur» of type Region (Hub), Teilgebiet, Art, Modifier and Kombi with a concrete URL, seeded by a migration. `/ausland/…` and `/<region>/<art>` other than `hochzeitssaal` are not seeded. Every seeded page answers 200.
- `noindex,follow` unless `indexable` and at least 3 venues. The threshold is a parameter (`landing.min_venues`), 3 in every environment.
- A page without its own text shows the placeholder of R-24; a missing `title`, `meta_description` or `h1` falls back to a pattern built from the name and the count.
- The old landing machinery of v1 #17 and #26 (canton, town and building pages by threshold, their `landing.*` content-block keys and their back-office screens) is removed by #66; #76 builds the new screens.
- **Editorial tables** (`landing_pages`, `guides`, `authors`, `curated_list_entries`) are `Cms` entities with `Cms` commands; their public pages are controllers and read models in `Search`. Markdown is rendered by the existing `Shared\Markdown\MarkdownRenderer`, links included.

### S22. Public forms

Every new public form (`/fuer-locations`, `/anfrage`, `/backlink`) is built like the inquiry form: a plain POST that works without JS, stateless CSRF, the honeypot field, a rate limiter, post/redirect/get, and no session. That is the "challenge" of R-51: no third-party captcha, because it would add a processor, a CSP exception and script weight. A form that stores a name or an e-mail address shows one line that links to `/datenschutz`, and its cycle adds the purpose to that page.

### S23. Workbook snapshots and imports

- Snapshots are `docs/harness/workbook/<tab>.csv` in the format of Google's own CSV export (comma, double quotes, UTF-8, first data row as in the sheet), written by the CTO. They are reference material and import input, never test fixtures: a test uses a small fixture of its own in the same shape under `tests/`.
- An import is a console command `app:<module>:import-<what> <file.csv> [--dry-run]` that dispatches the module's existing commands (one write path). It is repeatable: a second run with unchanged rows changes nothing. It prints what it created, changed, left alone and could not match, and exits non-zero only on a file it cannot read.
- A seed that production needs (regions, landing pages) is a migration. Demo data is Foundry and fictional. The demo data holds venues of all three packages, with and without an award, one venue in Kriens (LU) and one in Liechtenstein.

### S24. Data

Naming, types, keys and entity mapping: `.claude/rules/database.md`. Ids come from `EntityId::generate()`. Money is integer Rappen in `BIGINT` columns named `…_rappen`. Times are `timestamptz`. Fixed sets are `CHECK` constraints or code-keyed rows. Uniqueness and integrity live in the database as well as in the handler (`.claude/rules/validation.md`).

### S25. Done for every cycle

`make cs-fix`, `make lint`, `make test` and `make perf-check` green in the lane after the rebase onto `origin/main` (CI runs all of them; a cycle that touches `bin/`, `deploy/` or `tests/Deploy` also runs ShellCheck as the CI job `ops-lint` does, and one that touches the build runs `make release-check`). The UI checks of S11 done and recorded for the pages the cycle touched. Every new rule covered by a test in the narrowest suite. The module's rule file under `.claude/rules/` appended. The outcome file written, with the Mentor task numbers. Nothing left unfinished without an entry under "Carried forward".

## Requirements

IDs point into `docs/scope.md`, which holds the wording. "T" is the task number in the tab «Mentor». Priority M = Must, S = Should.

| ID | Section of `docs/scope.md` | Requirement | T | Cycle |
|---|---|---|---|---|
| R-1 (M) | Vocabulary and data model | One Haupt-Art, up to three weitere Arten, 13 kinds; Gebäudeart gone | T-1 | 59 |
| R-2 (M) | Vocabulary and data model | Lage with six values; "Am See" set by the system | T-2 | 59, 68 |
| R-3 (M) | Vocabulary and data model | Stil, Apéro-Location, See / Gegend | T-3 | 59, 60 |
| R-4 (M) | Vocabulary and data model | Regions as tags with one assignment rule each | T-4 | 60, 76 |
| R-5 (M) | Vocabulary and data model | One primary region per venue, proposed, changeable by staff | T-4, T-15 | 60, 76 |
| R-6 (M) | Vocabulary and data model | Municipality and coordinates for every published venue; report | T-5 | 60 |
| R-7 (M) | Packages | Package and award replace the tier | T-0 | 65 |
| R-8 (M) | Packages | The package decides what the profile shows | T-0, T-51 | 71, 77 |
| R-9 (M) | Packages | Premium first with a badge, then Standard, then Gratis | T-0 | 65 |
| R-10 (M) | Packages | `/fuer-locations` with packages, prices, terms, three buttons | T-0 | 67 |
| R-11 (M) | Packages | "Location eintragen" leads there; the request reaches staff and the CRM | T-0 | 67 |
| R-12 (M) | Location form | Price fields, Hochzeitspakete, computed Preisniveau | T-51 | 70, 77 |
| R-13 (M) | Location form | Three questions, video link, partner service providers | T-51 | 70, 77 |
| R-14 (S) | Location form | The form holds exactly the fields of «Ausstattung» | T-51 | 79 |
| R-15 (S) | Location form | Struck fields removed, data re-keyed or merged | T-51, T-40 | 83 |
| R-16 (M) | Location form | A filter only for a field with "ja" in column E | T-51 | 78, 79 |
| R-17 (M) | Pages and URLs | One landing-page template | T-14 | 66 |
| R-18 (M) | Pages and URLs | A landing page for every row of «Seitenstruktur» | T-8, T-9 | 66 |
| R-19 (M) | Pages and URLs | Short URLs under the domain | T-10 | 64, 66, 80 |
| R-20 (M) | Pages and URLs | Reserved paths cannot be slugs | T-11 | 60, 66, 76 |
| R-21 (M) | Pages and URLs | One 301 from every old URL | T-12 | 64, 66 |
| R-22 (M) | Pages and URLs | One address per page, no `www` | T-13 | 64 |
| R-23 (M) | Pages and URLs | Indexable only with the flag and 3 venues; filter URLs `noindex` | T-18 | 66 |
| R-24 (M) | Pages and URLs | Placeholder introduction, no empty page | T-24 | 66 |
| R-25 (M) | Pages and URLs | `/sitemap.xml` lists every indexable page | T-21 | 66, 80 |
| R-26 (M) | Pages and URLs | Liechtenstein is a region with `/liechtenstein` | T-22 | 60, 66 |
| R-27 (S) | Pages and URLs | `/agb` | T-22 | 81 |
| R-28 (M) | Search and detail page | Home search: "Wo?", kinds, guest bands | T-19 | 72 |
| R-29 (M) | Search and detail page | Detail page title, breadcrumb, structured data with FAQ | T-15 | 69 |
| R-30 (M) | Search and detail page | Pin popup with cover photo, name, town | T-52 | 73 |
| R-31 (M) | Search and detail page | Pins show the package | T-53 | 73 |
| R-32 (M) | Search and detail page | "du" on the public site and in `/konto` | T-20 | 61 |
| R-33 (M) | Inquiries | Budget field; phone, date and budget in mail and CRM | T-48 | 62 |
| R-34 (M) | Inquiries | One inquiry to up to 10 venues | T-49 | 74 |
| R-35 (M) | Inquiries | No error page on a first request to `/merkliste` or `/konto` | T-50 | 63 |
| R-36 (M) | Texts and editorial pages | Import of «Toni Texte» into the landing pages | T-23 | 75 |
| R-37 (M) | Texts and editorial pages | Import of «Location-Zuordnung» | T-6 | 68 |
| R-38 (S) | Texts and editorial pages | Guide template, `/ratgeber` | T-16 | 80 |
| R-39 (S) | Texts and editorial pages | `/ueber-uns`, author page, author box | T-45 | 80 |
| R-40 (S) | Texts and editorial pages | `/die-schoensten-hochzeitslocations` | T-17 | 81 |
| R-41 (S) | Texts and editorial pages | The three missing venues | T-7 | 82 |
| R-42 (S) | Location account | Manager maintains kinds, Lage, Stil, Apéro | T-34 | 86 |
| R-43 (S) | Location account | "Gäste max." at the top | T-35 | 86 |
| R-44 (S) | Location account | Saving does not lose input | T-36 | 86 |
| R-45 (S) | Location account | Coordinates from the address through swisstopo; pin on a map | T-37 | 85 |
| R-46 (S) | Location account | Station, motorway exit and airport computed | T-38 | 85 |
| R-47 (S) | Location account | Canton follows postcode and town, locked for managers | T-39 | 85 |
| R-48 (S) | Location account | Grouped lists; "Profil zu X % vollständig" | T-41 | 86 |
| R-49 (S) | Location account | One-line help for Haupt-Art and Lage | T-42 | 86 |
| R-50 (S) | Badge and partner page | `/backlink` with badge, form and embed code | T-47, T-34 | 84 |
| R-51 (S) | Badge and partner page | Submissions in the back office, link check, `/partner` | T-47 | 84 |
| R-52 (M) | Brand | The new logo replaces the old one everywhere | — (owner, 2026-12-12) | 87 |

## Reference material

- **Scope:** `docs/scope.md`. Product view today: `docs/product.md`.
- **Workbook snapshots:** `docs/harness/workbook/<tab>.csv` (S23).
- **What exists:** `CLAUDE.md` and `.claude/rules/module-<name>.md` (a module's file loads by itself when one of its files is read). Operations and runbooks: `docs/operations.md`. Content format: `docs/content-format.md`.
- **Design:** `docs/reference/public/` (public boards, 390 and 1440 px), `docs/reference/admin/` (back office), the running styleguide page of the app.
- **Logo:** `docs/reference/logo/HochzeitsLocation_{pos,neg}.{svg,png}`, the owner's files of 2026-12-06 (`pos` for light ground, `neg` for dark ground; SVG 210 × 56, paths only, in the brand colours `#ff0096` and `#484848`).
- **Earlier plan:** `docs/rpi-cycles-v1.md`, by section only.
- **swisstopo geocoder** (#85): the search service of `api3.geo.admin.ch`. The research of #85 verifies its terms and the open data sets for stations and motorway exits before anything is built on them.

## W0 Foundations (no dependencies)

The gates (`make lint`, `make test`) and the CI workflow exist since v1 #0, so cycles of W0 can land in any order.

### 58. `ci-harness-shape`

- Change `.github/workflows/ci.yaml` to the shape the harness reads after every landing, and nothing else in it: it runs on pushes to `main` and on pull requests and ignores `docs/harness/**`, `docs/rpi-cycles.md` and `docs/rpi-cycles-v1.md` in both, so a harness push starts no run; its concurrency group is the commit on `main` and the branch on a pull request, and only pull-request runs are cancelled by a newer one, so no landing's run is ever cancelled; it has a `workflow_dispatch` trigger whose runs are in a concurrency group of their own.
- The job `checks` keeps installing the dependencies and running `make lint`, `make test` and `make perf-check`; the jobs `release` and `ops-lint` stay as they are. `deploy.yaml` and `backup.yaml` are not touched.
- **Done when:** `make workflow-lint` passes; a push that changes only `docs/harness/` starts no run; a `workflow_dispatch` run on `main` is green.

### 59. `venue-kinds`

- Build S18: `venues.main_kind`, the term groups `kind` and `style`, `setting.forest`, `venues.apero_location`, with enums, catalogue labels, constraints and the `Venues` commands that write them.
- Re-key every venue from its old `building` terms to a Haupt-Art and weitere Arten by «Kategorien-Mapping», in a migration with a `down()`; a venue the mapping does not cover gets `special` and appears in the runbook's count query. Then remove the group `building` everywhere: terms, forms, filter, card tags, detail page, content format, demo data, catalogue keys.
- Back-office venue editor: Haupt-Art (required), weitere Arten (at most three, not the Haupt-Art), Lage, Stil, Apéro-Location. `/konto` gets them through the shared forms; their wording and order there is #86's.
- Search: parameters `kind[]` and `style[]` in `SearchCriteria`, the kind filter in place of the building filter, the six Lage values. The card and the detail page show the Haupt-Art and Stil.
- The old building landing pages keep answering until #66 replaces them: map their definitions to the new kinds with the least change that keeps `make test` green.
- **Done when:** no `building` code is left in `src/`, `templates/`, `translations/` or the schema; a venue cannot be published without a Haupt-Art or saved with four weitere Arten; `/locations`-style filtering by kind and Stil works on the demo data; the runbook section with its count query is in `docs/operations.md`.

### 60. `regions`

- Build S20: `regions` in `Geo` with the rule and a matcher (`Geo` read model: the regions for a canton, a town and coordinates), `venue_regions` in `Venues` with the handler that writes it and a console command that recomputes every venue.
- Seed the regions of «Seitenstruktur» (Region (Hub) and Teilgebiet with a URL, Liechtenstein included) by migration, with parent, main keyword, `is_lake`, `stated` and rule. Lake, river and district rules are town lists compiled from the official municipality lists; a circle rule names its town and radius as the tab does.
- `Shared\Routing\ReservedPaths` (S5), and the region slug check that uses it.
- Back-office venue editor: a card "Regionen" that shows the venue's regions with their source, lets staff state a See / Gegend (regions with `stated`), and set and lock the primary region.
- R-6: a console report of published venues without a town, without coordinates, or with coordinates outside their canton; missing coordinates are filled from postcode and town with the existing town locator.
- **Done when:** the demo venue in Kriens is in the regions `vierwaldstaettersee` and `luzern`, and the one in Liechtenstein in `liechtenstein`; changing a rule and recomputing moves venues; a stated region survives a recomputation; a region cannot take the slug `konto`; the report lists a venue whose pin lies in another canton.

### 61. `du-tone`

- Rewrite every text that addresses a couple or a manager from "Sie" to "du": the catalogues `messages`, `search`, `venues`, `favorites`, `inquiries`, `portal`, `seo`, `shared`, `stats` (the part shown in `/konto`), `validators`, `styleguide`, and every e-mail to couples and managers (G10). The back office (`admin`, `cms`, `crm`) keeps its wording.
- Swiss spelling stays ("ss"). Meaning, keys and placeholders do not change; only the wording.
- A test fails on "Sie", "Ihr", "Ihre", "Ihnen" as a form of address in those catalogues and mail templates, with an allow-list for real third-person uses.
- **Done when:** that test is green; the home page, a list, a venue, the Merkliste, the inquiry form with its mails, and `/konto` from registration to the editor read "du" throughout.

### 62. `inquiry-budget`

- `inquiries.budget` (nullable code: `under_120`, `120_200`, `over_200`, `open`), the optional select on the inquiry form (G6), the value in the stored payload.
- The e-mail to the venue, the copy to the couple and the Anfrage in the CRM show phone, date and budget whenever they were given, whatever the venue's package.
- **Done when:** an inquiry with a budget arrives in Mailpit with phone, date and budget, and the CRM's Anfrage shows the three; an inquiry without them shows none.

### 63. `first-request-errors`

- Find why `/merkliste` (right after "Location merken") and `/konto` showed the error page on a first request on 2026-11-08, and name the cause in the outcome file. The suspect is the Neon database waking up: reproduce it with a database that refuses or delays the first connection.
- Fix it where it happens: one retry of the first connection, or a page that needs no database on that path. No retry loop around every query.
- **Done when:** an application test that makes the first connection attempt fail still gets a 200 for `/merkliste` and for the `/konto` login page; the cause and the evidence are written down. If the cause cannot be reproduced locally, the outcome file says so and gives the owner one check to run on production.

### 64. `url-move`

- Move the venue routes to `/location/{slug}` (with `/anfrage`, `/telefon`, `.md`) and the near-me page to `/in-meiner-naehe`, keeping every route name (S5).
- One 301 from each old path to the new one, as routes with tests, the old slug history included: an old slug under the old path reaches the current slug under the new path in one hop.
- Follow the paths wherever they are written and not generated: `robots.txt`, `llms.txt`, the sitemap, JSON-LD, mails, cache purge and warm-up scripts, the stats page keys, tests.
- R-22: prove with `make deploy-test` that `www` and `http` reach the canonical address in one hop, and that every canonical link and sitemap entry is without `www`.
- The list and landing URLs are #66's.
- **Done when:** `/hochzeitslocation/<slug>` and `/hochzeitslocation-in-meiner-naehe` answer one 301 to pages that answer 200; no old path is generated anywhere; `make deploy-test` passes.

### 87. `logo`

- Replace `assets/images/logo-hzl.png` by the new logo (Reference material) wherever the old one is shown: the header and the footer of the public site, the mail layout, and every other place that names the file (`/konto`, the back-office login and shell, the styleguide). The SVG on the site, `pos` on light ground and `neg` on dark ground; a PNG export of the same logo in mails, because mail clients do not show SVG.
- The new logo is less wide for its height (3.8 : 1, the old one 4.5 : 1): keep the displayed height, set `width` and `height` to the new ratio, and check that the header does not shift at 390 px and 1440 px (CLS budget, S11).
- The alt text and the link to the home page stay. The favicon stays as it is unless the logo holds a mark that reads at 16 px; say which in the outcome file. Delete the old file once nothing names it.
- Of `templates/layout/*` this cycle changes the logo lines only (hotspot table).
- **Done when:** no template, style or test names `logo-hzl.png`; the header, the footer, a mail in Mailpit and the `/konto` login show the new logo, sharp at 2× density; `make perf-check` and Lighthouse on the home page hold.

## W1 Packages and pages

### 65. `packages`

- Build S19: `venues.package`, `venues.award`, `package_rank`, the enums with the methods of R-8's table (unit-tested against that table), the command that sets package and award, and the data migration with its runbook count.
- Remove the tier everywhere: `Tier`, `tier_rank`, `ChangeVenueTier`, forms, read models, the content format, demo data, catalogue keys. `crm_deals.tier` becomes `package`.
- Ranking by S6 in every list. The card and the detail page show a Premium badge, and the award's badge when the venue has one.
- Back office: staff set package and award on the venue; the CRM's deal sells a package. G15: the invoice task moves from the first publication to the change to a paid package.
- Demo data: venues of all three packages, with and without an award.
- From #59's review, in `docs/operations.md`: a count row in "Venue kinds (#59)" for venues that lose a fourth kind or a non-main `special` term; the sentence on `down()` says that codes that became `special` come back only when they were the main term; the two places that name only #55 and #56 as non-additive migrations name #59's second migration and this cycle's too.
- From #62: a test that no package hides phone, date or budget on the inquiry form (S19). From #67: if it has landed when this cycle is implemented, its enum `RequestedPackage` is replaced by `Package`; if not, that goes under "Carried forward".
- **Done when:** no tier is left in `src/`, `templates/`, `translations/` or the schema; a list on the demo data shows Premium, then Standard, then Gratis, shuffled per day inside each; setting a venue to Standard in the back office writes the audit entry and the task of G15.

### 66. `landing-pages`

- Build S21: the table, the seed migration from «Seitenstruktur», the read models, and the routes `/{slug}` and `/{region}/hochzeitssaal` as the last public routes; the slug check with `ReservedPaths`.
- The template of R-17, in its order: breadcrumb, H1, introduction, every matching venue, sections, FAQ with `FAQPage` structured data, "Verwandte Seiten" (a region's areas and neighbours, fitting kinds). Title and description from the page's fields, with the fallbacks and the placeholder of R-24.
- The selection: a region page by `venue_regions`, a kind or modifier page by its criteria (as column K of the tab says: `/hochzeitssaal` is kind `hall` with at least 80 guests, `/am-see` is Lage `lake`, `/guenstig` is price level `moderate`, and so on), a combination by both. Add what `SearchCriteria` lacks for these rules, with a `region` parameter.
- The full list moves to `/locations`. R-23 for every list: the `noindex,follow` rules, no canonical from a filtered URL, pagination as links.
- Remove v1's canton, town and building pages with their content-block keys and back-office screens. Carry a canton page's existing texts over to the region page whose rule is exactly that canton; report the others in the runbook.
- R-21 for the old list and landing URLs: `/hochzeitslocations` → `/locations`; `/hochzeitslocations/<canton>` → the region of «Redirect-Map»; an old kind → its new page (G5); a town page → `/locations` with the place filter.
- The sitemap lists every indexable landing page and none of the old URLs, and leaves an extension point for later page types. If #67 has landed, `/fuer-locations` goes into the sitemap and `llms.txt`; if not, that goes under "Carried forward".
- From #59 and #64: #59 took the kinds' slugs from «Kategorien-Mapping» column F, and six of the 13 kinds have no row in «Seitenstruktur» (G5: no page); the 39 old building slugs answer 404 since #59 and get their one 301 here (D-008); a filtered URL still names the kind page as canonical and loses that here (S5). `NoOldPathLiteralTest` checks the exact literal only and does not scan `admin-ui/src`, `tests/Load`, `Makefile` or `.github`: extend it.
- **Done when:** every row of «Seitenstruktur» with a concrete URL of type Region (Hub), Teilgebiet, Art, Modifier or Kombi answers 200 with a title and an H1; the demo venue in Kriens is listed on `/vierwaldstaettersee` and `/luzern`; `/hochzeitssaal` lists only halls for 80 guests or more; the region link in a venue page's breadcrumb (#69, once it has landed) opens that region's page; a page with two venues carries `noindex,follow`; each old URL answers one 301; the list HTML budget holds on the largest page.

### 67. `price-page`

- `/fuer-locations` in `Portal`, outside its firewall and cacheable (S10): the three packages side by side with prices "zzgl. MWST" and their contents, then the blog post, the founding offer, the contract terms, the trial, the advance discount and a short FAQ, as R-10 lists them (G9).
- Every text is a staff-editable text block, with the default wording in the catalogue, so the page is complete before anyone edits it.
- Three buttons: "Gratis eintragen" to the registration, "Eintrag übernehmen" to the access request, "Standard/Premium anfragen" to a contact form on the page (S22): name, location, e-mail, phone, package, message.
- A sent request goes to staff by e-mail, and `Portal` publishes an event. `Crm` listens: it finds the Location by its venue or e-mail address or creates one without an Eintrag, and adds a timeline entry of the new type `package_request` and a task.
- "Location eintragen" in the header, the phone menu and the footer leads to `/fuer-locations`.
- **Done when:** the page shows three packages with prices and the three buttons; a sent request arrives in Mailpit and is on a Location's timeline in the CRM with a task; changing a text block in the back office changes the page.

### 68. `venue-classification`

- `app:venues:import-classification <file.csv>` (S23): sets Haupt-Art, weitere Arten, Lage and Stil from «Location-Zuordnung» columns E–H, matched by slug (column B) or new URL (column O), through the commands of #59. It reports every row it could not match and every value it does not know.
- Where a venue still carries only the old free-text "Region" and no town, the import leaves canton and town to the report of #60 and prints the venue.
- The system rule of R-2: a venue that belongs to a region with `is_lake` gets `setting.lake`; the rule runs with the region assignment, so it also holds for later venues.
- A runbook section for the owner's production run, with the dry run first.
- **Done when:** a second run on the same file changes nothing; the fixture's unmatched row is reported and the exit code is 0; a demo venue stated at a lake has `lake`.

### 69. `detail-head`

- R-29's head of the venue page: the title "<Name> – Hochzeitslocation in <Ort> (<Kanton>)" with a fallback when the town is missing, the name as H1, the breadcrumb Home → primary region → venue (to the full list when the venue has no region), and the same trail as `BreadcrumbList`. The region's link is its address `/<slug>` (S5); #66, in the same wave, builds the page behind it.
- Structured data: `EventVenue`/`LocalBusiness` as today, plus `FAQPage` with the 8 standard questions of «FAQ», category "Location-Profil". Each answer is built from the venue's data fields; a question whose field is empty is left out. The same questions and answers are visible on the page.
- This cycle changes the head and the FAQ block only. What a package shows or hides is #71's.
- S18: the head names the venue's Haupt-Art, one label at the H1 (where the page shows it since #59, or in that place). The primary region is `venue_regions.is_primary`; `VenueRegionsData::from()` sets the primary only when it is locked, and after staff state a See / Gegend the old primary stays until the next recomputation (#60's outcome file).
- **Done when:** a demo venue's title, H1 and breadcrumb are as above and the breadcrumb names the primary region with the address `/<slug>`; the structured data validates and holds only questions with an answer.

## W2 Profile, search, inquiries

### 70. `venue-form-prices`

- R-12 storage and forms: Saalmiete from–to, Menü ab per guest, Mindestumsatz (Rappen, S24); `venue_wedding_packages` (title, price, per guest or flat, content, minimum guests, position). Preisniveau is computed from "Menü ab per guest" with the bands of «FAQ» (under CHF 120 `moderate`, CHF 120–200 `medium`, over CHF 200 `exclusive`); without a price the hand-set value stays.
- R-13 storage and forms: the three answers ("Was ist bei euch einzigartig?", "Wo ist der schönste Fotospot?", "Euer Tipp für Paare"), a video link (YouTube or Vimeo only), `venue_partners` (category of «Ausstattung» area 13, name, website, position).
- Cards in the back-office editor, which `/konto` shares; the commands; the content format; demo data.
- The editor says what the venue's package hides (S19) and never refuses to store it.
- Nothing of this is shown on the public profile yet: that is #77's.
- **Done when:** staff and a manager can enter and change every field; a price moves the Preisniveau; a venue without a price keeps its hand-set level; a video link from another host is refused.

### 71. `profile-by-package`

- Apply S19 to everything the profile shows today: photos (1, 25, all, in the venue's order, cover first; the same limit for the photos of a list card), phone, e-mail, website and Instagram (the website link without `nofollow` from Standard on), rooms, PDFs (3 from Standard, all for Premium), "Häufige Fragen", Google stars, "Ähnliche Locations" (Gratis only), and the existing fields «Ausstattung» marks "Standard".
- Every rule is a call to `Package`. The read model stops loading what the page will not show, so a hidden phone number is not in the HTML, the JSON-LD, the `.md` view or the phone-reveal endpoint.
- The inquiry form stays on every profile.
- **Done when:** one demo venue each as Gratis, Standard and Premium shows what R-8's table says; changing the package in the back office changes the profile after the purge; an application test proves a Gratis profile's HTML and JSON-LD hold no phone, e-mail or website.

### 72. `home-search`

- The home search with three inputs: "Wo?" with suggestions, a select of the 10 kinds R-28 names, the guest bands.
- Suggestions come from one JSON endpoint: regions (hubs, areas, lakes), towns and postcodes, in that order, with typo and umlaut tolerance as the place search has today. Without JS the field is a plain text input and the form opens `/locations` with the text as search.
- Choosing a region opens its landing page, with the kind as a filter when one is chosen and a combination page when that exists. Choosing a town or postcode opens `/locations` within the default radius.
- JS budget: the home page stays under 15 KB gzip of our own scripts; the script for the field is its own module and loads on the home page only.
- **Done when:** typing "Vierwald" offers "Vierwaldstättersee" and choosing it opens `/vierwaldstaettersee`; "6010" opens the list around Kriens; the form works with JS off; `make perf-check` passes.

### 73. `map-pins`

- On every map that shows pins (today the near-me map): the popup shows the venue's cover photo in the 360 px variant of our own images, then name and town, and the whole popup is one link to the venue.
- Pins by package (G7): Gratis grey, Standard today's pin, Premium in the accent colour, 1.25 times the size and above the others.
- The map's data carries the package and the photo's URL and nothing a package hides.
- **Done when:** the near-me map on the demo data shows the three kinds of pins; a Premium pin is drawn over a Standard pin at the same place; a popup shows the photo and opens the venue; the page's budget, apart from Google's script, holds.

### 74. `multi-inquiry`

- `/anfrage` (S22): one form for up to 10 venues, with the fields of the single inquiry (date, guests, budget, message, contact) and the list of chosen venues, each of which can be unticked.
- Two ways in: "Alle anfragen" on `/merkliste`, and a checkbox on each card of a list with one button "Ausgewählte anfragen". Both work without JS as plain forms.
- Sending stores one inquiry per venue with a common `batch_id` and sends each venue its own e-mail with the same details, through the existing inquiry command, so mails, retention and the CRM's Anfragen work unchanged. The couple gets one confirmation that names the venues.
- More than 10 venues, an unpublished venue or an unknown number is refused with a message, never silently dropped. The rate limiter counts a batch once.
- **Done when:** a request to three demo venues produces three e-mails to venues, one to the couple and three Anfragen in the CRM; an eleventh venue is refused; `/merkliste` keeps its `no-store` and the list pages stay cacheable.

### 75. `text-import`

- `app:cms:import-page-texts <file.csv>` (S23): writes «Toni Texte» into `landing_pages`, keyed by the URL in column E: K title, M meta description, O H1, P introduction, Q/R, S/T and U/V the sections, W the FAQ. Only rows with the status "fertig".
- It goes through the `Cms` command that the back office uses, so the stale check, the audit entry and the cache purge apply. A later delivery overwrites the earlier text; a row for an unknown URL is reported.
- The FAQ cell's format is read from the snapshot; a cell the parser cannot split is reported and the page's other fields are still written.
- A runbook section for the owner's production run.
- **Done when:** a fixture with one "fertig" and one unfinished row writes one page; a second run changes nothing; the page shows title, H1, introduction, sections and FAQ, and its Markdown links are links.

### 76. `landing-admin`

- Back-office screens for landing pages, in place of the ones #66 removed: a list (type, slug, venue count, indexable, last change) and an editor for slug, main keyword, indexable, title, meta description, H1, introduction, up to three sections and the FAQ, with the search-result preview that exists.
- Screens for regions: name, slug, type, parent, `is_lake`, `stated`, and the rule (cantons, towns, circles). Saving a rule recomputes the venues' regions.
- A slug that is reserved or taken is refused in the form and in the handler (R-20). Changing a slug keeps the old address as a 301.
- `Shared\Routing\ReservedPaths` (#60) knows the routes but not the directories under `public/` (`media`, `assets`, `admin-build`): a slug equal to one of them is refused as well.
- **Done when:** staff can create a region with a circle rule, see its venues, give it a landing page and open that page; the slug `admin` is refused; an edit by the import between load and save is reported as stale.

## W3 Last Must

### 77. `profile-prices-content`

- Show on the public profile what #70 stores, under S19: prices in CHF and the Preisniveau, the Hochzeitspakete (one for Standard, all and highlighted for Premium), the partner service providers (3 for Standard, all for Premium), the video link for Premium as a link or a click-to-load frame that loads nothing from the host before the click, and the three answers as their own block for every package.
- Add the prices to the structured data where schema.org has a field for them.
- **Done when:** the three demo venues show what R-8's table says for prices, packages, partners and video; a Gratis profile's HTML holds none of them; nothing is requested from a video host on page load.

### 78. `filter-set`

- R-16: the list's filters are exactly the fields with "ja" in column E of «Ausstattung» that exist in the data model after #70, with the label column E gives where it gives one ("freie Trauung möglich", "open end", "exklusiv", "eigener Caterer erlaubt", "mit Übernachtung", "kinderfreundlich", "günstig", the budget filter on "Menü ab per guest").
- Remove every other filter with its parameter; an old URL with a removed parameter still answers 200 and ignores it.
- The outcome file lists the "ja" fields that do not exist yet; #79 adds their filters with the fields.
- **Done when:** a test compares the filter list with a fixture copy of column E; each remaining filter narrows the demo list; the list page's HTML and JS budgets hold.

## W4–W7 Should (after the demo)

### 79. `form-ausstattung`

- R-14: add every field of «Ausstattung» that is still missing, in its 15 areas, with its type and values, the internal fields Firmenname and Rechnungsadresse included; rename what the tab renames. Fields marked "Standard" follow `Package::showsStandardFields()` on the profile.
- Add the filters for the new fields with "ja" in column E (R-16).
- **Done when:** a test compares the editor's fields, area by area, with a fixture copy of the tab; the content format and demo data hold the new fields.

### 80. `guides`

- R-38: `guides` and `authors` (S21), the template at `/ratgeber/<slug>` (title, description, H1, Markdown with H2 and H3, an optional venue list by a stored filter, FAQ, author, date), the index `/ratgeber`, and the back-office screens.
- R-39: `/ueber-uns` as an editable page, `/ratgeber/autor/<slug>`, the author box on every guide, `Person` and `Organization` structured data.
- Guides and the two pages are in the sitemap through #66's extension point.
- **Done when:** staff create a guide with a venue list "Freie Trauung möglich" and it is live at its URL with author box and valid structured data.

### 81. `curated-list`

- R-40: `/die-schoensten-hochzeitslocations`, a hand-picked, hand-ordered list (`curated_list_entries`: venue, position, text), maintained in the back office; not a filter result.
- R-27: `/agb` as an editable text page beside `/impressum` and `/datenschutz`, with a placeholder until Toni's text arrives, linked in the footer.
- **Done when:** staff order three venues with a text each and the page shows them in that order; `/agb` answers 200.

### 82. `missing-venues`

- R-41, in the main checkout's git-ignored content only: check whether Klostergarten Rheinau, Lenkerhof Gourmet Spa Resort and SILO Rooftop Basel exist under another slug (G11); for each that does not, write its content folder from the owner's export in the format of `docs/content-format.md`.
- A runbook section: the import on production, dry run first. Nothing of the content is committed.
- **Done when:** the local import's dry run creates exactly the missing ones; the outcome file names what was found for each of the three.

### 83. `form-cleanup`

- R-15: remove every field of the block "Gestrichen" and treat its data as the column "Bestehende Daten" says: delete, re-key, merge. Afterwards Grill, Party, Mobiliar, Catering and Parkplätze each exist once.
- Each data step has its count query in the runbook, and the owner's backup before the deploy is named there.
- From #79 (D-038): #83 also owns every change to stored data of «Ausstattung» rows 14, 16, 17 (merge, incl. `capacity_seated`), 20, 33, 39, 41, 45, 46, 54, 60, 80, 96, and reconciles the venue's legal name with the CRM's. #79's research artifact lists them per row. It also takes #79's `PENDING` list (extra codes the area test found) and adds the reverse check: no editor field without a row in the tab.
- **Done when:** a test proves none of the struck fields or codes exists; the migration carries a fixture venue's old values to the new fields as the tab says.

### 84. `badge-partner`

- R-50: `/backlink` in `Portal`, public and cacheable: the badge as SVG and PNG, light and dark, and the form (S22) with logo, name, website, e-mail, category, region. After sending, the embed code; the same code for a manager's venue in `/konto`.
- R-51: `partner_submissions` with the status "eingereicht"; a nightly job that fetches the stated website once, with a timeout and no redirects to private addresses, and records "Link gefunden" or "nicht gefunden" and the time; a back-office queue to approve or reject; `/partner`, grouped by category, with approved partners only.
- The uploaded logo goes through the image pipeline (S9); an SVG upload is refused.
- **Done when:** a submission appears in the queue, the job records the link state against a test server, an approval puts the partner on `/partner`, and nothing appears there without one.

### 85. `geo-auto`

- R-45: coordinates from street, postcode and town through the swisstopo geocoder, on saving the address; the manager moves the pin on a map; latitude and longitude as numbers only for staff.
- R-46: `transport_points` (stations, motorway exits, airports) loaded from open data by a console import; the nearest of each with its distance is computed from the coordinates; a manager can correct a value.
- R-47: the canton follows postcode and town and is read-only for a manager.
- **Done when:** saving a demo address sets pin and canton; the three distances appear with names; a manager's correction survives the next save.

### 86. `konto-form`

- R-42, R-43, R-49: the manager's form shows Haupt-Art, weitere Arten, Lage, Stil and Apéro-Location with one line of help for Haupt-Art and Lage; "Gäste max." stands with the basic data at the top.
- R-44: one save button for the whole form, fixed at the bottom, and a question before leaving with unsaved changes.
- R-48: long checkbox lists grouped and collapsible; "Profil zu X % vollständig" at the top, naming what is missing.
- The manager states the venue's See / Gegend here too (S20, "added by staff or a manager"): the `/konto` form carries the stated regions of the card "Regionen" (#60), not the primary region.
- **Done when:** a manager changes fields in three areas and saves once; leaving with a change asks; the percentage rises when a named field is filled.

## Out of scope / proposals (not scheduled)

- **Non-goals of `docs/scope.md`:** the move from deine-hochzeitslocation.ch, Google Tag Manager, GA4 and a consent banner, the Partnertool, French and Italian texts, crawled venues with a claim button, the package features that are services (monthly report, blog post, Instagram post, special offer page), automatic awards, online payment, writing the texts, other combination pages and regions abroad, letting Googlebot in, deploying.
- **Carried over from the earlier plan, waiting for the owner:** the branch `google-rating-drop` (drops `venue_reviews` and `venue_rating_highlights` after the owner's production query); the security batch of the audit of 2026-11-04; #50 `bridebook-crawler`, parked. The full list of earlier proposals is the last section of `docs/rpi-cycles-v1.md`.
