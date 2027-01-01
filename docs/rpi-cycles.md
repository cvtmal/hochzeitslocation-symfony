# Hochzeitslocation: RPI cycles

_Last updated: 2027-01-01 · Source of scope: `docs/scope.md` · Who runs it: the CTO playbook (skill `dark-factory:cto-playbook`)_

We are working off eight GitHub issues on hochzeitslocation.ch, a Swiss wedding-venue listing site that is online with over 900 venues: a one-question-per-screen flow for managers who enter a location, new venue fields, a built meta description, four leftovers of the redesign, and questionnaires with a personal link through which professionals deliver a Location-Empfehlung or a Hochzeitstipp. The scope document is the scope. This file turns it into `/rpi` cycles and sets the order.

The application exists. Cycles #0–#57 are in `docs/rpi-cycles-v1.md`, #58–#87 in `docs/rpi-cycles-v2.md` (scope: `docs/scope-v2.md`), both archived unchanged. Nobody reads those files as a whole. Cycle numbers below #88, the gates `Q1`–`Q20` and `G2`–`G16`, and the requirements `R-1`–`R-52`, `LP-5`, `MK-1` and the like in `CLAUDE.md` and `.claude/rules/` point into them. What those cycles built is described in the module notes `.claude/rules/module-<name>.md`, which are the handoff for everything before #88.

**Names.** `#n` is a cycle. `GH-n` is a GitHub issue. `R-n` is a requirement; R-53 to R-108 are in `docs/scope.md`. `Q-n` is an open question of `docs/scope.md`, each already decided there.

One cycle = one slug = one pass through Research → Plan → Implement → Review. A cycle ends with the gates green and exactly one commit on `main`. Cycles are grouped in **waves**: cycles in the same wave depend only on earlier waves, so they run in parallel, each in its own **lane** (git worktree + ports).

**Reading guide (context budget).** A session working on a cycle reads: this file from the top down to the end of **Settled decisions**, then the rows of **Requirements** for the IDs in its cycle's overview row (each row names the section of `docs/scope.md` to read), **Reference material**, its own cycle section, and the outcome files `docs/outcomes/<nn>-<slug>.md` of the cycles in its "Depends on" column. Of the scope document it reads those sections, plus the flows (`F-n`, § Flows) and the questions (`Q-n`, § Open questions) that its cycle section cites by number, and nothing else. Nothing else from this file, and nothing from the archived plans beyond a section this file names.

## How to run a cycle

The CTO session assigns cycles to teammates (the CTO playbook, skill `dark-factory:cto-playbook`); a teammate follows the teammate guide (skill `dark-factory:teammate`). The RPI commands come from the `rpi` plugin.

1. `/rpi-research <slug>`: the task description is the cycle's section below plus **Settled decisions**. Cycles marked **Plan** in the overview start at `/rpi-plan <slug>`.
2. Then `/rpi-plan <slug>` → `/rpi-implement <slug>` → `/rpi-review <slug>`. RPI asks for `/clear` between phases. A teammate cannot clear itself, so **a phase boundary is a session boundary**: the CTO ends the teammate and starts a fresh one for the next phase. The artifact on disk is the only handoff.
3. RPI's "the human reviews before `/clear`" checkpoints go to the CTO, never to the owner. The teammate ends each phase with the short report from the teammate guide; the CTO accepts it or sends it back.
4. If the review says `Needs Rework`, the cycle re-enters the phase the review names. A cycle counts as done only when its review says `Complete` and its commit is on `main`.
5. The implementation session writes `docs/outcomes/<nn>-<slug>.md`, and the review session corrects it before it lands the cycle, so the file is part of the cycle's commit: interfaces, names, commands, deviations, decisions taken, what is carried forward. It also writes the issue comment files of S26. It is the handoff to later cycles, so write it for a reader who has not seen the code. Keep it under 80 lines.
6. The CTO then sets the cycle's row in the overview to `✅ Done` and posts the issue comments (S26). Only the CTO edits this file.

Artifacts land in `.rpi-tracking/{research,plans,changes,reviews}/<date>/<slug>-*.md` inside the lane's worktree (git-ignored). `harness lane close` copies them to the main checkout before it removes the worktree.

## Important

- **Never ask the owner to decide.** Apply your own recommendation, record it (research artifact, then the outcome file) and move on. The only exceptions are the **Owner gates** below, and each of those has a default.
- **One commit per cycle**, made by `harness land`. The subject is `<slug>: <what it delivers>`. Rework after landing goes in a new commit on top. Commit rules: `CLAUDE.md` § Git.
- **The app stays runnable.** After every cycle, `make init` works in a fresh lane, `make db-fresh && make seed` loads the demo data, and `http://localhost:${NGINX_HOST_PORT}/health` answers `{"status":"ok"}`. `main` can be deployed after every landing: a half-built flow never strands a manager (S29).
- **Tests are part of the cycle**, not of a later one. Every rule a cycle implements has a test in it.
- **No secrets and no personal data in the repository.** The real venue content (`content/`, `CONTENT_ROOT`, `MEDIA_ROOT`) is git-ignored and exists only in the main checkout. A lane has the demo data only: tests and checks use fixtures in the shape of the real data, never the real data.
- **Scope is the scope document.** A cycle that finds a gap writes it under "Carried forward" in its outcome file; the CTO decides whether it becomes a cycle.
- **Effort.** There is no deadline. The owner's measure is "don't do a PhD: if it works, it works": the simplest build that meets the requirement, one research round, no engineering for unrealistic input (lower the limit and refuse it), no option that nobody asked for.
- **Existing data is real.** Over 900 published venues, their photos, the manager accounts, and meta descriptions that customers typed. A migration keeps data. A migration that re-keys, merges or deletes rows gets a section in `docs/operations.md` with a read-only count query the owner runs before the deploy, and says what each outcome means. Never state what production holds; the count decides.
- **Harness sessions may deploy (owner, 2027-01-01; local rule L-13); none changes `robots.txt`.** The CTO runs `deploy.yaml` after a landing; a lane has nothing to deploy.
- **S25, S26 and S31 bind every cycle** and are read by every teammate, whatever a local rule says about reading only the settled decisions a cycle section names.
- **UI cycles** build from the existing components and tokens (`templates/components/`, `assets/styles/`, the styleguide) and the wording of the issues and previews. Final look and wording are Junus's, who restyles through pull requests afterwards: do not polish. Compare each changed page at 390 px and 1440 px with a neighbouring existing page. With no browser tools in the session, run `make lighthouse` and `make validate-html` and say so in the outcome file.
- **The previews are large.** `docs/reference/previews/49-location-eintragen.html` has 180 KB. Never read a preview whole: grep it for the screen you build, or let a subagent write the wording you need to a file.
- **New copy is German, addresses the reader with "du"**, and goes into the module's catalogue (S4). The back office keeps its wording.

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

   Never start a second test run in a lane while one is running (`CLAUDE.md` § Testing). If a new lane fails at network create, pin a `10.247.x.0/24` subnet in the lane's `compose.override.yaml`; never prune networks.
3. **Finishing.** After the review is `Complete`: `harness land -m "<slug>: <subject>"` in the lane. It rebases onto `origin/main`, squashes to one commit, runs the gates (`make lint`, `make test`), and pushes to `main`; if the push is rejected it rebases, tests and pushes again. Then the CTO runs `harness lane close <slug>`.
4. **Migrations.** Name each migration `VersionYYYYMMDDHHMMSS` from the wall clock at the moment it is written. Hand-written SQL, each with a `down()`. The **Schema** column of the overview says which cycle may create or alter which table; no table has two such cycles in one wave. The tables `venue_reviews` and `venue_rating_highlights` wait for the owner's drop (branch `google-rating-drop`): no cycle touches them.
5. **Hotspot files.** Some files are owned by one cycle per wave. The others fill the slots it left and never restructure it:

   | File | Owner | Others may |
   |---|---|---|
   | `composer.json`, `composer.lock`, `admin-ui/package*.json`, `Makefile`, `compose.yaml`, `docker/*`, `.github/workflows/*`, `public/.user.ini` | nobody: no new package and no new limit in this plan (S1); one exception: `fix-parallel-tests` adds ParaTest and changes the `Makefile` test targets (D-053) | add a dependency only with a one-line reason in the outcome file; on a lock conflict take `main`'s file and run the add command again |
   | `tests/Architecture/ArchitectureRules.php` (`MODULES`), `tests/Architecture/ModuleBoundariesTest.php`, `config/packages/doctrine.yaml`, the module tables of `CLAUDE.md` | #95 (the module `Contributions`); after the plan #110 (the module `Billing`), then #112 (`Billing` may depend on `Admin`), then #113 (`Crm` may depend on `Billing`) | nothing |
   | `config/packages/security.yaml` | nobody: no new firewall; after the plan #111 may change the role hierarchy and the access rules of `/admin` | nothing; a need for one goes to the CTO |
   | `config/packages/rate_limiter.yaml`, `config/services.yaml` (parameters) | — | append their own limiter or parameter |
   | `templates/base.html.twig`, `templates/layout/*` | nobody | nothing |
   | `templates/search/home.html.twig` | #94 | #91 adds one link to the map |
   | `templates/search/_card.html.twig`, `templates/search/landing/_card.html.twig`, `templates/search/_similar_venues.html.twig` | #88 | nothing |
   | `templates/venues/detail/*`, `Venues\ReadModel\VenueDetailQuery` and `VenueDetail` | W0 #90 · W1 #96 | #92 changes `_actions.html.twig` only; #89 reads through a query of its own (S28) |
   | `src/Cms/Form/Venue*`, `templates/admin/cms/venue/_card_*`, `src/Portal/ValueObject/LocationCard.php`, `src/Cms/ValueObject/FormAreas.php` | W0 #90 · W1 #96 | #89 changes the texts card only (`VenueLocaleTextsType`, `_card_texts`) |
   | `src/Story/DemoStory.php`, `src/Factory/VenueFactory.php`, `docs/content-format.md` with its schema, the venue content import | W0 #90 · W1 #96 | add a story or factory file of their own and one line in `AppStory` |
   | `src/Portal/ValueObject/EntryScreen.php`, `templates/portal/entry/_layout.html.twig`, the flow's controller | W1 #97 · W3 #104 | W2 #100 and #101: one line per screen they build (S29) |
   | `admin-ui/src/islands/PhotoManagerIsland.vue` and the files it imports | #101 | nothing |
   | The step engine of the questionnaire (`src/Contributions/Questionnaire/*`, its controller and layout) | W1 #98 · W2 #102 | #103 adds a definition class and step templates of its own |
   | `templates/contributions/questionnaire/_uploads.html.twig` | W1 #98 (link fields) · W2 #102 · W3 #105 | nothing |
   | The back-office invitation screen `templates/admin/contributions/invitation/show.html.twig` | #95: it includes one partial per panel | one partial each: `_submission` #98, `_files` W2 #102 · W3 #105, `_takeover` W3 #106 · W4 #108 |
   | `src/Story/ContributionsStory.php` | #95 | append their own demo rows |
   | `src/Shared/EventListener/SecurityHeadersListener.php` | #105 | nothing |
   | `bin/cron-daily`, `deploy/*`, `tests/Deploy/*`, `tests/Unit/Shared/HostingFilesTest.php` | #107; after the plan #113 may add one nightly command | nothing |
   | `translations/*` | — | add keys for their own feature in their module's file; change the wording of an existing line only where their section says so. On a rebase conflict keep both sides' lines |
   | `assets/styles/app.scss`, `assets/styles/admin.scss`, `admin-ui/src/islands.js` | — | append one line for their own partial or island |
   | `docs/operations.md` | — | append their own runbook section |
   | `CLAUDE.md`, `.claude/rules/*` | #95 for the new module's rows and `module-contributions.md`; #110 for `Billing`'s rows and `module-billing.md` | edit their own module's rule file in place; correct a line there that their cycle made false |
   | `docs/product.md` | the product owner | nothing; what should change goes into the outcome file |
   | `docs/rpi-cycles*.md`, `docs/harness/*`, `docs/scope*.md`, `docs/reference/*` | CTO | nothing |

6. **Concurrency.** Four lanes at most. The rebase step and the CTO's attention are the bottleneck beyond that.

## Overview and order of execution

Size is a guess for budgeting sessions: S, M, or L (L may need a mid-phase handoff). Requirements are the `R-n` of `docs/scope.md`.

| # | Slug | Wave | Requirements | Depends on | Schema | Gate | Start at | Size | Status |
|---|---|---|---|---|---|---|---|---|---|
| 88 | `badge-labels` | W0 | R-53, R-54, R-55 | — | — | G17 | Plan | S | ✅ Done |
| 89 | `meta-description` | W0 | R-60, R-61, R-62, R-63, R-64, R-65, R-66 | — | — | G17 | Research | M | ✅ Done |
| 90 | `venue-capacity-food` | W0 | R-67, R-68, R-69, R-70 | — | `venues` (ideal range), `taxonomy_terms` (rows), `venue_partners` (category check) | — | Research | L | ✅ Done |
| 91 | `map-premium` | W0 | R-56 | — | — | — | Research | M | ✅ Done |
| 92 | `inquiry-prefill` | W0 | R-57 | — | — | G17 | Plan | S | ✅ Done |
| 93 | `zentralschweiz` | W0 | R-58 | — | `regions` (aliases, one row), `landing_pages` (rows) | — | Research | M | ✅ Done |
| 94 | `home-tile-photos` | W0 | R-59 | — | — | G18 | Research | M | ✅ Done |
| 95 | `invitations` | W0 | R-87, R-88, R-89, R-90, R-99 | — | creates `contribution_invitations` | — | Research | L | ✅ Done |
| 96 | `venue-contact-extras` | W1 | R-71, R-72, R-81 | 90 | `venues`, `venue_translations` | — | Research | M | ✅ Done |
| 97 | `entry-flow-base` | W1 | R-73, R-74, R-75, R-76, R-77, R-78, R-80, R-86 | 89, 90 | creates `portal_entry_drafts`; `portal_submissions` (current screen) | — | Research | L | ✅ Done |
| 98 | `questionnaire-expert` | W1 | R-91, R-94, R-95, R-100, R-101 | 95 | creates `contribution_submissions` | — | Research | L | ✅ Done |
| 99 | `guide-topics` | W1 | R-103, R-104, R-105 | 95 | creates `contribution_topics`; `contribution_invitations` (topic) | — | Research | M | ✅ Done |
| 100 | `entry-content` | W2 | R-74, R-75, R-79, R-80, R-84, R-86 | 97 | — | — | Research | L | ✅ Done |
| 101 | `entry-photos` | W2 | R-82, R-86 | 97 | — | — | Research | M | ✅ Done |
| 102 | `questionnaire-photos` | W2 | R-92, R-93, R-98 | 98 | creates `contribution_files` | G19, G20 | Research | L | ✅ Done |
| 103 | `questionnaire-guide` | W2 | R-106 | 98, 99 | — | — | Research | M | ✅ Done |
| 104 | `entry-finish` | W3 | R-78, R-81, R-83, R-85, R-86 | 96, 100, 101 | `portal_submissions` (requested package) | — | Research | L | ✅ Done |
| 105 | `video-upload` | W3 | R-92, R-93, R-98 | 102 | `contribution_files` (upload progress) | G19 | Research | L | ✅ Done |
| 106 | `expert-draft` | W3 | R-96, R-102 | 98, 102 | `authors` (Instagram), `contribution_submissions` (draft made) | — | Research | M | ✅ Done |
| 107 | `contribution-retention` | W4 | R-97 | 105 | — | — | Plan | S | ✅ Done |
| 108 | `guide-draft` | W4 | R-105, R-107 | 99, 103, 106 | `contribution_submissions` (guide made) | — | Research | M | ✅ Done |
| 109 | `acceptance` | W5 | all | all | — | G21 | Research | L | ✅ Done |
| 110 | `bexio-invoicing` | W6 | R-109 | — | — | G22 | Research | L | In progress |
| 111 | `mitarbeiter-role` | W6 | R-110 | — | — | — | Research | M | In progress |
| 112 | `bexio-settings` | W7 | R-111 | 110, 111 | creates `billing_settings` | — | Research | M | Waiting for #110 and #111 |
| 113 | `invoices` | W8 | R-112 | 110, 111, 112 | creates `billing_invoices`, `billing_invoice_lines`, `billing_customers` | — | Research | L | Waiting for #112 |
| 114 | `finance-overview` | W9 | R-113 | 113 | — | — | Research | M | Waiting for #113 |

R-108 (answering the issues) belongs to every cycle and to the CTO: S26.

### Waves at a glance

```
W0  #95 invitations  ‖  #90 venue-capacity-food  ‖  #89 meta-description  ‖  #93 zentralschweiz
    then in freed lanes: #91 map-premium, #94 home-tile-photos, #88 badge-labels, #92 inquiry-prefill
W1  #98 questionnaire-expert  ‖  #97 entry-flow-base  ‖  #99 guide-topics  ‖  #96 venue-contact-extras
W2  #102 questionnaire-photos  ‖  #100 entry-content  ‖  #101 entry-photos  ‖  #103 questionnaire-guide
W3  #106 expert-draft  ‖  #104 entry-finish  ‖  #105 video-upload
W4  #108 guide-draft  ‖  #107 contribution-retention
W5  #109 acceptance
W6  #110 bexio-invoicing  ‖  #111 mitarbeiter-role   (added 2027-01-01, after the plan)
W7  #112 bexio-settings   (research and plan may start on the branches of #110 and #111)
W8  #113 invoices         (research and plan may start on the branch of #110)
W9  #114 finance-overview
```

A wave may hold more cycles than lanes. The CTO starts them in the order written and fills a lane as soon as it is free. A cycle may start as soon as every cycle in its "Depends on" column has landed, whatever its wave.

**Lanes by kind of work.** Four tracks touch different files: the small public changes (#88, #91–#94: `Search`, `Geo`, `Inquiries`, templates), the venue model (#89, #90, #96: `Venues`, `Seo`, `Cms\Form`), the entry flow (#97, #100, #101, #104: `Portal`), and the questionnaires (#95, #98, #99, #102, #103, #105–#108: the new module `Contributions`).

**Critical path:** #95 → #98 → #102 → #106 → #108 (questionnaires), and #90 → #97 → #100 → #104 (entry flow). Start #95 and #90 first.

**Milestones.** To look at a result, the owner pulls `main` in the main checkout and runs `make db-migrate && make admin-build`.
- After W0: GH-20 and GH-22 closed; the built meta description (GH-44 closed); the map switch, the prefilled inquiry, `/zentralschweiz` and the tile photos (GH-24 closed); invitations can be created and their links opened.
- After W1: every new venue field (GH-43 closed); chapter 1 of the new entry flow; the Location-Empfehlung questionnaire without uploads; the topic list.
- After W3: the whole entry flow, the old wizard gone (GH-49 closed); photos and videos in the questionnaire; a submission becomes a draft (GH-38 closed after #107).
- After W4: Hochzeitstipps from the topic list (GH-45 closed).

**What can move.** #88, #91, #92, #93 and #94 depend on nothing and fill any free lane in any wave. #96 is needed only by #104. #99 and #103 are needed only by #108.

**Cut line.** Nothing is cut. What can land after a first release, cut from the end: #108, #103, #99 (the Hochzeitstipp questionnaire), #107, #105 (videos in pieces; until it lands a professional sends videos as links). Never held back for anything else: #88, #89, #90.

## Owner gates

Every gate has a default, so no cycle is blocked as a whole. The CTO records answers here and in `docs/harness/DECISIONS.md`. G2–G16 are the earlier plan's and closed.

| ID | Question | Default until answered | Affects |
|---|---|---|---|
| G1 | Where does the repository live? | Answered: `origin` is `github.com/cvtmal/hochzeitslocation-symfony`. A push or a `gh` call that answers "not found" means the wrong `gh` account is active: Owner inbox ("`gh auth switch` to cvtmal"), never a token. | all |
| G17 | Junus has not confirmed Q-2 (one form of the guest clause), Q-8 (which card gets date and guests), Q-16 (singular names and new labels). | The decisions of `docs/scope.md` § Open questions. An answer of his on an issue that differs becomes a `fix-` lane. | #88, #89, #92 |
| G18 | Q-9: which photo on which home tile? | The mechanism lands with no photo configured, so a tile without one keeps its illustration. If the main checkout's database holds the real venues, the session picks per tile the cover photo of a published Premium venue of that kind, looks at each picture, and lists the choices in the issue comment. If it does not, choosing goes to the Owner inbox. | #94 |
| G19 | How much disk may uploads use at Hostpoint? | Q-4's limits: 30 photos, 10 videos of at most 2 GB, 12 GB per invitation. Files lie under `var/contributions`, outside `var/media`. The runbook of #102 says how to read the free disk before inviting many people. | #102, #105 |
| G20 | Q-5: is there a HEIC converter at Hostpoint? | No conversion. HEIC is stored as sent; staff download it; the preview is a placeholder. | #102 |
| G21 | May the CTO comment on and close the issues? | Yes (R-108, owner 2026-12-31), as `cvtmal`. It needs `Bash(gh issue *)` in the allow rules of `.claude/settings.json`, which only the owner adds. Without it, or if a call is refused, the comment files stay where they are and the Owner inbox lists the issues to answer. | CTO, #109 |
| G22 | The Bexio personal access token and the ids of the owner's Bexio account (user, tax, booking account, bank account and the like). | None exists yet. #110 is built and tested without them: no session, test or CI job ever calls `api.bexio.com`. The application starts without a token, and the port answers "not configured". The owner enters the token later by the runbook section of #110 and checks it with the console command. Found by the research of #110: a personal access token has full access, ends after 60 days and is renewed by hand; signing in with OAuth would be a later cycle. After #112 the token is entered in the back office («Einstellungen» → «Bexio», S34), not on the server. | #110, #112 |

## Settled decisions

Settled now so that parallel cycles do not each decide them differently. A cycle that finds strong evidence against one records it in its research and continues on the settled path. A settled decision changes only by a CTO edit to this file.

S1–S25 keep their numbers, because `CLAUDE.md` and `.claude/rules/` cite them. Each is given here in short, with what this scope changes marked **Changed**. The full text of S1–S17 is the section of the same number in `docs/rpi-cycles-v1.md`, of S18–S24 in `docs/rpi-cycles-v2.md`; read one only when your cycle works inside that topic.

### S1. Stack

Symfony 7.4 on PHP 8.5, PostgreSQL 18 (`pg_trgm`, `unaccent`, `cube`, `earthdistance`), Doctrine ORM 3 / DBAL 4, Twig, AssetMapper, Sass through the dart-sass binary, Docker Compose for everything. No Node at runtime; no JS framework or library on the public site. Vue 3 islands only in `/admin` and `/konto`. Images are processed with gd. **No new Composer or npm package in this plan**, and no change to the upload limits (25 MB a file, 26 MB a request): large files go up in pieces through an endpoint of our own (S30).

### S2. Architecture

Module-first monolith, `src/<Module>/<Layer>/`. Modules, layers and allowed dependencies are the tables in `CLAUDE.md` § Architecture; phpat enforces them in `make phpstan`. Public reads go controller → `ReadModel` (DBAL, `final readonly` view objects); writes go command → `command.bus` → handler; no query bus. **Changed:** one new module, `Contributions` (S30), created by #95. No other new module and no new firewall. **Changed 2027-01-01:** a second new module, `Billing` (S32), created by #110. A public page that a back-office module must know about is published as an event or through a `Shared\Extension` interface, never by a dependency of a public module on `Admin`, `Cms`, `Crm`, `Portal` or `Contributions`.

### S3. Frontend

Twig components under `templates/components/`, one Sass partial per component, design tokens as CSS custom properties, vanilla ES modules loaded only on the pages that need them, an inline Lucide sprite. Progressive enhancement: every form works without JS; a script adds comfort (drag order, «Alles möglich», copy link) and is the only way for one thing, the upload of a video in pieces. Details: `.claude/rules/frontend.md`.

### S4. Internationalisation

German only. One ICU catalogue per module, no user-facing string outside a catalogue. Fixed vocabularies are enums or code-keyed rows with labels in catalogues. Every public route is declared in the localized form (`path: ['de' => '/…']`). Query parameters are language-neutral codes. Details: `.claude/rules/i18n.md`.

### S5. URLs

Every public address sits directly under the domain; route names never change; fixed paths win over the landing route `/{slug}`, which is the last public route; `Shared\Routing\ReservedPaths` refuses a slug that equals a first path segment. A URL with a filter parameter carries `noindex,follow`. Old URLs answer with one 301. **Changed:** `/zentralschweiz` is a landing page (#93); `/in-meiner-naehe?package=premium` is the Premium view of the map (#91); `/einladung/{token}` and what lies below it are the questionnaire (S30).

### S6. Ranking

Lists order by `package_rank` (Premium 1, Standard 2, Gratis 3), then the daily shuffle, then id. An award is a badge only.

### S7. Merkliste without login

Unchanged: the cookie `merkliste` holds venue numbers, public pages never read it server-side.

### S8. Content files, then the CMS

Unchanged: the database is the master; the file import dispatches the same `Venues` commands. A cycle that changes the venue model changes the content format (`docs/content-format.md` and its schema) in the same commit.

### S9. Images

Unchanged: originals outside `public/`, derivatives at 360/640/960/1280/1920 px, `<picture>` with AVIF, WebP and JPEG. Files of a questionnaire are not images in this sense (S30).

### S10. Caching

Public GET pages start no session, set no cookie and send `PublicCache::page()` (`public, s-maxage=86400, stale-while-revalidate=86400`). Every write that changes a public page purges the cache. Only `/admin` and `/konto` have a session. **Changed:** the pages under `/einladung/` start no session either, and send `Cache-Control: private, no-store` and `X-Robots-Tag: noindex, nofollow` (R-88).

### S11. Budgets and quality gates

Unchanged, and no budget is raised: mobile Lighthouse ≥ 95 in all four categories, LCP ≤ 2.0 s, CLS ≤ 0.05, TBT ≤ 100 ms; listing HTML ≤ 60 KB gzip; CSS ≤ 25 KB gzip; our own JS ≤ 15 KB gzip per public page (`near-me.js` ≤ 4096 bytes); ≤ 2 font files; uncached p95 ≤ 200 ms for a list and ≤ 120 ms for a venue. The group `overlay.js + live-count.js + region-filter.js` has 12 bytes left: nobody adds to those three files. `/konto` and `/admin` fall under the admin budgets (`AdminAssetBudgetTest`). Every cycle: `make cs-fix` → `make lint` → `make test` → `make perf-check`. Every public UI cycle also: the 390 / 1440 px comparison, `make lighthouse URL=…` and `make validate-html URL=…` on the pages it touched, and a keyboard-only walkthrough. Every `/konto` or back-office UI cycle instead: usable at 390 px and 1440 px, Lighthouse Accessibility ≥ 95 on one screen (`ADMIN=1` or `PORTAL=1`), `make admin-lint` and `make admin-test`.

### S12. Back office (`/admin`)

Unchanged: staff only, roles `admin` and `editor`, server pages with Vue islands where interaction pays off, extension points in `Admin\Extension`, the audit log for every `AuditableCommand`, stale-edit checks. A new screen plugs in through an extension point and does not edit the shell. Details: `.claude/rules/module-admin.md`.

### S13. CRM model

Unchanged: a deal sells a package; a Location is a company with at most one Eintrag.

### S14. Owner data

Unchanged: nothing is inferred; a fact is set only when a venue or staff stated it.

### S15. Brand design

Unchanged: warm, light, one strong pink, Figtree, "du".

### S16. Location-Konten (`/konto`)

Module `Portal`, own users, firewall and session; the first publication and every return from offline go through staff; one write path through the `Venues` commands; `Portal` reuses `Cms\Form` in the editor. **Changed:** the six-step wizard is replaced by the entry flow of S29, and "Meta-Beschreibung" is gone from `/konto` (R-60).

### S17. Statistik

Unchanged: cookieless, the beacon writes to a day file. No new tracking in this plan.

### S18. Vocabulary

Unchanged: 13 kinds (`VenueKind`, one Haupt-Art in `venues.main_kind`, up to three weitere Arten), Lage (`setting`, six codes), Stil (`style`, nine codes), See / Gegend as stated regions. **Added:** S27.

### S19. Packages and awards

`venues.package` (`free`, `standard`, `premium`), `venues.award` (NULL, `empfehlung`, `beliebte_location`); what a package shows is decided only in `Venues\ValueObject\Package`; limits hide, they never delete. **Changed (R-55):** the award `empfehlung` is shown as «Experten-Tipp». The stored value, the enum case and which venues carry it stay.

### S20. Regions

Unchanged: `regions` in `Geo` with one JSONB rule (cantons, municipalities, circles), `venue_regions` in `Venues` written by `RecomputeVenueRegions`, one primary region per venue. **Added (#93):** `regions.aliases`, further names under which the home search suggests a region.

### S21. Landing pages and editorial pages

Unchanged: `landing_pages`, `guides`, `authors`, `expert_reports`, `article_images` are `Cms` entities with `Cms` commands (`SaveGuide`, `SaveExpertReport`, `SaveAuthor`, `UploadArticleImage`); their public pages are in `Search`. A row without `published_on` is a draft. `noindex,follow` unless `indexable` and at least 3 venues.

### S22. Public forms

Every public form is built like the inquiry form: a plain POST that works without JS, stateless CSRF, the honeypot field, a rate limiter, post/redirect/get, and no session. No third-party captcha. A form that stores a name or an e-mail address shows one line that links to `/datenschutz`, and its cycle adds the purpose to that page. The questionnaire follows this; its token takes the honeypot's place.

### S23. Imports and seeds

An import is a repeatable console command that dispatches the module's commands. A seed that production needs (the region and landing page of #93, the 21 topics of #99) is a migration; where a seed file under `data/` and a test pin the table, the cycle changes all three. Demo data is Foundry and fictional.

### S24. Data

Naming, types, keys and entity mapping: `.claude/rules/database.md`. Ids come from `EntityId::generate()`. Times are `timestamptz`. Fixed sets are `CHECK` constraints or code-keyed rows. Uniqueness and integrity live in the database as well as in the handler (`.claude/rules/validation.md`).

### S25. Done for every cycle

`make cs-fix`, `make lint` and the tests of the touched files green in the lane after the rebase onto `origin/main`; the full suite and the byte budgets green in the CI of the cycle's pull request, never as a local full run (local rule L-11) (a cycle that touches `bin/`, `deploy/` or `tests/Deploy` also runs ShellCheck as the CI job `ops-lint` does). The UI checks of S11 done and recorded for the pages the cycle touched. Every new rule covered by a test in the narrowest suite. The module's rule file under `.claude/rules/` corrected. The outcome file and the issue comment files written (S26). Nothing left unfinished without an entry under "Carried forward".

Nothing in a cycle's diff that its section does not ask for: no option that no requirement names, no abstraction with one caller, no handling of a state that cannot occur. A review reports each one as a major finding.

### S26. Answering the issues (R-108)

- The implementation session writes one file per issue its cycle serves, `docs/outcomes/comments/<nn>-gh-<n>.md`, committed with the cycle: a short text in German for Junus, and nothing else in the file. It says what is new, where to see it, which templates and style files to edit, which translation keys hold the wording, and which templates the cycle rewrote (so open pull requests can be rebased).
- After the landing the CTO posts the file unread with `gh issue comment <n> --body-file <file>` as `cvtmal`, and closes an issue with `gh issue close <n>` when no open cycle is left for it. Teammates never call `gh issue`. This is the owner's instruction (R-108); it needs the allow rule of G21.

  | Issue | Cycles | Closed after |
  |---|---|---|
  | GH-20 | #88 | #88 |
  | GH-22 | #88 | #88 |
  | GH-24 | #91, #92, #93, #94 | the last of them |
  | GH-44 | #89 | #89 |
  | GH-43 | #90, #96 | #96 |
  | GH-49 | #97, #100, #101, #104 | #104 |
  | GH-38 | #95, #98, #102, #105, #106, #107 | the last of them |
  | GH-45 | #99, #103, #108 | #108 |

### S27. New venue fields (R-67 to R-72)

Every field is written by a `Venues` command, maintained in the back office and in the `/konto` editor, part of the content format, and kept by existing imports. None gets a search filter. Where a text lives (`venues` or `venue_translations`) follows `.claude/rules/i18n.md`.

| Field | Name | Cycle |
|---|---|---|
| Ideal für | `venues.capacity_ideal_min`, `capacity_ideal_max`; the check `capacity_min ≤ ideal_min ≤ ideal_max ≤ capacity_max` where each is set, in the database and in the handler | #90 |
| Mindestens in `/konto` | `venues.capacity_min` exists; the `/konto` capacity card gets it | #90 |
| Essen | new `dining` codes `organic`, `diabetic`, `lactose_free`, `no_pork`, `regional_seasonal`, `flying_dinner`, `midnight_snack`, `next_day_brunch` | #90 |
| «Alles möglich» | a button, never stored: it ticks `vegetarian`, `vegan`, `gluten_free`, `lactose_free`, `allergy_friendly`, `halal`, `kosher`, `organic`, `diabetic`, `no_pork` | #90 |
| Eigene Küche | `infrastructure.own_kitchen`. This takes back one line of #83, which struck the kitchen codes: the struck-field tests change for the Essen codes `organic` and `diabetic`, which #83 struck too and R-68 brings back; `venues.catering` and the import mapping stay | #90 |
| Mobiliar | `PartnerCategory::Furniture` (`furniture`) | #90 |
| Hinweis ans Team | `team_note`, never in a public read model | #96 |
| Anrede | `contact_salutation`: `ms`, `mr` or NULL | #96 |
| Freie Art | `custom_kind`, only with the Haupt-Art `special`; the profile shows it in place of «Besondere Location»; cards, filters and the meta description use the fixed kind | #96 |
| Weitere Sprachen | `languages_other`, free text beside the `language` terms | #96 |
| Gastgeber-Foto | one photo per venue, stored and delivered like an author's photo; every package; shown beside the contact | #96 |

### S28. Meta description of a venue (R-60 to R-66)

- Precedence: `venue_translations.meta_description` when set, else the built sentence. The sentence is built in `Seo` on every request from a fixed pattern; no language model, nothing stored.
- `<meta name="description">`, `og:description`, `twitter:description` and the JSON-LD description carry the same fitted value.
- The facts the sentence needs beyond `VenueDetail` (the stated region and whether it is a lake, ceremony and overnight terms) come from one read model of #89's own in `Venues`, not from changes to `VenueDetailQuery`.
- Wording lives in catalogues: `term.kind_singular.<code>` (`venues`, 13 keys), one locative phrase per Lage code («am See», «in den Bergen»), and one per stated region where "am {Name}" is wrong. A stated region with `is_lake` reads «am {Name}». A region without a phrase falls back to the main Lage.
- One form of the guest clause: «für bis zu {n} Gäste» (Q-2).

### S29. Entry flow in `/konto` (R-73 to R-86)

- The flow has screens of its own in `Portal`: `Portal\ValueObject\EntryScreen` lists the 13 screens of R-73 in order with their chapter; templates under `templates/portal/entry/`, one per screen; route names begin with `portal_entry_`. It does not reuse the editor's cards. Every screen dispatches the existing `Venues` commands with only its own fields changed.
- **Before the venue exists.** `venues` needs a name, a town and «Höchstens». The answers of chapter 1 are therefore kept in `portal_entry_drafts` (manager, answers as JSONB, current screen). When the manager leaves the last screen of chapter 1, `CreateOwnLocation` creates the venue from the draft and the draft is deleted; if name, town or «Höchstens» is missing, the flow goes back to that screen and says that these three are needed to go on. This is the one exception to R-78. A draft counts towards `MAX_UNFINISHED` and is listed in `/konto` as begun.
- **Resume.** `portal_submissions.current_screen` holds the screen the manager left. An entry without one (begun in the old wizard) opens at the first screen without a value (R-85).
- **Checking** happens only on the Übersicht. To submit, an entry needs what it needs today: short text, Haupt-Art, one photo, an inquiry e-mail address, the rights checkbox.
- **The Fotos screen** uses the existing photo island with its `<noscript>` form. Everything else is a server-rendered form; scripts are small files of the flow's own.
- **While the flow is being built** (#97 to #104), "Neue Location eintragen" leads into the new flow. `EntryScreen` knows which screens are built; after the last built one the flow hands over to the old wizard's resume route, which finds the first gap. #104 builds the last screens, removes this hand-over and the old wizard, and redirects the old addresses.
- The proposed text of R-79 is a fixed pattern in a catalogue; no language model.

### S30. Invitations and questionnaires (R-87 to R-107)

- **Module `Contributions`**, namespace `App\Contributions`. It may depend on `Admin`, `Cms`, `Venues`, `Media` and `Shared`; no module depends on it. It holds the entities, the public questionnaire, the back-office screens (plugged in through `Admin\Extension`), its mails (`Contributions\Mailer`, "du") and its catalogue `contributions`.
- **Tables.** `contribution_invitations` (id, kind `expert_report` or `guide`, token, name, e-mail, profession, venue, note, state, expires at, locked at, last activity at, topic from #99), `contribution_submissions` (one per invitation: answers as JSONB keyed by field code, current step, submitted at, the draft made from it), `contribution_files` (invitation, kind `photo`, `video` or `author_photo`, original name, stored name, size, MIME type, bytes received, completed at, deleted at), `contribution_topics` (#99). Deleting an invitation deletes its rows and its files.
- **Invitation.** The token is 32 random bytes, base64url, stored in clear so that staff can copy the link again. Valid 60 days; extending sets a new 60 days from now. States `open`, `opened`, `started`, `submitted`; only the entity's own methods change the state, and each change dispatches `Contributions\Event\InvitationStateChanged`. `Contributions\ValueObject\Profession`: `dj_music`, `photo_video`, `officiant`, `planning_catering_decor`, `other`.
- **Addresses.** `/einladung/{token}` opens the questionnaire at the step where the person stopped; `/einladung/{token}/schritt/{n}`; `/einladung/{token}/danke`; files and uploads below `/einladung/{token}/`. A token that is unknown, locked or expired answers 404 with one short page that names nobody. Back office: `/admin/einladungen` and `/admin/themen`. Headers: S10.
- **Questionnaire.** A questionnaire is a definition class per kind: steps, fields, which are required, which depend on the profession. One engine renders and saves any definition. An answer to a question the current profession does not show is kept, never deleted (R-101). After sending, the link shows only the thank-you page.
- **Files.** Root `%kernel.project_dir%/var/contributions/<invitation id>/` (parameter `app.contributions_root`), outside `public/` and outside `var/media`, so the deploy keeps it. A file is served only by a controller: under `/einladung/{token}/` to the link's holder, under `/admin/einladungen/` to staff. Any other address answers 404.
- **Limits.** Per invitation at most 30 photos (JPEG, PNG, WebP, HEIC; 10 MB each, as venue photos), 10 videos (MP4, MOV, WebM; 2 GB each), 12 GB in all. An upload beyond a limit is refused with a sentence. HEIC is stored as sent and never converted; an author photo is JPEG, PNG or WebP.
- **Upload in pieces** (#105). The script cuts a video into pieces of 8 MB and sends them in order. The server knows `bytes_received` per file, appends a piece only when its offset equals that number, and answers with the new number; any other offset is answered with the current number, so an interrupted upload continues from there, also after the page was reloaded and the same file chosen again (same name and size). Without JS there is no video upload: the link fields are the way.
- **Drafts.** «Als Entwurf übernehmen» dispatches the `Cms` commands of S21; nothing is published by it. A draft takes the first YouTube or Vimeo link as its one video (Q-3). A topic counts as «Veröffentlicht» when the guide made from it has a `published_on` that is not in the future.
- **Privacy.** One line on the first step links to `/datenschutz`; #98 adds one sentence there. No further machinery.

### S31. Not building

- Playing uploaded videos on public pages; transcoding; a player of our own. The public site embeds YouTube and Vimeo only.
- Pushing videos to YouTube automatically.
- More than one video in an Erfahrungsbericht or a Hochzeitstipp.
- A login for professionals.
- Publishing a submission automatically.
- Texts written by a language model, for the meta description and for the proposed text of the entry flow.
- Final look and wording: build with the existing components and the wording of the issues and previews.
- Search filters for the new fields (ideal guest number, food options, Eigene Küche); the ideal range on cards or in the guest filter.
- Prices on the Paket screen beyond what `/fuer-locations` shows; online payment.
- GH-18, and everything in `docs/product.md` § Open product questions.
- Also not: a HEIC converter; thumbnails or derivatives of uploaded files beyond what a cycle's section names; a new Composer or npm package; an API; e-mail reminders for unfinished questionnaires; a status page for the professional beyond the thank-you page; changes to the Vue photo island beyond R-82.

A cycle that needs one of these does not build it: it writes the need under "Carried forward" in its outcome file.

### S32. Billing and Bexio (owner, 2027-01-01)

The owner wants everything about invoices to go through a port with an adapter to a third-party system, Bexio first, built now and without a token (G22). #110 builds it.

- **Module.** `Billing`, a new module that depends on no other module. No module depends on it yet: the first cycle that issues an invoice from the back office adds that arrow (expected from `Crm`). A public module never depends on it.
- **Port.** One interface, or a few small ones, in `Billing\Port`, with `final readonly` value objects. It speaks in the site's terms (customer, invoice, line, amount in Rappen, state, due date) and names nothing of Bexio; the reference to a record in the other system is an opaque string. A caller can swap the system behind it without a change.
- **Adapters** in `Billing\Adapter\<Name>`: `Bexio` (REST, JSON, Bearer token, over the installed `symfony/http-client` with a scoped client; no SDK and no new package), `InMemory` (tests and dev), and the answer without a token: the container starts, and the first use throws a domain exception that says billing is not configured. Only `Billing\Adapter\Bexio` knows a Bexio path, field or id. phpat: `Port` uses no adapter, nothing outside `Billing\Adapter\Bexio` uses it, and a probe test proves the rule fires. The new layers are added to the layer rules; no existing rule is loosened.
- **Errors.** A caller never sees an HttpClient exception: the adapter turns Bexio's answers (401, 403, 404, 422, 429, 5xx, timeout, unreadable body) into the module's own exceptions, the simplest set that lets a caller tell "try again later" from "this request is wrong" from "not configured". At most one repeat, and only after a 429 that names a short wait.
- **Configuration.** `BEXIO_API_TOKEN` (empty in `.env`) and the base URL as a parameter. The ids of the owner's Bexio account that an invoice needs are env variables or parameters, never values in the repository (it is public). Research says which ones Bexio requires.
- **Never the real API.** No lane, test or CI job calls `api.bexio.com`. Tests run the Bexio adapter against `MockHttpClient` with answers in the shape of Bexio's OpenAPI specification and assert method, path, headers and body of every request.
- **Reference.** A copy of the tracked files of the owner's `bexio-cli` lies in the lane under `.rpi-tracking/bexio-cli/` (git-ignored; Bexio's specification is not ours to publish, so nothing of it is committed, and test fixtures are written by hand in its shape). Worth reading there: `docs/reference/bexio-openapi.json` (large: query it with `jq` or python, never read it whole), `docs/reference/README.md`, `docs/research/findings.md`, `docs/permissions.md`, `.claude/rules/client.md`, `docs/outcomes/02-client.md` and `10-skill-invoices.md`, `internal/client`.
- **Not in #110:** a table or migration, a back-office screen, a mail, a webhook, automatic invoicing, online payment, bookkeeping (journal, accounts, VAT reports), a write to the CRM, a second real adapter. Calling Bexio is not "an API" in the sense of S31, which means offering one.
- **S25 and this cycle.** The port, the Bexio adapter and the in-memory adapter are the requirement, so "no abstraction with one caller" does not count against them. It counts against the rest: no port method without a use case that research names, and no Bexio endpoint "for completeness".

### S33. The role «Mitarbeiter» (owner, 2027-01-01)

The owner's words: the role «Redaktion» is renamed to «Mitarbeiter». Mitarbeiter do sales: deals, Locations, venues, "all the sales stuff". They do not see how the business does in money, and nothing of Bexio, invoices or the financial dashboards that will come later. #111 builds it.

- **Name.** Everywhere a person reads the role (back office, mails, documents, rule files) it is «Mitarbeiter». The stored value and the role constant stay as they are, unless the German word «Redaktion» itself is what is stored; then a migration renames it and keeps every user's role. No user loses or gains a role by the rename.
- **«Einstellungen» is admin only:** «Benutzer», «Audit-Log», «E-Mail-Vorlagen» and whatever else stands in that group. A Mitarbeiter does not see the group and gets 403 on each of its addresses, by a rule on the server and not only by a hidden link.
- **«Konten» is the exception** (the owner listed it under both; the more exact sentence wins, D-072): a Mitarbeiter manages the location managers' portal accounts under `/admin/konten` with every action an admin has there. The entry moves out of «Einstellungen» to where Mitarbeiter see it, next to the Locations of the CRM. The address stays.
- **Deleting.** A Mitarbeiter may delete an unpublished venue, a CRM Location and a deal, which only an admin could. The other conditions of those deletes stay (unpublished stays unpublished-only; what blocks a delete today still blocks it).
- **Money.** A Mitarbeiter sees and edits a single deal with its amount, and the prices of packages. A Mitarbeiter sees no figure that adds money up over several deals or customers: sums of a pipeline or a list, turnover, totals per month, and the like. Research lists every such place in the back office; each is hidden for the role and, where it has an address of its own, refused with 403. Counts (number of deals, page views, inquiries) are not money and stay.
- **Billing and finance later.** Every back-office screen of `Billing`, of invoices or of financial figures is admin only. #111 writes that rule into `.claude/rules/module-admin.md`, so that the cycles that build those screens find it.
- Everything else a Mitarbeiter could do as «Redaktion» stays. An admin loses nothing.

### S34. Bexio settings in the back office (owner, 2027-01-01)

The owner's words: "add a place where Junus later can add and store the bexio PAT. store it in clear text in database just in case so i can see it as well. we're business partners thats how we want it." And: the role «Mitarbeiter» has no access to that place. #112 builds it, after #110 and #111.

- **Screen.** «Einstellungen» → «Bexio» in the back office, admin only by the rule of S33 (no link for a Mitarbeiter, 403 on every address of it). It plugs in through the extension points (S12).
- **Clear text, on the owner's word.** The token is stored as it was typed, in a database column without encryption, and the screen shows it in full to an admin. Nobody adds encryption, masking, a "reveal" step or a warning text: it is decided (D-073). Two things follow from ordinary care and are not machinery: the audit log records who changed the settings and when, never the token; and the token appears in no log line, exception message, test fixture or file of the repository.
- **One source of configuration.** The same screen holds the account ids that #110 found Bexio needs (user, language, bank account, currency, payment type, revenue account, tax). After #112 the Bexio adapter reads token and ids from the database only; the `BEXIO_*` env variables of #110 go away, except the base URL parameter. `BexioConfig` of #110 stays the one class the adapter asks.
- **«Verbindung prüfen».** A button on the screen runs the check of #110 with the stored token and shows what Bexio answers and the ids to choose from, so that Junus can finish the set-up without a shell. `app:billing:check` reads the same stored settings.
- **Module.** `Billing` may depend on `Admin` from #112 on, as `Cms` and `Crm` do; it joins the back-office modules that no public module may use. The table is `billing_settings`, one row.
- **Not in #112:** a second system beside Bexio, OAuth, a reminder before the token's 60 days end (the screen may show the date the token was stored, nothing more), any invoice screen.

### S35. Invoices and the financial overview (owner, 2027-01-01)

The owner's words: "add some financial overview to the backoffice so admin users have an overview of what is financially going on and of course a way to edit and manage all the invoice stuff." #113 builds the invoices, #114 the overview. Everything here is admin only (S33): no link for a Mitarbeiter, 403 on every address.

- **Our own record first.** An invoice is a row of `billing_invoices` with its lines in `billing_invoice_lines`, owned by `Billing`: customer, title, lines (text, quantity, unit price in Rappen, VAT), dates, state, and the reference and number the other system gave it. It is written here and then transferred through the port of S32. Bexio numbers, sends and books it; a payment is recorded in Bexio and read back. CHF only. The business is VAT-registered (owner, 2027-01-01): a line's price is without VAT, the rate is stored on the line, and the invoice shows net, VAT and total.
- **Customer.** The customer of an invoice is a Location of the CRM (a company). `billing_customers` keeps, per company, the reference in the other system, found by search or created with the first transfer, and the invoice keeps the name and address it was written with. `Billing` knows the company only by its id and that copy; `Crm` may depend on `Billing` from #113 on and offers «Rechnung erstellen» on a Location and on a deal (package and price filled in). `Billing` never depends on `Crm`.
- **Managing invoices**, under «Rechnungen» in the back office: the list with state and amounts, filtered by state; create; edit while it is a draft; transfer and issue; send by e-mail through the other system; cancel; delete a draft; the PDF; «Stand abrufen» for one invoice and for all open ones, and the same once a night. The port of #110 grows by exactly what these need (cancel, delete, PDF, the paid amount, and the like): the use case now exists, so S32's rule is met. Each new Bexio request gets its tests as in S32.
- **Without a token** an invoice can be written, edited and deleted and stays a draft; transferring says that billing is not configured (S34's screen is where to fix it). The screens never fail because Bexio does: an error of the port is a message on the page.
- **Overview**, under «Finanzen»: what was invoiced, paid, is open and is overdue, for this month and this year and per month over the last twelve; and from the CRM the value of won deals and of the open pipeline, by package. The figures come from our own tables, never from a call to Bexio while the page loads. Tables and tiles from the UI kit; a chart only if the kit has one.
- **Not building:** online payment, reminders for unpaid invoices, credit notes, recurring invoices or an automatic yearly renewal, bookkeeping, exports, a second currency, webhooks, a customer area for invoices in `/konto`.

## Requirements

IDs point into `docs/scope.md`, which holds the wording.

| ID | Section of `docs/scope.md` | Requirement | Issue | Cycle |
|---|---|---|---|---|
| R-53 | Already built, to close | Several regions at once: check and close | GH-20 | 88 |
| R-54 | Badges and award (GH-22) | «Profi-Empfehlung» on cards, one line at 390 px | GH-22 | 88 |
| R-55 | Badges and award (GH-22) | Award shown as «Experten-Tipp» | GH-22 | 88 |
| R-56 | Redesign leftovers (GH-24) | Map switch «Nur Premium» / «Alle Locations», link from home | GH-24 | 91 |
| R-57 | Redesign leftovers (GH-24) | Date and guests in the scroll-along card, handed to the inquiry form | GH-24 | 92 |
| R-58 | Redesign leftovers (GH-24) | Landing page `/zentralschweiz` | GH-24 | 93 |
| R-59 | Redesign leftovers (GH-24) | Photos on the home category tiles | GH-24 | 94 |
| R-60 | Meta description of a venue (GH-44) | No "Meta-Beschreibung" under `/konto`; a save keeps the value | GH-44 | 89 |
| R-61 | Meta description of a venue (GH-44) | Stored text wins, else the built sentence | GH-44 | 89 |
| R-62 | Meta description of a venue (GH-44) | Pattern of the sentence and its parts | GH-44 | 89 |
| R-63 | Meta description of a venue (GH-44) | 120 to 155 characters; fill up and shorten in order | GH-44 | 89 |
| R-64 | Meta description of a venue (GH-44) | Singular names of the 13 kinds | GH-44 | 89 |
| R-65 | Meta description of a venue (GH-44) | Same value in `og:description` and JSON-LD | GH-44 | 89 |
| R-66 | Meta description of a venue (GH-44) | Fixed pattern, no language model | GH-44 | 89 |
| R-67 | Fields of a location (GH-43) | Mindestens, Ideal für, Höchstens | GH-43 | 90 |
| R-68 | Fields of a location (GH-43) | Eight food options, «Alles möglich» | GH-43 | 90 |
| R-69 | Fields of a location (GH-43) | «Eigene Küche» | GH-43 | 90 |
| R-70 | Fields of a location (GH-43) | Partner category «Mobiliar» | GH-43 | 90 |
| R-71 | Fields of a location (GH-43) | «Hinweis ans Team» | GH-43 | 96 |
| R-72 | Fields of a location (GH-43) | Salutation, free-text kind, further languages | GH-43 | 96 |
| R-73 | Entering a location in `/konto` (GH-49) | Three chapters with intermediate pages and animated pictures | GH-49 | 97 |
| R-74 | Entering a location in `/konto` (GH-49) | One question per screen | GH-49 | 97, 100 |
| R-75 | Entering a location in `/konto` (GH-49) | Tiles for Art and Lage; chips for Trauung, Essen, Stil | GH-49 | 97, 100 |
| R-76 | Entering a location in `/konto` (GH-49) | Fixed bottom bar with progress | GH-49 | 97 |
| R-77 | Entering a location in `/konto` (GH-49) | «Speichern & beenden», resume at the screen left | GH-49 | 97 |
| R-78 | Entering a location in `/konto` (GH-49) | Go on without filling in; checking on the Übersicht | GH-49 | 97, 104 |
| R-79 | Entering a location in `/konto` (GH-49) | Proposed text, character counter | GH-49 | 100 |
| R-80 | Entering a location in `/konto` (GH-49) | Guest screen and Essen screen | GH-49 | 97, 100 |
| R-81 | Entering a location in `/konto` (GH-49) | Photo of the hosts | GH-49 | 96, 104 |
| R-82 | Entering a location in `/konto` (GH-49) | Fotos screen: drop area, «Titelfoto», order by drag and buttons | GH-49 | 101 |
| R-83 | Entering a location in `/konto` (GH-49) | Paket screen; Standard or Premium sends the request | GH-49 | 104 |
| R-84 | Entering a location in `/konto` (GH-49) | The flow asks only what R-73 names | GH-49 | 100 |
| R-85 | Entering a location in `/konto` (GH-49) | Old wizard gone; begun entries continue | GH-49 | 104 |
| R-86 | Entering a location in `/konto` (GH-49) | 390 and 1440 px, keyboard, "du", works without JS | GH-49 | 97, 100, 101, 104 |
| R-87 | Invitations and questionnaires: the common base (GH-38, GH-45) | Invitation with a personal link, 60 days, extend, lock, delete | GH-38 | 95 |
| R-88 | Invitations and questionnaires: the common base (GH-38, GH-45) | `noindex`, not in the sitemap, no shared cache | GH-38 | 95 |
| R-89 | Invitations and questionnaires: the common base (GH-38, GH-45) | «Link kopieren», «Einladung per E-Mail senden» | GH-38 | 95 |
| R-90 | Invitations and questionnaires: the common base (GH-38, GH-45) | States and the list of invitations | GH-38 | 95 |
| R-91 | Invitations and questionnaires: the common base (GH-38, GH-45) | Steps saved one by one; continue on any device; required fields | GH-38 | 98 |
| R-92 | Invitations and questionnaires: the common base (GH-38, GH-45) | Photos, videos in pieces, link fields | GH-38 | 102, 105 |
| R-93 | Invitations and questionnaires: the common base (GH-38, GH-45) | Files are not public; staff view and download | GH-38 | 102, 105 |
| R-94 | Invitations and questionnaires: the common base (GH-38, GH-45) | Thank-you page, confirmation mail, notice to staff | GH-38 | 98 |
| R-95 | Invitations and questionnaires: the common base (GH-38, GH-45) | Submission shown with its invitation | GH-38 | 98 |
| R-96 | Invitations and questionnaires: the common base (GH-38, GH-45) | «Als Entwurf übernehmen» with a new or existing author | GH-38 | 106 |
| R-97 | Invitations and questionnaires: the common base (GH-38, GH-45) | Retention | GH-38 | 107 |
| R-98 | Invitations and questionnaires: the common base (GH-38, GH-45) | Upload limits per invitation | GH-38 | 102, 105 |
| R-99 | Questionnaire for a Location-Empfehlung (GH-38) | Area «Einladungen», what creating one asks | GH-38 | 95 |
| R-100 | Questionnaire for a Location-Empfehlung (GH-38) | Seven steps | GH-38 | 98 |
| R-101 | Questionnaire for a Location-Empfehlung (GH-38) | Questions by profession; answers survive a change | GH-38 | 98 |
| R-102 | Questionnaire for a Location-Empfehlung (GH-38) | Erfahrungsbericht as a draft | GH-38 | 106 |
| R-103 | Topic list and questionnaire for Hochzeitstipps (GH-45) | Topic list with questions and state | GH-45 | 99 |
| R-104 | Topic list and questionnaire for Hochzeitstipps (GH-45) | The 21 topics | GH-45 | 99 |
| R-105 | Topic list and questionnaire for Hochzeitstipps (GH-45) | «Einladung erstellen» on a topic; the state follows | GH-45 | 99, 108 |
| R-106 | Topic list and questionnaire for Hochzeitstipps (GH-45) | Four steps, two ways to write | GH-45 | 103 |
| R-107 | Topic list and questionnaire for Hochzeitstipps (GH-45) | Hochzeitstipp as a draft | GH-45 | 108 |
| R-108 | Answering the issues | A German comment per landed piece; close what is finished | all | every cycle (S26), CTO |
| R-109 | Not in `docs/scope.md`: the owner's request of 2027-01-01, worded in S32 | Invoices through a port; Bexio adapter with the endpoints we need; built without a token | — | 110 |
| R-110 | Not in `docs/scope.md`: the owner's request of 2027-01-01, worded in S33 | «Redaktion» becomes «Mitarbeiter»: no «Einstellungen», no money totals, nothing of billing; manages «Konten»; deletes unpublished venues, Locations and deals | — | 111 |
| R-111 | Not in `docs/scope.md`: the owner's request of 2027-01-01, worded in S34 | An admin-only place in the back office for the Bexio token, stored in clear text | — | 112 |
| R-112 | Not in `docs/scope.md`: the owner's request of 2027-01-01, worded in S35 | Create, edit and manage invoices in the back office, admin only, transferred to Bexio through the port | — | 113 |
| R-113 | Not in `docs/scope.md`: the owner's request of 2027-01-01, worded in S35 | A financial overview for admins | — | 114 |

## Reference material

- **Scope:** `docs/scope.md`. Product view today: `docs/product.md`.
- **Issues:** `docs/reference/issues/gh-<n>.md`, snapshots of 2026-12-31. Where the scope document and an issue differ, the scope document wins.
- **Previews:** `docs/reference/previews/49-location-eintragen.html` (entry flow) and `38-fragebogen-location-empfehlung.html` (wording of every question, questions per profession). The issue wins over its preview. Never read one whole.
- **Illustrations:** `docs/reference/illustrations/08-eintragen-animiert/` (the three chapter pictures, animated SVG, with `statisch/` and `webp/`), `01-lage`, `03-gebaeudearten` and the README there.
- **What exists:** `CLAUDE.md` and `.claude/rules/module-<name>.md` (a module's file loads by itself when one of its files is read). Operations and runbooks: `docs/operations.md`. Content format: `docs/content-format.md`.
- **Design:** `docs/reference/public/` (public boards), `docs/reference/admin/` (back office), the running styleguide page of the app.
- **Earlier plans:** `docs/rpi-cycles-v1.md`, `docs/rpi-cycles-v2.md`, by section only. Outcome files of #58–#87 in `docs/outcomes/`.

## W0 Foundations (no dependencies)

The gates (`make lint`, `make test`) and the CI workflow exist and have the shape the harness reads (#58), so cycles of W0 can land in any order.

### 88. `badge-labels`

- R-53: run the four statements of R-53 against the lane's stack (several `region[]`, a single `region`, the limit of 20, the checkboxes with one chip each) and name the tests that pin them. Build nothing for it.
- R-54: `search/_card`, `search/landing/_card` and `search/_similar_venues` use a new key with «Profi-Empfehlung»; the profile keeps `badge.expert_recommended` with its rosette. The badge stays on one line at 390 px.
- R-55: the label of `award.empfehlung` becomes «Experten-Tipp», and with it every place that prints the award's name (profile, package badge and select in the back office, CRM timeline sentence). No value, enum case or migration changes.
- **Done when:** a card of a venue with a published Erfahrungsbericht shows «Profi-Empfehlung» and does not wrap at 390 px; the profile of a venue with the award shows «Experten-Tipp»; no test or template still expects the text "Empfehlung" for the award; the comment files for GH-20 and GH-22 exist.

### 89. `meta-description`

- Build S28: the sentence of R-62 with the table of its parts, the length rules of R-63, the precedence of R-61.
- The read model of S28 in `Venues` for the facts `VenueDetail` lacks; `Seo\ValueObject\VenueFacts` takes the result. JSON-LD gets the fitted value (it is uncut today).
- Catalogue keys: 13 singular kinds, six Lage phrases, a phrase for each region with `stated = true` that "am {Name}" does not fit.
- R-60: `/konto` shows no "Meta-Beschreibung", neither in the editor's texts card nor in the wizard's step `texte`; the back office keeps the field. A save from `/konto` leaves the stored value as it is.
- Unit tests: every row of R-62's table with the fact present and missing, the example sentence, each shortening step of R-63 in order, the fill-up below 120, a cut that never splits a word.
- **Done when:** a demo venue without a stored text has a description of 120 to 155 characters, identical in `<meta name="description">`, `og:description` and JSON-LD; one with a stored text shows that text; a `/konto` save does not clear it; the issue comment names the catalogue keys.

### 90. `venue-capacity-food`

- Build the rows of S27 marked #90: the ideal range with its checks, the eight `dining` codes, `infrastructure.own_kitchen`, the partner category `furniture`.
- Back office: the ideal range beside minimum and maximum. `/konto`: the capacity card asks «Mindestens», «Ideal für» (two numbers) and «Höchstens». Both refuse what R-67 refuses, with a sentence.
- «Alles möglich» as a button beside the Essen chips in both editors, as a small script; without JS the chips are ticked one by one.
- Profile: «Ideal für 60 bis 90 Gäste» beside the capacity, and in the Markdown twin. The new terms appear with their groups as the existing ones do.
- Content format, schema, import, `VenueFactory`, `DemoStory`, `FormAreas` and its fixture: every new field and code.
- No new code enters `SearchCriteria::FILTER_CODES` or `FilterSet`.
- **Done when:** a venue saves 30 / 60–90 / 150 in both editors and the profile shows the range; an ideal range of 100–90 or of 10–200 with a maximum of 150 is refused in the form and by the database; the eight options and «Eigene Küche» can be ticked and show on the profile; a Mobiliar partner can be added; an import of a content file without the new fields changes nothing.

### 91. `map-premium`

- `/in-meiner-naehe?package=premium` shows only Premium venues, as pins and in the list below; without the parameter, or with any other value, all venues, as today. The parameter survives a place search on the page.
- A switch «Nur Premium» / «Alle Locations» on the page: two real links, the current one marked. It works without JS.
- With the parameter the page is `noindex,follow`; the canonical stays the bare address.
- The home page gets one link to the Premium view. The home page loads no Google Maps.
- `near-me.js` stays under its 4096 bytes.
- **Done when:** on the demo data the Premium view shows fewer pins than the full view and only Premium venues in the list; the switch changes the address; the home link opens the Premium view; the budget tests pass.

### 92. `inquiry-prefill`

- The scroll-along card (`templates/venues/detail/_actions.html.twig`) gets two optional fields, date and number of guests, in the sticky card from the `lg` breakpoint up. The bottom bar on a phone stays as it is: it has no room for fields.
- The venue page is cached and renders the same for everyone, so the hand-over is a small script: the card's button copies both values into the inquiry form's `eventDate` and `guests` and jumps to `#anfrage`. Without JS the two fields are not shown and the card is as today.
- A venue without an inquiry form shows no fields.
- **Done when:** at 1440 px a date and "80" typed in the card stand in the inquiry form after the button; the page's JS stays within S11; `PublicCacheHeadersTest` still passes for the venue page.

### 93. `zentralschweiz`

- A region `zentralschweiz`, type `hub`, rule cantons LU, UR, SZ, OW, NW, ZG, and its landing page row (type `region`, indexable), by a new migration; `data/geo/regions/seed.json`, `data/landing/seed.json` and the two seed tests follow (S23).
- `regions.aliases` (S20) with "Innerschweiz" for this region; the suggestion query of the home search matches aliases as it matches names.
- `/zentralschweiz` and `/vierwaldstaettersee` show each other under "Verwandte Seiten". Research finds the smallest way (the pages' `parent_id`, if the hub lists and breadcrumbs stay as they are).
- No venue that has a primary region today gets another one through the new region. Research reads the tie-break of S20 and, if it would move one, the cycle changes the proposal so that it does not; a test pins the demo venue in Kriens.
- A runbook section in `docs/operations.md`: `venue_regions` fills at the next deploy through `RecomputeVenueRegions`, with a count query for the venues whose primary region changed.
- **Done when:** `/zentralschweiz` answers 200 and lists a demo venue from Luzern and one from Zug; the sitemap holds it; the home search suggests it for "Zentralschweiz" and for "Innerschweiz"; each of the two pages links to the other; the Kriens venue keeps its primary region.

### 94. `home-tile-photos`

- Each of the 13 category tiles of the home page can show a photo instead of its illustration. Which photo is configuration: one entry per kind, pointing at a venue photo the way the home hero does (`HomeHeroQuery`, by file hash, published venues only). A kind without an entry, or whose photo is gone, keeps its illustration.
- The photo is delivered in the tile's size through `venue_picture` with fitting widths, lazy, with an empty alt text beside the tile's label.
- G18: fill the configuration as the gate says.
- The home page stays within `HomeHtmlBudgetTest` and the Lighthouse figures of S11.
- **Done when:** with an entry for a demo venue's photo that tile shows the photo in AVIF, WebP and JPEG; a tile without an entry shows its illustration; the issue comment lists kind, venue and photo for each entry and says how to change one.

### 95. `invitations`

- The module `Contributions` (S2, S30): `MODULES`, the boundary rules, the Doctrine mapping, the catalogue `contributions`, `.claude/rules/module-contributions.md`, the module rows in `CLAUDE.md`, and a phpat probe test as the other modules have.
- `contribution_invitations` with the entity, its states and `InvitationStateChanged` (S30). Commands: create, extend, lock, delete, send by e-mail.
- Back office «Einladungen» (`/admin/einladungen`), reached from «Location-Empfehlungen» through the navigation extension point: the list of R-90 (name, piece, state, last activity; per row copy link, lock, delete) and the form of R-99 (name required; e-mail, profession, location from the venue list, note).
- After creating: the screen of one invitation with the link, «Link kopieren» (a small script; the link is also plain text to select) and, when an e-mail address is stored, «Einladung per E-Mail senden» (mail in "du" with the link). The screen includes one partial per panel (hotspot table); this cycle builds the panel with the invitation's own data.
- Public: `/einladung/{token}` greets with the name («Hallo Anna»), says what is asked, and sets the state `opened`. Unknown, locked and expired tokens get the short page of S30. Headers of S10; the routes are in no sitemap.
- `ContributionsStory` with invitations in each state and one fixed demo token, so that `make lighthouse` and `make validate-html` can open the page.
- **Done when:** F-3 of the scope works on the lane's stack; the list shows the state `open`, and `opened` after the link was visited; a locked and an expired link answer 404 with the short page; the invitation mail is in Mailpit; `PublicPagesStartNoSessionTest` covers the new page; `make phpstan` fails when `Search` uses a class of `Contributions` (probe).

## W1 Fields, flow shell, questionnaire

### 96. `venue-contact-extras`

- Build the rows of S27 marked #96: `team_note`, `contact_salutation`, `custom_kind`, `languages_other`, the hosts' photo.
- Back office and `/konto` editor: each field on the card it belongs to (contact, terms, wedding). «Hinweis ans Team» can be written only in `/konto`; staff read it on the venue and in the review of a new location (`/admin/pruefung`).
- The hosts' photo: upload, replace and remove in both editors (JPEG, PNG, WebP, the limits of a venue photo); the profile shows it beside the contact for every package.
- Profile: `custom_kind` in place of «Besondere Location» in the head and the facts; the further languages after the fixed ones. Cards, filters and the meta description keep the fixed kind.
- Content format, schema, import, `VenueFactory`, `DemoStory`.
- **Done when:** each field saves in both editors and survives an import; `team_note` appears in no public response (a test greps the profile and its Markdown twin); a `custom_kind` on a venue of another Haupt-Art is refused; the profile of a demo venue shows the hosts' photo.

### 97. `entry-flow-base`

- Build the shell of S29: `EntryScreen`, the flow's controller and layout (question, one grey sentence, the fixed bottom bar with «Zurück» and «Weiter», the progress bar in three segments, «Speichern & beenden» at the top right), the chapter pages with the animated SVG of `08-eintragen-animiert` (still under `prefers-reduced-motion`).
- `portal_entry_drafts` and `portal_submissions.current_screen`, with resume: `/konto` lists a begun entry with "Weiter eintragen", which opens the screen it was left on.
- Chapter 1: Art and Lage as tiles with line icons (radio inputs, so they work with the keyboard and without JS), Name und Adresse, Gästezahlen und Nutzung with «Mindestens», «Ideal für», «Höchstens». The venue is created at the end of the chapter as S29 says.
- «Weiter» and «Speichern & beenden» both save; both work without JS. Every screen can be left empty, with the one exception of S29.
- After chapter 1 the flow hands over to the old wizard (S29). "Neue Location eintragen" starts the new flow.
- **Done when:** a manager goes through chapter 1 at 390 px with the keyboard alone and lands in the old wizard at its first gap with every value in place; «Speichern & beenden» on the Lage screen and "Weiter eintragen" open the Lage screen with the Art chosen before; leaving the chapter without a name leads back to the name screen; an eleventh unfinished entry is refused.

### 98. `questionnaire-expert`

- The engine of S30 and `contribution_submissions`: steps rendered from a definition, each step saved on «Weiter», resume at the current step on any device, required fields marked with * and enforced when leaving a step forwards, «Zurück» without loss. States `started` and `submitted` through the invitation.
- The definition for a Location-Empfehlung: the seven steps of R-100 with the wording of the preview, the profession questions of step 5, the prefill from the invitation (name, profession, location). The location is chosen from the published venues, with free text as the way out.
- Step 6 holds the link fields (several, YouTube, Vimeo, WeTransfer, Dropbox) and the name for the photo credit in `_uploads.html.twig`; the author photo of step 1 and the uploads come with #102.
- Sending: the thank-you page, the confirmation mail to the person, the notice to staff (`site.contact_email`). After that the link shows only the thank-you page.
- Back office: the panel `_submission` on the invitation screen shows every answer under its question, also those of a profession no longer chosen.
- The privacy line on step 1 and the sentence in `/datenschutz` (S30).
- **Done when:** F-4 of the scope works without its uploads: steps 1 to 4 on one device, the same link on another opens step 5 with the DJ questions; a missing required field holds the step; changing the profession and back keeps the first answers; both mails are in Mailpit; staff read the submission; the questionnaire pages pass `make lighthouse` and `make validate-html`.

### 99. `guide-topics`

- `contribution_topics`: topic, search term, searches per month, wanted profession, working title, the questions as an ordered list, state (`open`, `requested`, `in_progress`, `submitted`, `published`). Commands to create, edit and delete.
- Back office «Themen» (`/admin/themen`), reached from «Hochzeitstipps»: the list sorted by searches per month, and the form, in which the questions can be edited, added, removed and reordered (with buttons; no island is needed).
- The 21 topics of `docs/reference/issues/gh-45.md` by migration, each with state, profession, working title and questions exactly as written there. A test counts 21 and compares one topic word for word.
- «Einladung erstellen» on a topic: an invitation of kind `guide` with the topic (the column on `contribution_invitations`), name required, e-mail and note optional; then the screens of #95. Several invitations per topic.
- The state follows `InvitationStateChanged`: `requested` at the first invitation, `in_progress` at `started`, `submitted` at `submitted`. It never moves backwards by itself. Staff can set any state by hand. `published` by itself comes with #108.
- **Done when:** the list shows 21 topics in the order of their search numbers; a topic's questions can be reordered and saved; creating an invitation moves an `open` topic to `requested`; the invitation's screen and list show the topic as the piece.

## W2 Screens, files, second questionnaire

### 100. `entry-content`

- Chapter 2 without the Fotos screen: Trauung, Ausstattung, Essen, drei Wörter zum Stil, Text. One line each in `EntryScreen` marks them as built.
- Trauung, Essen and Stil are chips (checkboxes); Stil takes at most three of the nine values, refused beyond that with a sentence. Essen has the options of R-68 and «Alles möglich». Ausstattung asks the feature groups the old step `ausstattung` asked.
- Text: the proposed text of R-79 from Art, Lage, the Stil words and the guest number, shown when the field is still empty; free to change; a character counter. No meta description.
- R-84: the flow asks nothing the table of R-73 does not name. Rules, service, table layouts, languages, rooms, documents and FAQ are not in it.
- **Done when:** the five screens save and can each be left empty; a fourth Stil word is refused; the proposal for a demo entry (Schloss, am See, romantisch and elegant, 150) reads as a sentence and is replaced by what the manager types; the screens stand in the order of R-73 (Fotos before the Stil and Text screens); a screen that is not built yet is skipped, and after the last built one the flow hands over to the old wizard.

### 101. `entry-photos`

- The Fotos screen: one large drop area, the photos below it, the first marked «Titelfoto». One line in `EntryScreen` marks it as built.
- Order by dragging and by two buttons per photo (move forward, move back), so it works with the keyboard and on a phone. The `<noscript>` form of today stays the way without JS.
- The change is made in the existing photo island and its endpoints; the `/konto` editor's photo page and the back office get the mark and the buttons with it.
- **Done when:** five photos upload at 390 px; a photo is moved to the front with the buttons by keyboard alone and carries «Titelfoto» after a reload; `make admin-test` covers the buttons and the mark; the island stays within the admin budget.

### 102. `questionnaire-photos`

- `contribution_files` and the store of S30: files under `app.contributions_root`, named by id, never under `public/`.
- Photos in the questionnaire: a plain file field that takes several files (JPEG, PNG, WebP, HEIC), in the uploads step and for the author photo of step 1 (no HEIC there). The person sees what they uploaded and can remove each one; HEIC shows a placeholder with its file name.
- Serving: one controller for the link's holder, one for staff, both streaming from the store with `nosniff`; the panel `_files` on the invitation screen lists every file to view and download.
- The limits of S30 for photos and the total, checked before a file is stored (R-98).
- Deleting an invitation removes its directory.
- A runbook section: where the files lie, how to read the free disk (`sh bin/deploy check`) (G19).
- **Done when:** a photo's address answers 404 without the token and without a staff login, and 200 with either; a 31st photo is refused with a sentence; a HEIC file is stored and can be downloaded by staff; deleting the invitation leaves no file behind.

### 103. `questionnaire-guide`

- The definition for a Hochzeitstipp: the four steps of R-106, with topic and working title at the top of step 2.
- Step 2 offers «Frei schreiben» (one large field, the topic's questions beside it as prompts, guide value 600 to 900 words) and «Entlang der Fragen» (one field per question, none required). Switching keeps what was written in each; without JS the switch is a pair of links that save first.
- Optional in both: a title proposal, five short tips, questions of couples with answers.
- Step 3 renders `_uploads.html.twig` as it is on `main`; step 4 has the three confirmations.
- The topic's questions are copied into the submission when the person first opens step 2, so a later edit of the topic does not move answers.
- **Done when:** F-6 of the scope works up to "Eingereicht": a guide invitation opens the four steps, six of eight questions answered «Entlang der Fragen» are saved, a switch to «Frei schreiben» and back keeps both texts, and sending moves the topic to `submitted`.

## W3 Finish the flow, videos, first draft

### 104. `entry-finish`

- Chapter 3: Gastgeber und Kontakt (the hosts' photo of #96 above contact person, salutation and contact details, with the text of GH-49 point 8), Paket, Übersicht.
- Paket: Gratis, Standard and Premium with the services `/fuer-locations` names. Choosing Standard or Premium sends the same request as there (`PortalMailer::sendPackageRequestNotice`, the event `PackageRequested`) once, and tells the manager that the team will get in touch; the entry stays Gratis.
- Übersicht: every point of the flow with its value or "fehlt", and «Ändern» to its screen; the rights checkbox; submit only when the facts of S29 are there. Submitting does what the old wizard's last step did (`SubmitLocation`, both mails, `LocationSubmitted`).
- Remove the old wizard: `WizardStep`, `WizardForms`, `WizardController`, `NewLocationController`, their templates and tests, and the hand-over of S29. The old addresses (`/konto/locations/neu`, `…/einrichten`, `…/einrichten/{step}`) redirect into the flow. Links in `/konto` and in the rejection mail point to the flow.
- R-85: an entry begun in the old wizard opens at the first screen without a value and has every value it had.
- Walk F-1 and F-2 of the scope at 390 px and with the keyboard alone, and with JS switched off.
- **Done when:** F-1 ends with a submitted entry that staff accept as today; F-2 resumes on the Essen screen; no class or template of the old wizard is left; a fixture entry in the old wizard's state continues in the flow; choosing Premium puts the notice in Mailpit and the request on the company in the CRM.

### 105. `video-upload`

- Upload in pieces as S30 describes: the endpoints under `/einladung/{token}/`, the append with the offset check, the completed mark when the last byte is there, the type check (MP4, MOV, WebM) on the first piece.
- The script in the uploads step: several videos, a progress bar each, continue after a dropped connection, and after a reload when the same file is chosen again. It stays within the 15 KB of the page.
- The limits of S30 for videos and the total, checked when an upload is announced and again as pieces arrive (R-98).
- The link's holder sees each video by name and size and can remove it. Staff view it in the panel `_files` with `<video controls>` and download it; the controllers answer range requests. `SecurityHeadersListener` allows `media-src 'self'` on that back-office screen only.
- A Vitest for the script's cutting and resuming; an Application test that sends a file of more than 26 MB in pieces, breaks off, asks for the offset and finishes.
- **Done when:** the test above passes and the stored file equals the sent one byte for byte; a piece with a wrong offset is answered with the right one and changes nothing; an eleventh video and a file announced with more than 2 GB are refused; staff play and download a demo video; public pages still send no `media-src`.

### 106. `expert-draft`

- «Als Entwurf übernehmen» in the panel `_takeover` of a submitted Location-Empfehlung invitation.
- The author: pick an existing one, or create one from the answers (name, role from the profession, short portrait as bio, website, Instagram, the author photo of the submission) through `SaveAuthor`. `authors` gets an Instagram address, editable in the author form and shown on the author's page beside the website.
- The venue: the one chosen in the questionnaire; when the person typed free text, staff pick the venue first.
- The draft through `SaveExpertReport`, without `published_on`: linked to venue and author, the answers under their questions as the body for staff to rewrite, the first YouTube or Vimeo link as its video. Research lists the fields `SaveExpertReport` requires and says where each comes from.
- The submission remembers the draft made from it; the panel then links to it and offers no second take-over.
- **Done when:** F-5 of the scope works up to the draft: one click creates an Erfahrungsbericht that is not public, with author, author photo and venue; a free-text location asks for the venue first; a second click is not possible; nothing is published.

## W4 Second draft, retention

### 107. `contribution-retention`

- A console command `app:contributions:purge [--dry-run]` after the pattern of `app:inquiries:purge`, with a step in `bin/cron-daily`.
- It deletes: an invitation that was never sent, with its rows and files, 30 days after its link expired; the video files of a sent questionnaire 90 days after sending, the rows marked so that the panel says "gelöscht am"; unfinished pieces of uploads older than 7 days.
- Answers and photos of a sent questionnaire stay until staff delete the invitation.
- A runbook section in `docs/operations.md`.
- **Done when:** with a frozen clock each of the three rules deletes exactly what it names and `--dry-run` deletes nothing; `tests/Deploy` and `HostingFilesTest` know the new step; ShellCheck passes.

### 108. `guide-draft`

- «Als Entwurf übernehmen» for a submitted Hochzeitstipp invitation, in the same panel and with the same author step as #106.
- The draft through `SaveGuide`, without `published_on`: «Entlang der Fragen» makes each answered question a subheading with its answer below; «Frei schreiben» takes the text as it is. The title proposal becomes the title (else the working title), the five tips a list in the body, the questions of couples the guide's FAQ, the first YouTube or Vimeo link its video.
- Every uploaded picture that gd can read becomes an article image through `UploadArticleImage`; the panel lists the Markdown line of each and names the HEIC files that were left out.
- The topic's state `published` follows the guide (S30): shown as «Veröffentlicht» once the guide made from the topic is live.
- **Done when:** F-6 of the scope works to its end: the draft has the questions as subheadings, the pictures are under "Bilder für Beiträge", publishing the guide shows the topic as «Veröffentlicht», and nothing was published by the take-over.

## W5 Acceptance

### 109. `acceptance`

- Depends on every other cycle and is alone in its wave.
- Walks the flows F-1 to F-7 of `docs/scope.md` and the eleven lines of its "Done means" in the running application with the seeded data. Each one passes, is fixed here, or is listed in the report.
- Compares the cycles with each other: logic that two lanes each built (the two take-overs, the two file controllers, the flow's and the editor's forms for the same field), different names or interfaces for the same thing, code that no requirement asks for, leftovers of the old wizard and of the hand-over of S29. It fixes what is small and lists the rest in the report as "not scheduled"; the CTO decides whether one becomes a cycle.
- Checks S26: every issue has its comments, and the issues with nothing left are closed. What is missing goes into the report for the CTO.
- Writes the release report `docs/release-report.md`: each requirement R-53 to R-108 with its state, what is pending for a human (G17 to G21, the runbook queries, the deploy), what is not scheduled.
- A cycle that the CTO adds after this one has a bullet in its section: bring the release report up to date.
- **Done when:** every flow and every "Done means" line passes or is in the report; the gates are green; the report exists.

## W6 Invoicing (added after the plan)

### 110. `bexio-invoicing`

- The owner's request of 2027-01-01 (R-109). Read S2, S12, S13, S19, S25, S31 and S32; S32 holds the rules of this cycle.
- **Research answers two questions.** (1) How does the back office track packages, deals, prices and invoices today (`Crm`, `Cms`, `Venues\ValueObject\Package`, `/fuer-locations`)? Is anything called an invoice, a payment or "paid" stored anywhere? From that: the use cases the port needs, each with who would call it. (2) Which Bexio endpoints, fields and account ids do those use cases need (reference copy of S32), and what has the owner's CLI learned about the API that the specification does not say (findings, client rules)?
- **Upper bound of the port**, narrowed by research to what the use cases need: check the connection; customer: find by reference, search by name or e-mail, create, update; invoice: create as a draft for a customer with lines (text, quantity, unit price, VAT), title and due date; read one (number, state, totals, open amount, dates); list those of a customer; issue; send by e-mail through the other system or mark as sent; the PDF; cancel or delete; read its payments. Recording a payment and everything of bookkeeping stay in Bexio.
- The module `Billing` (S32): `MODULES`, the layer and boundary rules with the probe test, the module rows of `CLAUDE.md`, `.claude/rules/module-billing.md` (current rules only, short).
- The Bexio adapter with every endpoint the port needs, the in-memory adapter, the not-configured answer, and the wiring that chooses between them (token set: Bexio; test environment: in memory).
- Console command `app:billing:check`: without a token it says what is missing and ends with a non-zero code; with one it asks the other system who we are and prints the ids the configuration needs (whichever S32 "Configuration" turns out to require), so that the owner can fill them in. Tested against `MockHttpClient`.
- `docs/operations.md`: a section "Bexio" that says where the token and the ids go in production, which rights the token needs, how to check, and what happens while none is set. The outcome file holds a table "port method → Bexio request", the list of env variables, what the owner has to do (G22), and under "Carried forward" the hook for the cycle that will issue the first invoice from the back office: which screen, which command, where the reference would be stored.
- Bring `docs/release-report.md` up to date: one short section for #110 and R-109, and G22 under "For people".
- No UI, so the checks of S11 do not apply. No issue belongs to this cycle, so S26 asks for no comment file.
- **Done when:** every port method has a test through the Bexio adapter (request and mapped answer) and the error mapping of S32 has one per case; the same behaviour tests pass against the in-memory adapter where they make sense; the container starts in `prod` without a token (`make release-check` in CI); `app:billing:check` works in both states; `make phpstan` fails when a class outside `Billing\Adapter\Bexio` uses one inside it (probe); `make lint` is green; no request left the machine for `api.bexio.com`.

### 111. `mitarbeiter-role`

- The owner's request of 2027-01-01 (R-110). Read S12, S13, S16, S25, S31 and S33; S33 holds the rules of this cycle. It runs beside #110 and touches nothing of `Billing`.
- **Research lists**, each with file and address: how the two roles are stored, named and checked today (security configuration, voters, attributes, the navigation extension point, templates); every entry of «Einstellungen»; every action that is admin only today; every place that shows money added up over several records (CRM lists, pipeline, dashboard, statistics, exports); and where «Redaktion» is written (catalogues, mails, documents, rule files, seeds, tests).
- The rename, the admin-only group, «Konten» for Mitarbeiter and its new place in the navigation, the three deletes, and the hidden totals, as S33 says. One way of checking a right, the one the back office already has; no second mechanism beside it.
- `.claude/rules/module-admin.md` (and the rule files of `Crm`, `Cms`, `Portal` where a line became false): who may do what, in place, short. `docs/operations.md` only if a migration renames a stored value.
- Do not edit `docs/release-report.md` (the CTO adds the lines after both cycles of this wave have landed). The outcome file holds a table "what a Mitarbeiter may and may not do" and the list of hidden figures, written for the owner.
- UI: the navigation and a few buttons change; compare the back office's shell as admin and as Mitarbeiter (`make validate-html … ADMIN=1` for a changed page; the seed needs a Mitarbeiter login for the second look, add one if there is none).
- **Done when:** an application test logs in as Mitarbeiter and gets 403 on every address of «Einstellungen» and on every address of a money total, 200 on `/admin/konten` and its actions, and can delete an unpublished venue, a Location and a deal; the same tests as admin still pass; the navigation of a Mitarbeiter shows no «Einstellungen» and shows «Konten»; no page, mail or document says «Redaktion» for the role any more; a single deal shows its amount to a Mitarbeiter; `make lint` is green.

## W7 Bexio settings (added after the plan)

### 112. `bexio-settings`

- The owner's request of 2027-01-01 (R-111). Read S12, S24, S25, S31, S32, S33 and S34; S34 holds the rules of this cycle. Outcome files: `docs/outcomes/110-bexio-invoicing.md` and `111-mitarbeiter-role.md`. Before those cycles have landed, read their code with `git show bexio-invoicing:<path>` and `git show mitarbeiter-role:<path>`; implement only after both have landed and the lane is synced.
- **Research:** how a neighbouring settings screen is built («E-Mail-Vorlagen»: controller, form, command, handler, audit, navigation entry, tests), how #111 made «Einstellungen» admin only, and how `BexioConfig` and the wiring of #110 get their values.
- `billing_settings` (migration with `down()`, entity or DBAL as the neighbours do), the command that saves the settings (auditable, the token never in the audit entry), the screen with the token in full and the ids, «Verbindung prüfen».
- `BexioConfig` built from the stored row; the env variables of #110 removed from `.env`, the wiring, the tests and the documents; `app:billing:check` on the stored settings. With no row or an empty token the adapter answers "not configured" as before, and the application starts.
- The module tables of `CLAUDE.md` and the phpat rules: `Billing` may depend on `Admin`, no public module on `Billing` (probe). `.claude/rules/module-billing.md` and `docs/operations.md` § Bexio corrected: the set-up is now the screen.
- Do not edit `docs/release-report.md` (the CTO does). The outcome file says in a few plain lines, for Junus and the owner, how to enter the token and check it.
- UI: one back-office page; `make validate-html URL=<its path> ADMIN=1`, and a look at it beside «E-Mail-Vorlagen».
- **Done when:** an application test as admin saves a token and ids, reads the token back in full on the screen, and the row holds it unchanged; the same addresses answer 403 for a Mitarbeiter; the audit log has the change without the token; «Verbindung prüfen» is tested against `MockHttpClient` for a good token, a refused one and none; the Bexio adapter taken from the container sends the stored token; `make release-check` in CI starts the application with an empty table; no request left the machine for `api.bexio.com`; `make lint` is green.

## W8 and W9 Invoices and finances (added after the plan)

### 113. `invoices`

- The owner's request of 2027-01-01 (R-112). Read S12, S13, S19, S24, S25, S31, S32, S33, S34 and S35; S35 holds the rules of this cycle. Outcome files of #110, #111 and #112; before they have landed, read their code with `git show <branch>:<path>`. Implement only after all three have landed and the lane is synced.
- **Research:** what #110's port and adapters offer and what S35's actions need beyond it (the Bexio requests for those: reference copy of S32 in the lane, research artifact of #110 in the main checkout's archived tracking files or on its lane); how a CRM screen with a list, a form and row actions is built, and where a Location and a deal would carry «Rechnung erstellen»; how the nightly job runs commands; what #111 left as the way to make a screen admin only.
- The three tables (migration with `down()`), the invoice with its states, commands and handlers for every action of S35, the list and the form under «Rechnungen», the two buttons in the CRM, the new port methods with the Bexio and the in-memory side, the nightly refresh, demo invoices in a story of its own.
- Size L: the plan marks a handoff point (suggested: after tables, states, commands and port methods; then the screens).
- Do not edit `docs/release-report.md`. The outcome file holds, for the owner, the invoice's states in plain words and what works before a token is stored.
- UI checks of S11 for the new pages, as admin.
- **Done when:** on the lane's stack an admin writes an invoice for a demo Location from a deal, edits it, and deletes another; with the in-memory adapter in tests it is transferred, issued, sent, read back as paid, and cancelled; without a token the transfer shows the not-configured message and the invoice stays a draft; every address answers 403 for a Mitarbeiter; every new port method has its Bexio tests; `make phpstan` fails when `Billing` uses `Crm` (probe); `make lint` is green; no request left the machine for `api.bexio.com`.

### 114. `finance-overview`

- The owner's request of 2027-01-01 (R-113). Read S12, S13, S19, S25, S31, S33 and S35. Outcome files of #111 and #113.
- **Research:** which figures the tables of #113 and the CRM's deals can give, where the back office has a dashboard or tiles to build from, and how the CRM's figures reach a page of `Billing` without a dependency of `Billing` on `Crm` (an extension point, or the page lives where it may read both).
- The page «Finanzen» with the figures of S35, read models in DBAL, the navigation entry, admin only.
- Do not edit `docs/release-report.md`. The outcome file explains each figure in one line (what is counted, from which date).
- UI checks of S11 for the page, as admin.
- **Done when:** with the demo invoices and deals of the seed each figure on the page equals a hand count in a test; a Mitarbeiter gets 403 and sees no link; the page makes no request to the port; `make lint` is green.

## Out of scope / proposals (not scheduled)

What the scope document excludes is in S31, where teammates read it. Ideas noted for later:

- The ideal guest range on cards and in the guest filter (Q-12); filters for the new food options.
- Several videos per Erfahrungsbericht or Hochzeitstipp (Q-3).
- A HEIC converter, once it is known what the hosting offers (Q-5, `deploy/probe.php`).
- Date and guests in the bottom bar on a phone (#92 leaves it as it is).
- Carried over, waiting for the owner: the branch `google-rating-drop`; the security batch of the audit of 2026-11-04; the Bridebook crawler, parked. Earlier proposals: the last sections of `docs/rpi-cycles-v1.md` and `docs/rpi-cycles-v2.md`.
