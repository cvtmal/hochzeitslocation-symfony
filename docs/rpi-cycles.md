# Hochzeitslocation: RPI cycles

_Last updated: 2027-01-01 · Source of scope: `docs/scope-sales-flow.md` · Who runs it: the CTO playbook (skill `dark-factory:cto-playbook`)_

We are fitting the deal flow of the back office's CRM to how packages are really sold on hochzeitslocation.ch: five phases, a deal started in one dialog, an offer e-mail with a public confirmation page, winning by hand, an invoice task at the yes, activation with the contract term as a step of administration, contracts that renew themselves, and calmer screens for sales people. The scope document is the scope. This file turns it into `/rpi` cycles and sets the order.

The application exists and is online. Cycles #0–#57 are in `docs/rpi-cycles-v1.md`, #58–#87 in `docs/rpi-cycles-v2.md` (scope `docs/scope-v2.md`), #88–#114 in `docs/rpi-cycles-v3.md` (scope `docs/scope.md`, the finished issue batch, and the owner's requests of 2027-01-01), all archived unchanged. Nobody reads those files as a whole. Cycle numbers below #115, the gates `Q1`–`Q20` and `G2`–`G21`, and the requirements `R-1`–`R-113`, `LP-5`, `MK-1` and the like in `CLAUDE.md` and `.claude/rules/` point into them. What those cycles built is described in the module notes `.claude/rules/module-<name>.md`, which are the handoff for everything before #115.

**Names.** `#n` is a cycle. `R-n` is a requirement; R-114 to R-138 are in `docs/scope-sales-flow.md`. `Q-n` is an open question of that document, each decided there or in the gates below. Flows are A to F, and `DM-n` is line n of its "Done means". On screens a **Location** is the CRM company (code `Company`, table `crm_companies`), an **Eintrag** its venue, a **deal** one sale of a package to a Location, a **Phase** a row of `crm_deal_stages` (code: stage). **Sales** is a user with the role «Mitarbeiter» (`ROLE_EDITOR`), **admin** one with `ROLE_ADMIN`, **a back-office user** either.

One cycle = one slug = one pass through Research → Plan → Implement → Review. A cycle ends with the gates green and exactly one commit on `main`. Cycles are grouped in **waves**: cycles in the same wave depend only on earlier waves, so they run in parallel, each in its own **lane** (git worktree + ports).

**Reading guide (context budget).** A session working on a cycle reads: this file from the top down to the end of **Settled decisions**, then the rows of **Requirements** for the IDs in its cycle's overview row (each row names the section of `docs/scope-sales-flow.md` to read), **Reference material**, its own cycle section, and the outcome files `docs/outcomes/<nn>-<slug>.md` of the cycles in its "Depends on" column. Of the scope document it reads those sections, plus the flows and the questions (`Q-n`) that its cycle section cites, and nothing else. Nothing else from this file, and nothing from the archived plans beyond a section this file names.

## How to run a cycle

The CTO session assigns cycles to teammates (the CTO playbook, skill `dark-factory:cto-playbook`); a teammate follows the teammate guide (skill `dark-factory:teammate`). The RPI commands come from the `rpi` plugin.

1. `/rpi-research <slug>`: the task description is the cycle's section below plus **Settled decisions**. Cycles marked **Plan** in the overview start at `/rpi-plan <slug>`.
2. Then `/rpi-plan <slug>` → `/rpi-implement <slug>` → `/rpi-review <slug>`. RPI asks for `/clear` between phases. A teammate cannot clear itself, so **a phase boundary is a session boundary**: the CTO ends the teammate and starts a fresh one for the next phase. The artifact on disk is the only handoff.
3. RPI's "the human reviews before `/clear`" checkpoints go to the CTO, never to the owner. The teammate ends each phase with the short report from the teammate guide; the CTO accepts it or sends it back.
4. If the review says `Needs Rework`, the cycle re-enters the phase the review names. A cycle counts as done only when its review says `Complete` and its commit is on `main`.
5. The implementation session writes `docs/outcomes/<nn>-<slug>.md`, and the review session corrects it before it lands the cycle, so the file is part of the cycle's commit: interfaces, names, commands, deviations, decisions taken, what is carried forward. It is the handoff to later cycles, so write it for a reader who has not seen the code. Keep it under 80 lines.
6. The CTO then sets the cycle's row in the overview to `✅ Done`. Only the CTO edits this file.

Artifacts land in `.rpi-tracking/{research,plans,changes,reviews}/<date>/<slug>-*.md` inside the lane's worktree (git-ignored). `harness lane close` copies them to the main checkout before it removes the worktree.

## Important

- **Never ask the owner to decide.** Apply your own recommendation, record it (research artifact, then the outcome file) and move on. The only exceptions are the **Owner gates** below, and each of those has a default.
- **One commit per cycle**, squash-merged by the CTO from the cycle's pull request (local rule L-11; nobody runs `harness land`). The subject is `<slug>: <what it delivers>`. Rework after landing goes in a new commit on top. Commit rules: `CLAUDE.md` § Git.
- **The app stays runnable.** After every cycle, `make init` works in a fresh lane, `make db-fresh && make seed` loads the demo data, and `http://localhost:${NGINX_HOST_PORT}/health` answers `{"status":"ok"}`. `main` can be deployed after every landing: no landing leaves a sales person or a venue with a step that leads nowhere (S36).
- **Tests are part of the cycle**, not of a later one. Every rule a cycle implements has a test in it.
- **No secrets and no personal data in the repository.** A lane has the demo data only: tests and checks use fixtures in the shape of the real data, never the real data.
- **Scope is the scope document.** A cycle that finds a gap writes it under "Carried forward" in its outcome file; the CTO decides whether it becomes a cycle.
- **Effort.** There is no deadline. The owner's measure is "don't do a PhD: if it works, it works": the simplest build that meets the requirement, one research round, no engineering for unrealistic input (lower the limit and refuse it), no option that nobody asked for. At most two people use the back office, never on the same thing: no concurrency work beyond the locks the deal handlers already take.
- **Existing data is real.** Production holds deals in every phase, contract dates, tasks and e-mail templates. A migration keeps data. A migration that re-keys, merges or deletes rows prints its counts before it changes anything, aborts on a state it does not expect, and gets a section in `docs/operations.md` with a read-only count query and what each outcome means. Never state what production holds; the count decides.
- **Harness sessions may deploy (owner, 2027-01-01; local rule L-13); none changes `robots.txt`.** The CTO runs `deploy.yaml` after a landing; a lane has nothing to deploy.
- **S25, S31 and S36 bind every cycle** and are read by every teammate, whatever a local rule says about reading only the settled decisions a cycle section names.
- **UI cycles** build from the back office's kit (`templates/admin/components/`, the Vue kit in `admin-ui/src/components/`, the `--a-*` tokens, the styleguide page) and add no component where the kit has one. The work is done on a desktop: look at every changed screen at 1280 px and 1440 px, as admin and as Mitarbeiter (the seed has both logins); it must stay usable at 390 px (S11). With no browser tools in the session, run `make validate-html … ADMIN=1` and `make lighthouse … ADMIN=1` and say so in the outcome file. Do not polish.
- **Copy is German** and goes into the module's catalogue (S4). Back-office texts are plain and warm (R-137) and never assume that a contact is a call (R-116). A mail to a venue addresses it as the existing CRM templates do.
- **`.claude/rules/module-crm.md` has 49 KB and loads in every CRM session.** A cycle corrects there what it made false and adds at most ten lines, under one heading of its own (`**Built in #<n>**`); what it built and why goes into the outcome file.

## Running cycles in parallel

1. **One lane per cycle.** `harness lane open <slug> --no-install` (local rule L-1) creates the worktree `.claude/worktrees/<slug>` on branch `<slug>` from `origin/main` and assigns a lane letter and port. A session enters it with `EnterWorktree` and its `path`. Two cycles never share a working tree, and nobody builds in the main checkout.
2. **Ports.** Each lane is its own Compose project with its own containers, Postgres volume and `app_test`. Export the lane's ports before `make init` or `make up` (`CLAUDE.md` § Local ports and parallel lanes). `make lint` and the touched tests run in the lane, so the lane's stack must be up.

   | Lane | `NGINX_HOST_PORT` | `DB_HOST_PORT` | `MAILPIT_HOST_PORT` |
   |---|---|---|---|
   | main checkout (CTO, read-only use) | 8080 | 5432 | 8025 |
   | A | 8001 | 5433 | 8026 |
   | B | 8002 | 5434 | 8027 |
   | C | 8003 | 5435 | 8028 |
   | D | 8004 | 5436 | 8029 |

   Never start a second test run in a lane while one is running (`CLAUDE.md` § Testing). If a new lane fails at network create, pin a `10.247.x.0/24` subnet in the lane's `compose.override.yaml`; never prune networks.
3. **Finishing.** After the review is `Complete` the teammate commits and reports; it does not land (local rule L-11). The CTO runs `harness lane sync <slug>` and `.rpi-tracking/cto/prland.sh <slug> "<slug>: <subject>"`: the branch is pushed, the pull request's CI runs the gates (`make lint`, the suite in 8 shards, the byte budgets), and a green run is squash-merged into `main`. Then the CTO runs `harness lane close <slug>`.
4. **Migrations.** Name each migration `VersionYYYYMMDDHHMMSS` from the wall clock at the moment it is written. Hand-written SQL, each with a `down()`. The **Schema** column of the overview says which cycle may create or alter which table; no table has two such cycles in one wave. `crm_deal_stages` and the columns of `crm_deals` belong to #115 alone: after it no cycle alters either table, and a cycle that thinks it needs a column there writes the need into its research and asks the CTO. The tables `venue_reviews` and `venue_rating_highlights` wait for the owner's drop (branch `google-rating-drop`): no cycle touches them.
5. **Hotspot files.** Some files are owned by one cycle per wave. The others fill the slots it left and never restructure it:

   | File | Owner | Others may |
   |---|---|---|
   | `crm_deal_stages`, `crm_deals` (schema), `Crm\Entity\{Deal,DealStage}`, `MoveDealStage` and its handler | #115; #120 adds the refusal of `won` to `MoveDealStage` | write rows through the handlers; add a method to `Deal` only for a command of their own; #116 removes `changeLostReason` with its command |
   | The deal page: `templates/admin/crm/deal/show.html.twig`, `templates/admin/crm/_record_layout.html.twig`, `DealRecordController`, `DealRecordQuery`, `DealStageFormController` | #116 | add a panel of their own through `Admin\Extension\RecordPanel` (class in `Crm\Extension`, its own template, dialog, controller and read model): «Angebot» #119 then #124, «Aktivierung» #125. #120 changes the «Gewonnen» button in `deal/_phase_bar.html.twig`, adds its dialog partial with one include in `deal/show.html.twig`, and lets `DealRecordController::show()` take the dialog's POST. #125 deletes «Paket anwenden» with its dialog and the two contract rows; #129 deletes «Verlängern» with its dialog. Nobody else edits these files |
   | The board: `admin-ui/src/islands/DealBoardIsland.vue`, `admin-ui/src/crm/Deal{Card,Column}.vue`, `Crm\DealBoardProps`, `DealBoardQuery`, `templates/admin/crm/deal/board.html.twig`, `assets/styles/crm/_deals.scss`, `assets/styles/admin/_kanban.scss`, `UiKanban*.vue` | W1 #120 · W2 #128 | #115 changes only what the new set of phases breaks |
   | `templates/admin/crm/deal/_header.html.twig`, `DealCreateController`, `CreateDeal` and its handler, `Crm\Form\DealData` | #117 | #125 and #127 add one link each to the header (their list) |
   | The timeline: `admin-ui/src/islands/TimelineIsland.vue`, `admin-ui/src/crm/Timeline*.vue`, `admin-ui/src/timeline/*`, `templates/admin/crm/_timeline.html.twig`, `_quick_actions.html.twig`, `Crm\TimelineProps` | #122 | #115 makes one change before it (the page shows the new phase after a logged contact, and `TimelineProps` loses `negotiation`); #124 adds one line to `types.js` for its entry type |
   | The back-office shell: `templates/admin/base.html.twig`, `templates/admin/layout/*`, `assets/styles/admin/_{layout,sidebar,topbar}.scss` | W0 #118 · W1 #123 | nothing; a new vanilla script gets one line in `templates/admin/components/_scripts.html.twig` |
   | `crm_tasks` (schema), `Crm\Entity\Task`, `Crm\TaskAssignee` | W1 #120 (`kind`) · W3 #129 (the renewal reminder of a new term) | write tasks through `CreateTask` or a handler of their own, with a kind S39 lists |
   | `templates/admin/crm/task/*`, `TaskListQuery` | #126 (the link on an invoice task) | #121 reads through a query of its own |
   | `crm_email_templates` (schema and rows), `Crm\ValueObject\MergeFields`, `EmailTemplatesController` and its templates, `SendCrmEmail` and its handler (#119 opens it to deals) | W1 #119 · W2 #127 | nothing |
   | `crm_deal_offers`, `Crm\ValueObject\OfferConfirmationField`, `templates/crm/offer/*`, the offer's panel | W1 #119 · W2 #124 | #126 reads the confirmation through a query of its own |
   | `ApplyDealPackage*`, `DealPackageController`, `DealPackageOfferQuery`, `PackageOfferProps`, `Crm\ValueObject\{ContractPeriod,DealProperty}` | #125; before it #120 removes the board's use of `PackageOfferProps` | #127 adds `next()` and the public length in months to `ContractPeriod`, after #125 has landed |
   | `RenewalsQuery`, `RenewalWindow`, `RenewalsWidget`, `templates/admin/crm/widgets/_renewals.html.twig`, `RenewalTasksCommand`, `crm_renewals` | W2 #127 · W3 #129 | nothing |
   | `Crm\Mailer\CrmMailer`, `templates/admin/crm/email/*` | — | add a method and a template of their own |
   | A pinned statement count (`CountsQueries`, the dashboard's and the records' ceilings in `module-crm.md`) | — | raise it by what the cycle adds, say so in the outcome file; on a rebase conflict add both lanes' raises |
   | `src/Story/CrmStory.php`, `src/Story/BillingStory.php` | W0 #115 (the phases) | later cycles append their own demo rows |
   | `config/packages/rate_limiter.yaml`, `config/services.yaml` (parameters), `Shared\Routing\ReservedPaths` | — | append their own limiter, parameter or path |
   | `bin/cron-daily`, `deploy/*`, `tests/Deploy/*`, `tests/Unit/Shared/HostingFilesTest.php` | #129 adds one nightly step | nothing |
   | `composer.json`, `composer.lock`, `admin-ui/package*.json`, `Makefile`, `compose.yaml`, `docker/*`, `.github/workflows/*`, `config/packages/security.yaml`, `tests/Architecture/*`, `config/packages/doctrine.yaml`, the module tables of `CLAUDE.md`, `templates/base.html.twig`, `templates/layout/*` | nobody: no new package, module, dependency arrow, firewall or role in this plan (S1, S2) | nothing; a need for one goes to the CTO |
   | `translations/*` | — | add keys for their own feature in their module's file; change the wording of an existing line only where their section says so. On a rebase conflict keep both sides' lines |
   | `assets/styles/admin.scss`, `admin-ui/src/islands.js` | — | append one line for their own partial or island |
   | `docs/operations.md` | — | append their own runbook section |
   | `.claude/rules/*` | — | edit their own module's rule file in place (see **Important**) |
   | `docs/product.md` | the product owner | nothing; what should change goes into the outcome file |
   | `docs/rpi-cycles*.md`, `docs/harness/*`, `docs/scope*.md`, `docs/reference/*` | CTO | nothing |

6. **Concurrency.** Four lanes at most. The rebase step and the CTO's attention are the bottleneck beyond that.

## Overview and order of execution

Size is a guess for budgeting sessions: S, M, or L (L may need a mid-phase handoff). Requirements are the `R-n` of `docs/scope-sales-flow.md`. **V** marks a cycle of the smallest version (the cut line).

| # | Slug | Wave | Requirements | Depends on | Schema | Gate | Start at | Size | Status |
|---|---|---|---|---|---|---|---|---|---|
| 115 | `deal-phases` **V** | W0 | R-114, R-115, R-116 | — | `crm_deal_stages` (rows), `crm_deals` (`stage_entered_at`, phase of existing rows) | G25, G27, G30 | Research | M | ✅ Done |
| 116 | `deal-page-phases` **V** | W0 | R-115, R-133, R-134 | — | — | — | Research | M | ✅ Done |
| 117 | `deal-start` **V** | W0 | R-117, R-118 | — | — | G24 | Research | M | ✅ Done |
| 118 | `admin-notifications` **V** | W0 | R-121 | — | creates `admin_notifications` | — | Research | M | ✅ Done |
| 119 | `offer-email` **V** | W1 | R-119, R-120 | 115 | creates `crm_deal_offers`; `crm_email_templates` (`code`, one row) | G23, G29 | Research | L | ✅ Done |
| 120 | `deal-win` **V** | W1 | R-115, R-122, R-123 | 115, 116 | `crm_tasks` (`kind`) | — | Research | M | ✅ Done |
| 121 | `sales-dashboard` | W1 | R-123, R-136 | 115 | — | — | Research | M | ✅ Done |
| 122 | `deal-timeline` | W1 | R-135, R-137 | 115, 116 | — | — | Research | M | ✅ Done |
| 123 | `admin-drawer` | W1 | R-138 | 118 | — | — | Research | S | ✅ Done |
| 124 | `offer-confirmation` **V** | W2 | R-120, R-121 | 118, 119, 120 | `crm_activity_types` (one row) | G23 | Research | L | ✅ Done |
| 125 | `deal-activation` **V** | W2 | R-125, R-126, R-127 | 116, 117, 120 | — | — | Research | L | ✅ Done |
| 126 | `invoice-prefill` **V** | W2 | R-124 | 119, 120 | — | G22 | Plan | S | ✅ Done |
| 127 | `renewal-notice` | W2 | R-129, R-130 | 117, 119, 120 | creates `crm_renewals`; `crm_email_templates` (one row) | G28, G29 | Research | M | ✅ Done |
| 128 | `deal-board` | W2 | R-123, R-131, R-132 | 115, 117, 120 | — | — | Research | M | ✅ Done |
| 129 | `renewal-roll` | W3 | R-128, R-130 | 125, 127 | — (D-087) | G26 | Research | L | ✅ Done |
| 130 | `acceptance` | W4 | all | all | — | — | Research | L | ✅ Done |
| 131 | `self-signup` | W5 | asked by the owner on 2027-01-02 (D-093) | 130, `deal-start-open` | `portal_users`, `portal_submissions`, `crm_tasks` | — | Research | L | ✅ Done |

### Waves at a glance

```
W0  #115 deal-phases  ‖  #116 deal-page-phases  ‖  #117 deal-start  ‖  #118 admin-notifications
W1  #119 offer-email  ‖  #120 deal-win
    then in freed lanes: #121 sales-dashboard, #122 deal-timeline, #123 admin-drawer
W2  #124 offer-confirmation  ‖  #125 deal-activation  ‖  #126 invoice-prefill
    then in freed lanes: #127 renewal-notice, #128 deal-board
W3  #129 renewal-roll
W4  #130 acceptance
```

A wave may hold more cycles than lanes. The CTO starts them in the order written and fills a lane as soon as it is free; a cycle marked **V** gets a free lane before any other. A cycle may start as soon as every cycle in its "Depends on" column has landed, whatever its wave.

**Lanes by kind of work.** Four tracks touch different files: the sale (#115, #117, #119, #120, #124: phases, commands, the offer and its public page), the deal's screens (#116, #122, #128: deal page, timeline, board), administration (#125, #126, #127, #129: activation, term, invoice, renewal), and the shell and dashboard (#118, #123, #121: `Admin`, widgets).

**Critical path:** #115 → #119 → #124 (offer and confirmation), and #115 → #120 → #125 (win and activation). Start #115 first; #119 starts the moment it has landed, #120 when #116 has landed too.

**Milestones.** To look at a result, the owner pulls `main` in the main checkout and runs `make db-migrate && make admin-build`.
- After W0: five phases, a logged contact moves a new deal to «Kontaktiert»; the phase bar and the contacts on the deal page; a deal from one dialog; the place for notifications in the shell.
- After #119 and #120: «Angebot senden» with a link that shows the offer; «Gewonnen» with its dialog and the task «Rechnung stellen».
- After #124, #125 and #126: **the smallest version** (flows A to E; DM-1 to DM-6 and DM-9). The CTO says so in `STATE.md`.
- After #128: the board (DM-8). After W3: renewal (flow F, DM-7).

**What can move.** #121, #122, #123, #127, #128 and #129 are not part of the smallest version: each yields its lane to an open **V** cycle and may slip to any later wave. #118 is needed only by #123 and #124.

**Cut line.** The smallest version is the nine **V** cycles (R-114 to R-127, R-133, R-134), agreed by the owner on 2027-01-01. What can land after a first release, cut from the end: #129 and #127 (renewal: no contract sold this way ends within a year), then #128, #122, #121, #123 (screens). If the CTO cuts, #130 runs on what has landed and lists the rest as not built.

## Owner gates

Every gate has a default, so no cycle is blocked as a whole. The CTO records answers here and in `docs/harness/DECISIONS.md`. G2–G21 are the earlier plans' and closed. Q-4 (an offer link works 180 days) and Q-5 (task, notification and e-mail) are answered and settled in S38 and S40.

| ID | Question | Default until answered | Affects |
|---|---|---|---|
| G1 | Where does the repository live? | Answered: `origin` is `github.com/cvtmal/hochzeitslocation-symfony`. A push or a `gh` call that answers "not found" means the wrong `gh` account is active: Owner inbox ("`gh auth switch` to cvtmal"), never a token. | all |
| G22 | The Bexio token and account ids. | Entered in the back office under «Einstellungen» → «Bexio» (S34). No lane, test or CI job ever calls `api.bexio.com`; tests use the in-memory adapter. | #126 |
| G23 | Q-3: the confirmation page in detail. The owner said details will follow. | The six optional fields of R-120, no upload, no choice of another package, no terms checkbox. The fields are one list in code (S38), so a later field is one entry and its label, with no migration and no new template. | #119, #124 |
| G24 | Q-2: list prices. | None. Sales types the price. | #117 |
| G25 | Q-1: «Verhandlung». | Dropped; its deals move to «Angebot gesendet». | #115 |
| G26 | Q-6: rolling on. | A nightly job moves the term on by its length on the end date when no cancellation is recorded; the package stays. | #129 |
| G27 | Q-7: venues that only get the newsletter. | Sales writes a note on the deal. No contact type «Newsletter»; a note moves no phase. | #115 |
| G28 | Q-8: the price at renewal. | The notice names the price of the running term; the sender can change it before sending. | #127 |
| G29 | The wording of the offer e-mail, of the renewal notice and of the sentence that says the term. | The cycle writes them from R-119, R-126 and R-128 (12 months from the activation, renews by the same length, cancel until 30 days before the end). Both mails are templates an admin edits under «E-Mail-Vorlagen»; the sentence is one catalogue line. The outcome file prints each text for the owner. | #119, #127 |
| G30 | Has somebody looked at production's deals before #115 is deployed? | The migration prints how many deals each phase holds and aborts on a phase it does not know, and `docs/operations.md` has the count query. The CTO deploys (L-13) and puts the printed counts into `STATE.md`. | #115 |

## Settled decisions

Settled now so that parallel cycles do not each decide them differently. A cycle that finds strong evidence against one records it in its research and continues on the settled path. A settled decision changes only by a CTO edit to this file.

S1–S35 keep their numbers, because `CLAUDE.md` and `.claude/rules/` cite them. Those a cycle of this plan works with are given here in short; the rest are in the table below them. The full text of S1–S17 is the section of the same number in `docs/rpi-cycles-v1.md`, of S18–S24 in `docs/rpi-cycles-v2.md`, of S25–S35 in `docs/rpi-cycles-v3.md`; read one only when your cycle works inside that topic. S36–S42 are new and hold this plan.

### S1. Stack

Symfony 7.4 on PHP 8.5, PostgreSQL 18, Doctrine ORM 3 / DBAL 4, Twig, AssetMapper, Sass through the dart-sass binary, Docker Compose for everything. No Node at runtime; no JS framework on the public site. Vue 3 islands only in `/admin` and `/konto`, and only where a screen needs one. **No new Composer or npm package in this plan.**

### S2. Architecture

Module-first monolith, `src/<Module>/<Layer>/`. Modules, layers and allowed dependencies are the tables in `CLAUDE.md` § Architecture; phpat enforces them in `make phpstan`. Reads go controller → `ReadModel` (DBAL, `final readonly` view objects); writes go command → `command.bus` → handler; no query bus. **This plan adds no module, no dependency arrow, no firewall and no role.** Everything of the sale lives in `Crm`, which may use `Admin`, `Venues`, `Geo`, `Inquiries`, `Portal` and `Billing`; the notifications live in `Admin`; `Billing` still names no class, route or table of `Crm`. The public confirmation page is a controller of `Crm` outside every firewall, as the questionnaire of `Contributions` is.

### S4. Internationalisation

German only. One ICU catalogue per module, no user-facing string outside a catalogue. Fixed vocabularies are enums or code-keyed rows with labels in catalogues. Every public route is declared in the localized form (`path: ['de' => '/…']`). Never write a `{token}` into a `+intl-icu` line, and pass a year as text. Details: `.claude/rules/i18n.md`.

### S5. URLs

Every public address sits directly under the domain; route names never change; fixed paths win over the landing route `/{slug}`; `Shared\Routing\ReservedPaths` refuses a slug that equals a first path segment. **Added:** `/angebot/{token}` is the confirmation page (S38).

### S10. Caching

Public GET pages start no session, set no cookie and send `PublicCache::page()`. Only `/admin` and `/konto` have a session. **Added:** `/angebot/{token}` starts no session and sets no cookie either, and sends `Cache-Control: private, no-store` and `X-Robots-Tag: noindex, nofollow`, as the pages under `/einladung/` do. It is in no sitemap.

### S11. Budgets and quality gates

No budget is raised (mobile Lighthouse ≥ 95, the byte budgets of `make perf-check`; `/admin` falls under `AdminAssetBudgetTest`). Every cycle: `make cs-fix` → `make lint` → the tests it touches → its pull request's CI. Every back-office UI cycle also: usable at 390 px, checked at 1280 px and 1440 px, Lighthouse Accessibility ≥ 95 on one changed screen (`ADMIN=1`), `make admin-lint` and `make admin-test`, a keyboard-only walk through each new dialog. The public page of S38 also: the 390 / 1440 px look, `make lighthouse` (its SEO category does not count: the page is `noindex` on purpose), `make validate-html`, a keyboard-only walk.

### S12. Back office (`/admin`)

Staff only, roles `admin` and `editor` (S33), server pages with Vue islands where interaction pays off, extension points in `Admin\Extension` (`NavigationItem`, `DashboardWidget`, `RecordTab`, `RecordPanel`, `SearchProvider`, `TimelineActivityType`), the audit log for every `AuditableCommand`, stale-edit checks (`expected`). A new screen plugs in through an extension point and does not edit the shell. A handler that would change nothing is not dispatched (the no-op rule of `module-crm.md`). Details: `.claude/rules/module-admin.md`.

### S13. CRM model

A deal sells a package; a Location is a company with at most one Eintrag. Money is int Rappen, CHF, before VAT (`Shared\ValueObject\Chf`, `Admin\Form\ChfTextType`).

### S19. Packages and awards

`venues.package` (`free`, `standard`, `premium`); a deal sells `standard` or `premium`, never `free`. What a package shows is decided only in `Venues\ValueObject\Package`. A package on an Eintrag is set only by `Venues\Command\ChangeVenuePackage`.

### S22. Public forms

Every public form is built like the inquiry form: a plain POST that works without JS, stateless CSRF, a rate limiter, post/redirect/get, no session, no third-party captcha. A form behind a personal link needs no honeypot: the token takes its place. A form that stores a name or an e-mail address shows one line that links to `/datenschutz`, and its cycle adds the purpose to that page.

### S24. Data

Naming, types, keys and entity mapping: `.claude/rules/database.md`. Ids come from `EntityId::generate()`. Fixed sets are `CHECK` constraints or code-keyed rows. Uniqueness and integrity live in the database as well as in the handler (`.claude/rules/validation.md`). The CRM's tables use `TIMESTAMP(0) WITH TIME ZONE`; "today" is `TaskDueDate::today()`, Europe/Zurich.

### S25. Done for every cycle

`make cs-fix`, `make lint` and the tests of the touched files green in the lane after the rebase onto `origin/main`; the full suite and the byte budgets green in the CI of the cycle's pull request, never as a local full run (local rule L-11) (a cycle that touches `bin/`, `deploy/` or `tests/Deploy` also runs ShellCheck as the CI job `ops-lint` does). The UI checks of S11 done and recorded for the screens the cycle touched. Every new rule covered by a test in the narrowest suite. The module's rule file under `.claude/rules/` corrected. The outcome file written. Nothing left unfinished without an entry under "Carried forward".

Nothing in a cycle's diff that its section does not ask for: no option that no requirement names, no abstraction with one caller, no handling of a state that cannot occur. Code that a cycle makes dead (a command, a route, a template, a catalogue key) is deleted in that cycle. A review reports each one as a major finding.

### S31. Not building

The non-goals of `docs/scope-sales-flow.md`:

- No newsletter sending from the back office, and no newsletter list.
- No reading of a mailbox: a venue's reply by e-mail is recorded by hand.
- No list prices, price rules or discount approval.
- No signed contract, no PDF offer, no e-signature.
- No online payment, and no switch-off for unpaid invoices.
- No deal from a «Paketanfrage» or from a new registration: sales is outbound.
- No automatic follow-up mails, no fixed follow-up rhythm, and no automatic «Verloren».
- No new role and no new right for «Mitarbeiter».

Also not, because a cycle might build it unasked: a new module, package, firewall or API; a table for contracts (the term stays on the deal, S39); a length or a term field on the offer; a «Link kopieren» for the offer; a dashboard widget for the deals that wait for activation; a panel «Verlängerung» on the deal; a reminder to a venue that has not confirmed; an invoice that is written, or a task that is ticked off, by the system; a package that is set or taken away by the system; notifications by push, with settings, types or a retention job; a setting for prices per package; a contact type «Newsletter»; texts written by a language model; and everything in `docs/product.md` § Open product questions.

A cycle that needs one of these does not build it: it writes the need under "Carried forward" in its outcome file.

### S33. The role «Mitarbeiter»

People read «Admin» and «Mitarbeiter»; code keeps `AdminRole::Editor` and `ROLE_EDITOR`. A Mitarbeiter does sales and may do everything that is not `ROLE_ADMIN`. Admin only: every screen of «Einstellungen» (so a sales person cannot edit an e-mail template, only the text of the mail they send), the CSV exports, every screen of `Billing`, of invoices or of financial figures, and **every figure that adds money up over several deals or customers**. A Mitarbeiter sees and edits the value of a single deal. Each new address that is admin only is refused with 403 by a rule on the server, not only by a hidden link (R-123).

### S35. Invoices

An invoice is a row of `billing_invoices`, written in the back office by an admin and transferred through `Billing\Port\BillingSystem`. `Crm` offers «Rechnung erstellen» on a Location and on a deal and fills in the form through `Crm\Extension\InvoiceCustomerDirectory` and `InvoicePrefillQuery`. Nothing in this plan calls the port or Bexio another way, writes an invoice by itself, or sends a payment reminder. Rules: `.claude/rules/module-billing.md`.

### The other settled decisions

Unchanged, and no cycle of this plan works inside them. Read the full text only when yours does.

| No. | Topic | In one line |
|---|---|---|
| S3 | Frontend | Twig components, one Sass partial each, vanilla ES modules, progressive enhancement (`.claude/rules/frontend.md`) |
| S6 | Ranking | `package_rank`, then the daily shuffle, then id |
| S7 | Merkliste | Cookie `merkliste`, never read server-side on public pages |
| S8 | Content files | The database is the master; the import dispatches `Venues` commands |
| S9 | Images | Originals outside `public/`, derivatives in five widths |
| S14 | Owner data | Nothing is inferred; a fact is set only when a venue or staff stated it |
| S15 | Brand design | Warm, light, one strong pink, Figtree, "du" on the public site |
| S16 | `/konto` | Module `Portal`, own users, firewall and session |
| S17 | Statistik | Cookieless; no new tracking in this plan |
| S18 | Vocabulary | 13 kinds, Lage, Stil, stated regions |
| S20 | Regions | `regions` in `Geo`, `venue_regions` in `Venues` |
| S21 | Landing and editorial pages | `Cms` entities, public pages in `Search` |
| S23 | Imports and seeds | A seed that production needs is a migration; demo data is Foundry and fictional |
| S26 | Answering the issues | Not in this plan: no GitHub issue belongs to it, so no comment files |
| S27–S30 | Venue fields, meta description, entry flow, questionnaires | Built by #88–#108; rules in the module notes |
| S32, S34 | Billing port, Bexio settings | Built by #110 and #112; rules in `module-billing.md` |

### S36. The sales flow: what holds for every cycle

- **Two domains.** Winning is sales: the phase, the offer, the yes, the task for the admin. Activating is administration: the package on the Eintrag and the term. Code and screens keep them apart: no handler of one dispatches a command of the other, `WinDeal` never changes an Eintrag, and nothing but `ActivateDealPackage` sets a deal's package on an Eintrag. The invoice belongs to the admin and waits for neither.
- **By hand beats automatic.** A back-office user can set every phase at any time (R-115). The system moves a deal only forward, only on the three events of S37, and never touches a deal that is won or lost. Nothing is ever set to «Verloren», reminded, invoiced, activated, downgraded or sent by the system on its own; the one nightly change is the roll of S41.
- **Deployable after every landing.** A cycle that adds a step leaves the old way working until the cycle that replaces it lands: «Paket anwenden» on the deal page stays until #125, and the offer's link shows the offer from #119 on, before #124 adds the confirmation. Two gaps are accepted: between #120 and #125 «Paket anwenden» still writes its own task «Rechnung stellen» on the Location, so a deal won in those days may have two; between #127 and #129 a venue's cancellation is written as a note on the deal, and «Verlängern» stays.
- **Money on screens.** S33. A test logs in as Mitarbeiter on every screen a cycle adds or changes and finds no sum.
- **People.** A deal's sales person is its «Zuständig» (`owner_id`); where a deal has none, `Crm\TaskAssignee::among()` decides as it does today. "An admin" for a task is the oldest active admin, through `TaskAssignee`.
- **Where things plug in.** Panels on the deal page, widgets on the dashboard and entries of the timeline come through the extension points (S12). The hotspot table says who may edit the deal page, the board, the timeline and the shell.
- **Screens.** A dialog is the kit's `_modal` with a server form. A dialog with fields to fill in reopens with its errors: the POST answers 422 with the page and the dialog open, through the `open` option of `_modal.html.twig` and `assets/js/admin/dialog-open.js`, which only the back office loads (never `assets/js/dialog.js`: the public venue page loads it and has no byte left in its budget), which #117 builds and #119, #120, #125 and #127 reuse (the contact dialogs do not do this today: they flash and redirect, and stay so; #116's dialog «Verloren» does the same). An island only on the board and in the timeline, which are islands already.

### S37. Phases and moves (R-114 to R-118)

- **Phases.** The codes are `new`, `contacted`, `offer`, `won`, `lost`, at positions 1 to 5. `offer` keeps its code and reads «Angebot gesendet». #115 moves every deal in `negotiation` to `offer` and deletes that row. The catalogue line `deal.stage.negotiation` stays, because old timeline entries name the phase.
- **`crm_deals.stage_entered_at`** (added by #115): when the deal entered its present phase. `Deal` sets it at creation and in `moveTo()`. Filled for existing deals from their newest `deal_stage_changed` entry, else from `created_at`. The board's cards (R-132) and the dashboard (R-136) read it.
- **Moves by hand.** `MoveDealStage` takes a deal from any phase to any other, with `expected` as the stale check; `lost` needs a `LostReason`; leaving `won` or `lost` clears `closed_at` and the reason. From #120 on, `won` is reached only through `WinDeal` (S39).
- **Moves by the system**, each in the transaction of its cause and with the usual `deal_stage_changed` entry: (1) the first contact on a deal in `new` moves it to `contacted`; a contact is an entry of the type `call`, `meeting` or `email_logged`, and a note is none (G27); a deal's composer has no mail tab, so the only mail sent from a deal is the offer, which is move (2); (2) a sent offer moves a deal in `new` or `contacted` to `offer`; (3) a confirmed offer wins the deal (S38).
- **Starting a deal.** Only a Location with an Eintrag gets a deal. One dialog asks for Location, package and price. The name is generated as package and year («Premium 2027», the year of the day it is created) and can be changed afterwards; «Zuständig» is the user who creates it; the phase is `new`. The price is typed, before VAT; there is no list price (G24).

### S38. Offer and confirmation (R-119 to R-121)

- **Table `crm_deal_offers`** (created by #119): id, deal (CASCADE), token (unique), package, amount in Rappen, recipient name and e-mail, sent at, sent by, expires at (sent at + 180 days, Q-4), replaced at, confirmed at, `confirmation` (JSONB, `{}` until confirmed). At most one offer per deal is not replaced (partial unique index). Sending again sets `replaced_at` on the earlier one and makes a new row with a new token.
- **Token.** 32 random bytes, base64url, stored in clear, as an invitation's is.
- **Sending.** «Angebot senden» is one server form, prefilled from the template: recipient (a contact of the Location that has an e-mail address), subject and text. Sales reads exactly what will go and may change it. It refuses a deal without a package, without a price, or without such a contact, and says which is missing; it refuses a lost deal, and a text without `{offer.link}`. The mail goes the way of `SendCrmEmail`, which refuses a deal today (`RecordKind::Deal` throws in its handler): #119 opens it to deals, so the mail is an `email_sent` entry on the deal and its Location and `INQUIRY_RECIPIENT_OVERRIDE` holds. The timeline's composer on a deal stays without a mail tab. A mail that could not be sent leaves no open offer and moves nothing.
- **Template.** `crm_email_templates` gets `code` (unique, NULL for the templates staff make). A template with a code is seeded by a migration, is edited under «E-Mail-Vorlagen» like any other, and cannot be deleted. The seeded text of `offer` invites the venue to open the link, look at the offer and accept it, and to answer the mail with questions: it reads true before #124 adds the button and after, because #124 may not change the row. Codes: `offer` (#119), `renewal_notice` (#127). Tokens of the offer, added to `MergeFields`: `{offer.package}`, `{offer.price}`, `{offer.term}`, `{offer.link}`.
- **The term in words** is one catalogue sentence, used by `{offer.term}` and by the page: 12 months from the activation, renewing by the same length, cancellable until 30 days before the end (G29). The offer stores no length; another length is set at the activation (S39).
- **The page.** `GET /angebot/{token}` (route `crm_offer`), in `Crm`, outside every firewall, with the public layout and the headers of S10. It shows the Eintrag's name, the package, the price with «zzgl. MwSt.» and the term sentence. An offer is valid while it is not replaced, not expired, and its deal exists and is not lost. Every other case, an unknown token included, gets one friendly page with HTTP 404 that names nobody and says how to reach us. A confirmed offer shows the thank-you page on every later visit.
- **Confirmation fields (G23).** `Crm\ValueObject\OfferConfirmationField` is the one list: `invoice_company`, `invoice_street`, `invoice_postcode`, `invoice_town`, `invoice_email`, `remark`; each case knows its input type, its longest length and its label key; all are optional. The form, the validation, the stored JSON (keyed by the case's value), the timeline entry and the deal's panel are built by walking that list, so a later field is one case and one label. No upload, no other package, no checkbox.
- **Confirming** is a plain POST to the same address (S22; limiter `offer_confirm`, added by #124; the page's GET has the limiter `offer_view` of #119), then a redirect back to it. `ConfirmDealOffer` has no actor. In one commit it stores the answers and `confirmed_at`, dispatches `WinDeal` with the offer's package and price, writes an entry of the new type `offer_confirmed` (position 9, not composable) on the deal and its Location, and tells the deal's sales person as S40 says. A second POST changes nothing. A deal that was already won by hand still takes the confirmation and the three notices, and gets no second invoice task.

### S39. Winning, the invoice task, activating, the term (R-122 to R-127)

- **`WinDeal`** (deal, package, price, `expected`, actor or none): sets package and price, moves the deal to `won`, and writes the task «Rechnung stellen» for an admin, on the deal, due the same Zurich day. It never dispatches a command of `Venues`. By hand it is one dialog that confirms package and price, with the same fields and catalogue keys on the board (in the island) and on the deal page (a `_modal` form); both end in `WinDeal`.
- **`crm_tasks.kind`** (added by #120): NULL for every other task (one somebody wrote, «Angebot bestätigt» of S40, the next step of S42), else `invoice`, `renewal_invoice` or `downgrade` (one CHECK that lists all three, so #127 and #129 need no migration for it). A deal has at most one task of each kind that is open, and at most one `invoice` task ever (partial unique indexes), so winning twice writes one. `is_renewal` stays as it is.
- **Waiting for activation** is read live, with no stored flag: the deal is `won`, has an Eintrag whose package differs from the deal's (the rule `DealPackageOfferQuery` has today) or carries the same package only as a granted one (CTO, D-083: a free grant the venue now pays for needs its term, else it never renews), and has no `contract_end_on`. A deal with a term is a contract and never waits again: a deal whose Eintrag was downgraded after a cancellation (S41), and an older deal of a Location that has bought another package since, stay off the list. The list «Gewonnen, noch nicht aktiviert» is a page for every back-office user (R-125 asks for one list, so no dashboard widget); the deal shows the state in its panel «Aktivierung».
- **`ActivateDealPackage`** (deal, start, months, `expected`) replaces `ApplyDealPackage`: under the locks company, deal, venue it dispatches `Venues\Command\ChangeVenuePackage` unstamped, so both commit together, and sets the term: start (default today), months (default 12, any whole number from 1 to 60), end = start plus that many months. It does not fire `VenueEvents::paidPackageSet()`, so it writes no invoice task; the CMS card «Paket» keeps firing it and keeps its task. It does not touch the phase.
- **The term** stays where it is, in `crm_deals.contract_start_on` and `contract_end_on`, so every deal keeps the term it has and no data moves. From #125 on it is written only by `ActivateDealPackage`, by `ChangeContractTerm` (the correction, open to every back-office user, in the panel «Aktivierung») and by the roll of S41. The two cases leave `DealProperty`, the inline edit and the deal dialog; the page shows the term read-only. What follows a changed end today (the open renewal task moves or is completed) moves with the writers.
- **The invoice (R-124).** An admin opens the invoice form from the task of kind `invoice` (a link only an admin sees) or from the deal. `InvoicePrefillQuery` takes package and price from the deal, and from the deal's newest confirmed offer each of company name, street, postcode, town and e-mail that the venue filled in; a field it left empty comes from the Location as today. The remark is not copied. Nothing completes the task by itself.

### S40. Notifications (R-121, Q-5)

- **In `Admin`:** the table `admin_notifications` (id, user with CASCADE, text of at most 200 characters, a back-office path, created at, read at), the command `Admin\Command\NotifyUser` (not auditable), and one place in the shell's top bar: a bell with the number of unread ones; opening it lists the unread ones, newest first; choosing one marks it read and opens its path; «Alle gelesen» marks the rest. The text is written in German by the caller, at the moment it notifies.
- **No statement in a page's own request.** Many screens have pinned statement counts. The bell reads through one JSON address after the page has loaded, from a small vanilla script that every back-office page loads (`AdminAssetBudgetTest` counts it).
- **How sales learns of a confirmation:** a task «Angebot bestätigt» on the deal, due today, for the deal's sales person; a notification for the same person with the Location's name and the deal's path; and an e-mail to their own address (`admin_users.email`, through `CrmMailer`) that names the Location and links to the deal. Task and notification commit with the confirmation; the mail goes after the commit, and a mail that fails is logged and never shown to the venue.

### S41. Renewal (R-128 to R-130)

- **A contract** is a won deal with a term. Its cancel deadline is the end minus 30 days. Its length is the whole months from the start to the day after the end, at least 1, and 12 where there is no start (D-083: an older term 01.01. to 31.12. and a new one 01.01. to 01.01. both count 12).
- **Table `crm_renewals`** (created by #127): one row per deal and term end (unique pair, deal with CASCADE): notice sent at, by whom and to whom, the price of the next term in Rappen, cancellation recorded at and by whom.
- **The list «Verlängerungen»** is a page of its own for every back-office user (R-129: one list that shows when the notice went; the widget has no room for the form and the days): the contracts that end within 60 days (`RenewalWindow`), with end, cancel deadline and the day the notice went. The dashboard widget keeps its rows and links to the page. The nightly renewal task (`is_renewal`) stays: it is what reminds a person to send the notice.
- **«Hinweis senden»** is built like «Angebot senden»: a server form prefilled from the template `renewal_notice`, with the recipient, the text and the price of the next term (default: the price of the running term, G28: that of the deal's newest `crm_renewals` row, the one of the same term end first when the notice goes a second time, else the deal's price, D-086). Tokens: `{contract.end}`, `{contract.cancel_until}`, `{contract.next_term}`, `{contract.price}`. Sending writes the `email_sent` entry, the row of `crm_renewals`, and one task of kind `renewal_invoice` for an admin, on the deal, due on the cancel deadline (today when that has passed); the task names the price. Sending again writes no second task.
- **«Kündigung erfassen»** (#129) is an action on the list «Verlängerungen», which then shows the day of the cancellation. It records the cancellation for the running term, completes the open `renewal_invoice` task, and writes one task of kind `downgrade` («Paket zurückstufen») for the deal's sales person, due on the end date. Nothing downgrades an Eintrag by itself.
- **The roll** (#129, G26): `app:crm:roll-contracts`, one `--quiet` step of `bin/cron-daily` after `crm-renewal-tasks`. A contract rolls when its end is today or earlier, its running term has no cancellation, its Eintrag still carries the deal's package, and no other deal names it in `renewed_from_id` (that one was renewed the old way, and the newer deal is the contract), and no won contract with a later end sits on the same Eintrag with the package the Eintrag carries, while its Location still has that Eintrag (#130, D-090: the venue bought again, and that deal is the contract): the term moves on by its length (new start = old end, new end = old end plus the length), as often as it takes for the end to be after today; package and the deal's price stay. Every other won deal with a past end is left alone. A cancelled contract is never rolled. A second run in the same night changes nothing.
- **«Verlängern» goes** (#129): `RenewDeal`, its handler, controller, route, dialog and keys. `crm_deals.renewed_from_id` and its values stay.

### S42. The screens sales works on (R-131 to R-138)

- **Deal page (#116).** The phases are a row of steps in one form; one click moves the deal. «Gewonnen» and «Verloren» are two buttons beside it; the reason for «Verloren» is asked in a dialog and shown nowhere else on the page. Each contact of the Location shows phone and e-mail as `tel:` and `mailto:` links.
- **Board (#128).** At 1280 × 800 px and wider the board has no sideways scroll, every open phase is in view, and «Gewonnen» and «Verloren» are in view as places to drop a card. A card leads with the Location's name, then package, value, the earliest open task of the deal with its due day or «Kein nächster Schritt», and the days in its phase; a due day or an expected close in the past is marked. Without an owner in the address the board shows the viewer's deals («Meine Deals»); a changed filter applies at once.
- **Timeline (#122).** One filter in place of the nine tabs; no quick-action icon that repeats a composer tab. After a saved contact (the three types of S37) the composer asks «Nächster Schritt?» with «Morgen», «In 3 Tagen», «Nächste Woche», a date of one's own and a way to skip; a choice writes a task for the viewer on the deal.
- **Words.** The Location's `stage` reads «Status» wherever a person reads it; «Phase» means the deal's phase only. Column, enum and route names stay.
- **Dashboard (#121).** For the viewer: their open tasks on deals that are due today or overdue; their open deals without an open task; their open deals that have been longest in their phase; and the number of deals they won this month. A number, never CHF, for every role.
- **Phone (#123).** At 390 px the menu is a drawer that opens from a button in the top bar, so a page starts with its content; wider screens look as they do today.

## Requirements

IDs point into `docs/scope-sales-flow.md`, which holds the wording.

| ID | Section of `docs/scope-sales-flow.md` | Requirement | Cycle |
|---|---|---|---|
| R-114 | The sale | Five phases; «Verhandlung» goes, its deals move | 115 |
| R-115 | The sale | Every phase can be set by hand, on the board and on the deal page | 115, 116, 120 |
| R-116 | The sale | A first contact of any kind moves «Neu» to «Kontaktiert»; no text assumes a call | 115 |
| R-117 | The sale | A deal is started in one dialog; generated name; «Zuständig» is the creator | 117 |
| R-118 | The sale | The price is typed, before VAT | 117 |
| R-119 | The sale | «Angebot senden»: template, preview, link; the earlier link stops working | 119 |
| R-120 | The sale | Public confirmation page, 180 days, a friendly page for every dead link | 119, 124 |
| R-121 | The sale | A confirmation wins the deal and tells sales in three ways | 118, 124 |
| R-122 | The sale | Winning by hand in one dialog; one task «Rechnung stellen»; the Eintrag is untouched | 120 |
| R-123 | The sale | A Mitarbeiter sees a deal's value and no sum, no invoice | 120, 121, 128 |
| R-124 | Administration: invoice and activation | The invoice form is prefilled from the deal and the confirmed address | 126 |
| R-125 | Administration: invoice and activation | The list «Gewonnen, noch nicht aktiviert» | 125 |
| R-126 | Administration: invoice and activation | «Paket aktivieren» with start and months | 125 |
| R-127 | Administration: invoice and activation | The term belongs to the activation; existing terms stay; no second invoice task | 125 |
| R-128 | Renewal | A term rolls on by its length unless cancelled; deadline 30 days before the end | 129 |
| R-129 | Renewal | The list «Verlängerungen» and «Hinweis senden» | 127 |
| R-130 | Renewal | The admin's task after the notice; «Kündigung erfassen»; «Verlängern» goes | 127, 129 |
| R-131 | The screens sales works on | A board that fits a 1280 px screen | 128 |
| R-132 | The screens sales works on | Cards that say what is next; «Meine Deals»; filters apply at once | 128 |
| R-133 | The screens sales works on | Phase bar on the deal page | 116 |
| R-134 | The screens sales works on | Contacts with phone and e-mail | 116 |
| R-135 | The screens sales works on | «Nächster Schritt?» after a logged contact | 122 |
| R-136 | The screens sales works on | A dashboard for the sales person's day | 121 |
| R-137 | The screens sales works on | One timeline filter, no doubled icons, warm texts, «Status» | 122 |
| R-138 | The screens sales works on | The menu as a drawer at 390 px | 123 |

## Reference material

- **Scope:** `docs/scope-sales-flow.md`. Product view today: `docs/product.md`.
- **What exists:** `CLAUDE.md` and `.claude/rules/module-<name>.md` (a module's file loads by itself when one of its files is read): `module-crm.md` for every cycle, `module-admin.md` for the shell, the kit and the extension points, `module-billing.md` for #126, `module-contributions.md` for how a public page behind a token is built (#119, #124). Operations and runbooks: `docs/operations.md`.
- **Outcome files of what this plan builds on:** `docs/outcomes/111-mitarbeiter-role.md` (who sees which figure), `113-invoices.md` (the invoice form and its prefill), `114-finance-overview.md`.
- **Design:** `docs/reference/admin/` (back office boards), the running styleguide page of the app.
- **Earlier plans:** `docs/rpi-cycles-v1.md`, `-v2.md`, `-v3.md`, by section only.

## W0 Phases, deal page, start of a deal, notifications

The gates (`make lint` in the lane, the whole suite in the CI of the cycle's pull request, local rule L-11) and the CI workflow exist and have the shape the harness reads (#58), and every shared dependency is installed: no cycle of this plan adds a package. The four cycles of W0 depend on nothing and touch different files.

### 115. `deal-phases`

- Read S13, S24, S37. Gates G25, G27, G30.
- **Research lists**, each with its file: every place that names a phase code, counts six phases or uses `probability` (`PillToneExtension`, `TimelineProps`, `CompanyStageSync`, `DealFiguresQuery`, the board's and the list's queries, the CSV export, both stories, the catalogue, the tests), and every text on a deal, board, composer or task screen that assumes a call.
- One migration with a `down()`: it prints `#115 pre: <phase> = <n>` for every phase, aborts on a phase code it does not know, moves the deals in `negotiation` to `offer`, deletes that row, sets the positions 1 to 5, and adds and fills `crm_deals.stage_entered_at` (S37). `docs/operations.md` gets the section "Deal phases (#115)" with the read-only count query and what each outcome means.
- `offer` reads «Angebot gesendet» everywhere; `deal.stage.negotiation` stays for old entries and is offered nowhere.
- `MoveDealStage` moves a deal from any phase to any other by hand, as S37 says, and `Deal` keeps `stage_entered_at`.
- The first contact (S37): saving an entry of the type `call`, `meeting` or `email_logged` on a deal in `new` moves it to `contacted` in the same transaction. A note moves nothing, and so does a contact on a deal in any other phase. The deal page shows the new phase without a reload by hand: the answer to a saved entry says whether the phase changed, and the island then reloads the page. That is the one change this cycle makes to the timeline's files; it edits no template of the deal page (#116 owns them).
- The texts that assume a call are reworded (R-116); the outcome file lists old and new.
- The demo data has no deal in `negotiation`.
- **Done when:** the migration test starts from deals in all six old phases and ends with five phases, every deal kept, the `negotiation` deals in `offer`, and `stage_entered_at` filled; `down()` brings the sixth row back; a test moves a deal from each phase to each other one; a logged call, meeting and e-mail each move a new deal to «Kontaktiert», a note does not, and a deal in «Angebot gesendet» stays; no screen offers «Verhandlung»; `make lint` is green.

### 116. `deal-page-phases`

- Read S12, S36, S37, S42.
- The phase bar (`deal/_phase_bar.html.twig`): one form whose steps are the open phases; a click posts `MoveDealStage` with `expected`; the present step carries `aria-current`; every step is reached by keyboard. «Gewonnen» and «Verloren» are two buttons beside the steps. On a won or lost deal the bar says so, and a click on a step moves the deal back (R-115).
- «Verloren» opens a `_modal` dialog that asks for the reason (required) in a warm, plain tone. The reason is shown nowhere else on the page; the timeline's entry keeps it. Until #120 lands, «Gewonnen» posts the move directly.
- The phase select, the field «Verlustgrund» and «Phase speichern» go, with `ChangeDealLostReason` and whatever else has no caller left.
- The contacts of the Location on the deal page: name, position, phone as a `tel:` link, e-mail as a `mailto:` link; a contact without one shows none.
- The page keeps `admin_record_panels('deal', id)` and the «Aktionen» dropdown as they are: later cycles bring panels of their own (hotspot table).
- UI checks of S11, as admin and as Mitarbeiter.
- **Done when:** an application test sets every open phase from the deal page with one POST each (DM-9), loses a deal only with a reason, and reopens a lost and a won deal; the page has no phase select and no «Verlustgrund» field; each contact's phone and e-mail are links; a stale `expected` shows the existing message; `make lint` is green.

### 117. `deal-start`

- Read S12, S13, S36, S37. Gate G24.
- One `_modal` dialog «Deal starten» with Location, package (Standard or Premium) and price (`ChfTextType`, before VAT). On a Location's page the Location is fixed. On «Deals» (the header of board and list) the Location is a search: the kit's combobox over `admin_api_crm_companies`, limited to Locations with an Eintrag through a query flag of that address: the invoice form uses the same address and keeps every Location.
- `CreateDeal`: the generated name (`{Paket} {Jahr}`, the year as text), the creating user as «Zuständig», the Location's Eintrag, the phase `new`. The name stays editable by the inline edit.
- A Location without an Eintrag has no button; one line says that a deal needs an Eintrag. The handler refuses it as well.
- A refused form reopens the dialog with its errors. After a save the browser is on the new deal's page.
- The second page goes: `deal/new.html.twig`, `pick_company.html.twig` and their routes; the old address of the form redirects to the board.
- The contract dates are no field of the dialog (S39 takes them off the deal in #125; the inline edit keeps them until then).
- UI checks of S11, as Mitarbeiter.
- **Done when:** an application test as Mitarbeiter starts a deal from a Location and one from «Deals» with one POST each and finds the name «Premium <year>», themselves as «Zuständig» and the phase «Neu» (DM-1, first half); a Location without an Eintrag is refused; the old form address answers with a redirect; no template or route of the two-page flow is left; `make lint` is green.

### 118. `admin-notifications`

- Read S12, S40. This cycle touches `Admin` only and owns the shell in this wave.
- **Research:** how the top bar and its scripts are built, which script every back-office page loads, what `AdminAssetBudgetTest` leaves free, and how a JSON address of `Admin` is protected (CSRF `admin_api`).
- `admin_notifications` (migration with `down()`), the entity, `NotifyUser` with its handler, a read model, and three JSON addresses: the viewer's unread notifications, mark one read, mark all read. A user reads and marks only their own.
- The bell in the top bar with its count, the list in the kit's dropdown, the small script, an entry on the styleguide page. No statement is added to any page's own request (S40).
- The seed writes two unread notifications for the dev admin, so the place can be seen.
- Not here: anything that writes a notification for a real event (#124 is the first caller), e-mail, polling while a page is open.
- UI checks of S11; the bell must be reachable at 390 px.
- **Done when:** a test notifies user A and finds the notification in A's list and not in B's; marking one read and «Alle gelesen» work and leave B's alone; another user's notification id answers 404; no pinned statement count in the suite changed; `AdminAssetBudgetTest`, `make admin-lint` and `make admin-test` are green; the bell works with the keyboard alone; `make lint` is green.

## W1 Offer, win, and the first screens

### 119. `offer-email`

- Read S5, S10, S11, S22, S36, S37, S38. Gates G23, G29. Outcome file of #115.
- **Research:** how `SendCrmEmail`, `MergeFields`, the draft address and the templates screen work and where a failed mail is decided; how `Contributions` built its session-free pages behind a token (controller, headers, limiter, the 404 page, `ReservedPaths`); which contact line the public site already has for "how to reach us".
- Migration: `crm_deal_offers` with the `confirmation` column, `crm_email_templates.code` and the row `offer` with a German text that uses all four tokens. `Crm\ValueObject\OfferConfirmationField` with the six cases of S38 (#124 builds the form from it, #126 reads it).
- «Angebot senden»: the panel «Angebot» on the deal page with the form of S38. `SendDealOffer` replaces the open offer, makes the new one, sends through `SendCrmEmail`, which this cycle opens to a deal (S38), and moves a deal in `new` or `contacted` to `offer`. What is missing is said by name; a lost deal is refused.
- The panel shows when the offer went, to whom and from whom, until when the link works, and its state (offen, ersetzt, abgelaufen, bestätigt); «Erneut senden» is the same form.
- A template with a code cannot be deleted, and its help lists its tokens.
- The public page of S38 for a valid offer, with a line that says to answer the e-mail to accept (until #124 adds the button), and the friendly 404 page for every other case. Headers of S10, the limiter `offer_view`, `angebot` in `ReservedPaths`, no cookie, no session, in no sitemap.
- Size L: the plan marks a handoff point (suggested: after table, command, form and panel; then the public page).
- UI checks of S11 for the panel (as Mitarbeiter) and for the public page.
- **Done when:** on the lane's stack «Angebot senden» puts a mail with package, price, term and link into Mailpit and the deal is in «Angebot gesendet» (DM-2); the link opens without a login and shows venue, package, price and term, with no `Set-Cookie` and with the two headers; a second send makes the first link answer the friendly page, and so do an offer past 180 days, a lost deal, a deleted deal and an unknown token; a deal without a package, a price or a contact with an address is refused with its reason, and so is a lost deal; the mail is an `email_sent` entry on the deal and on its Location; a mail that fails leaves no open offer and the phase as it was; `make lint` is green.

### 120. `deal-win`

- Read S33, S36, S37, S39. Outcome files of #115 and #116.
- Migration: `crm_tasks.kind` with its CHECK and the partial unique indexes of S39; `Task` knows its kind.
- `WinDeal` and its handler (S39), under the locks the deal handlers take, with the no-op rule. From now on `MoveDealStage` refuses the target `won` with a domain exception, so nothing is won without package and price.
- The board: a drop on «Gewonnen», and the card's step to the next phase when that is `won`, opens the win dialog with package and price prefilled; cancelling puts the card back. The question whether to apply the package goes from the board with its props; the board never changes an Eintrag.
- The deal page: the «Gewonnen» button of the phase bar opens a `_modal` with the same fields and keys. «Paket anwenden» under «Aktionen» is left alone (#125 replaces it).
- The task «Rechnung stellen»: kind `invoice`, on the deal, for an admin, due today; one per deal ever.
- Leaving `won` by hand stays possible (S37) and leaves the task.
- A test as Mitarbeiter: the dialog shows this deal's price, and no screen of this cycle shows a sum (R-123).
- UI checks of S11 for both dialogs.
- **Done when:** a deal is won from the board (island test and JSON test) and from the deal page (application test) with one dialog each, and each time an admin has one task «Rechnung stellen» on the deal, due today, while the Eintrag's package is unchanged (DM-4); winning the same deal again writes no second task; `MoveDealStage` to `won` is refused; the board asks nothing about applying a package; `make admin-test` and `make lint` are green.

### 121. `sales-dashboard`

- Read S12, S33, S36, S37, S42. Outcome file of #115.
- **Research:** how a `DashboardWidget` is built and ordered, what the dashboard's pinned statement count is, and which existing queries already read a viewer's tasks and deals.
- The four figures of S42 as widgets between «Neue Anfragen» and «Meine Aufgaben», each for the viewer only: tasks on deals due today or overdue (with the deal and its Location), open deals without an open task, the five open deals longest in their phase with the days, and the number of deals won this month (Zurich). Each row links to its deal.
- At most three more statements on the dashboard; the pin is raised by what is added.
- An empty widget speaks in the tone of R-137 (nothing to do is good news).
- The existing widgets stay as they are.
- UI checks of S11, as Mitarbeiter and as admin.
- **Done when:** with seeded deals and tasks each figure equals a hand count in a test, for two different users; no CHF amount is on the dashboard for a Mitarbeiter; the dashboard's statement pin is the old one plus what the outcome file names; `make lint` is green.

### 122. `deal-timeline`

- Read S12, S36, S37, S42. Outcome files of #115 and #116. This cycle owns the timeline's files.
- One filter in place of the nine tabs (a select or a menu of the kit, «Alle Aktivitäten» first); what it sends to `TimelineApi` stays.
- The quick-action icons that repeat a composer tab go from the deal's and the Location's page; an icon that does something else stays.
- «Nächster Schritt?» after a saved contact on a deal (S42): a choice writes a task through the existing task address, for the viewer, on the deal, due on the chosen day (Zurich), with a title from the catalogue that names the Location; the island then reloads the page, as #115 does after a changed phase, so the task card shows it (no edit to the deal page or to `task/*`); skipping writes nothing.
- Warm, plain texts: research lists every empty state and dialog of the deal, Location and task screens with its key; the cycle rewords them (the lost dialogs and «Noch keine Aktivitäten» among them) and prints old and new in the outcome file.
- «Status» for the Location's `stage` wherever a person reads it (property label, list column, filter, CSV header, timeline sentence). No code name changes.
- UI checks of S11; `make admin-test` for the island.
- **Done when:** the timeline has one filter control and filters as before; a Vitest case saves a call and creates the task for «Morgen», and another skips; no quick-action icon repeats a composer tab; no screen says «Phase» for a Location; `CrmTranslationKeysTest` and the pin tests of the timeline are green; `make lint` is green.

### 123. `admin-drawer`

- Read S11, S12, S42. Outcome file of #118. This cycle owns the shell in this wave.
- **Research:** how the sidebar is laid out today and at which width it stacks above the page.
- Below that width the sidebar is a drawer: closed when a page loads, opened by a menu button in the top bar, closed by the button, by Escape, by a click beside it and by choosing an entry. Focus moves into it and back; the button carries `aria-expanded`. Without its script the menu is still reachable.
- The bell of #118 and the search stay reachable at 390 px.
- Wider screens are unchanged.
- **Done when:** at 390 px a back-office page starts with its breadcrumb and title, and the menu opens and closes with the keyboard alone; at 1280 px and 1440 px the shell's markup and look are as before; Lighthouse Accessibility ≥ 95 on one page at the phone size (`ADMIN=1`); `AdminAssetBudgetTest` and `make lint` are green.

## W2 Confirmation, activation, invoice; then renewal notice and board

### 124. `offer-confirmation`

- Read S10, S11, S22, S36, S38, S39, S40. Gate G23. Outcome files of #118, #119 and #120.
- The form on `/angebot/{token}`, built by walking `OfferConfirmationField`, with one button to confirm; the rules of S22 with the limiter `offer_confirm`; the line that links to `/datenschutz` and one sentence added there.
- `ConfirmDealOffer` as S38 says: answers stored (trimmed, `CleanText`, each case's longest length), the deal won through `WinDeal`, the entry `offer_confirmed`, the task and the notification of S40 in the same commit, then the mail to the sales person.
- The new entry type by the recipe of `module-crm.md` ("A new entry type"): the row at position 9, the extension class, one line in `types.js`, the keys, the pin tests.
- After confirming, the page thanks the venue and says what happens next (the invoice comes by e-mail, we put the package live and write when it is); every later visit shows that the offer is confirmed.
- The panel «Angebot» on the deal shows the time of the confirmation and the answers, walked from the same list.
- The cases of S38: a second POST, a deal already won by hand, a lost deal.
- Size L: the plan marks a handoff point (suggested: after the command with its effects; then the page and the panel).
- UI checks of S11 for the public page, without JS as well.
- **Done when:** on the lane's stack the link takes an invoice address and a remark and confirms; the deal is «Gewonnen», the answers are on its panel and in its timeline, the sales person has a task due today, an unread notification and a mail in Mailpit that names the Location and links to the deal, an admin has «Rechnung stellen», and the Eintrag's package is unchanged (DM-3); confirming with every field empty works; a second POST changes nothing; a test adds a seventh case to the list in a test double and finds it in form, stored JSON and panel with no other change; the response sets no cookie; `make lint` is green.

### 125. `deal-activation`

- Read S19, S33, S36, S39. Outcome files of #116, #117 and #120.
- **Research:** everything that reads or writes the two contract columns today (`DealProperty`, the inline edit, `ChangeDealProperty`, the renewal task's follow-up, `RenewalsQuery`, the list, the CSV, the figures), and the path of `ApplyDealPackage` with its event.
- `ActivateDealPackage` (S39) in place of `ApplyDealPackage`, with its controller, route and tests: start, months, the end shown before saving. «Paket anwenden» goes from «Aktionen» with its dialog, props and keys.
- `ChangeContractTerm`: «Laufzeit ändern» with start and end, for every back-office user. The contract cases leave `DealProperty` and the inline edit; the follow-up of a changed end moves to the two writers.
- The panel «Aktivierung» on a won deal: «Gewonnen, noch nicht aktiviert» with «Paket aktivieren», or the package on the Eintrag with the term and «Laufzeit ändern».
- The list «Gewonnen, noch nicht aktiviert»: a page for every back-office user with «Paket aktivieren» on each row and one link in the deals header. It holds the deals that wait by the rule of S39, so a deal with a term is never on it.
- Tests for R-127: activating writes no task «Rechnung stellen»; the CMS card «Paket» still writes its own; a deal that holds a start and an end before this cycle holds the same after it; a won deal with a term whose Eintrag has another package is not on the list.
- `docs/operations.md` gets the section "Activation (#125)" with two read-only counts and what each outcome means: won deals with a term whose Eintrag has another package (they are off the list; the CMS card «Paket» sets theirs), and won deals that wait for activation without a task of kind `invoice` (won before #120: the admin invoices them from the deal).
- Size L: the plan marks a handoff point (suggested: after the two commands; then panel and list). UI checks of S11, as Mitarbeiter and as admin.
- **Done when:** on the lane's stack «Paket aktivieren» with 13 months sets the package on the Eintrag and an end 13 months after the start (DM-6), from the deal and from the list; the deal then leaves the list; a Mitarbeiter can do it; winning alone still changes no Eintrag; the term can be corrected and cannot be typed by the inline edit; no class, route or key of `ApplyDealPackage` is left; `make lint` is green.

### 126. `invoice-prefill`

- Read S33, S35, S36, S38, S39. Outcome files of #119 and #120, and `docs/outcomes/113-invoices.md`. Starts at Plan: the files are known (`Crm\Extension\InvoiceCustomerDirectory`, `InvoicePrefillQuery`, the task partials).
- The prefill of S39: per field the confirmed address where the venue filled it, else the Location's as today; package and price from the deal as today.
- A task of kind `invoice` shows an admin the link «Rechnung erstellen» to the prefilled form of its deal; a Mitarbeiter sees the task without it, and the form's address stays 403 for them.
- `Billing` changes only if the prefill cannot pass a field through today's interface; it still names nothing of `Crm`.
- The test uses a confirmed offer made by a factory, so this cycle does not wait for #124.
- **Done when:** for a deal with a confirmed offer the admin's invoice form holds the deal's package and price and the address from the confirmation (DM-5); a field the venue left empty holds the Location's value; a deal without a confirmed offer is prefilled as before; the link is on the task for an admin and not for a Mitarbeiter; the statement pins of the deal page are unchanged; `make lint` is green.

### 127. `renewal-notice`

- Read S33, S36, S38, S39, S41. Gates G28, G29. Outcome files of #117, #119 and #120 (the task's `kind`).
- Migration: `crm_renewals` and the row `renewal_notice` of `crm_email_templates`, with a German text that uses its four tokens.
- The page «Verlängerungen» of S41 with one link in the deals header; the widget links to it.
- «Hinweis senden» on a contract: the form of S41, built the way #119 built «Angebot senden» (read its outcome file and reuse what it made, no second way to send a templated mail). `SendRenewalNotice` writes the mail's entry, the row and the admin's task.
- The list shows the day the notice went and to whom.
- Nothing here runs at night, and nothing is sent without the button. Until #129 lands a cancellation is a note on the deal (S36).
- UI checks of S11, as Mitarbeiter.
- **Done when:** on the lane's stack «Hinweis senden» on a contract that ends within 60 days puts the notice with end date, cancel deadline, next term and price into Mailpit, the list shows the day, and an admin has one task «Rechnung für Verlängerung» due on the cancel deadline (DM-7, first half); a changed price is the one in the mail and on the task; sending again writes no second task; a contract that ends later is not on the list; `make lint` is green.

### 128. `deal-board`

- Read S33, S36, S37, S42. Outcome files of #115, #117 and #120. This cycle owns the board in this wave.
- **Research:** the board's measures today (column width, the board area at 1280, 1440 and 1728 px), what `DealBoardQuery` reads per card, and the pinned statement count of the board.
- The layout of S42; the cycle chooses how (for example narrow columns for «Gewonnen» and «Verloren») inside the kit. The hint on how to move a card goes, or stands above the columns.
- The card of S42. The next task and the days in the phase come with the cards' statement or with one more; the pin says which.
- «Meine Deals» as the board's start, and filters that apply when they change, without a button. The list view keeps its filters.
- The win dialog of #120 and the lost dialog still open on a drop; a card can still be moved with the keyboard.
- A Mitarbeiter still gets no sum in a column's head.
- UI checks of S11 at 1280, 1440 and 1728 px.
- **Done when:** at 1280 × 800 px the board has no sideways scroll and all five phases are in view, and a card is dragged to «Gewonnen» without scrolling (DM-8; a browser check, or the measured widths in a test with the reason in the outcome file); a card shows Location, package, value, next task or «Kein nächster Schritt» and the days in its phase, and marks a past due day; the board opens on the viewer's deals; changing a filter reloads without a button; `make admin-test` and `make lint` are green.

## W3 Renewal

### 129. `renewal-roll`

- Read S36, S39, S41. Gate G26. Outcome files of #125 and #127.
- **Research:** how the nightly renewal task is written and kept unique (`uk_crm_tasks_renewal` survives completion, so today a deal gets one renewal task ever), and what that means once a term rolls on; how a step enters `bin/cron-daily` and its tests.
- «Kündigung erfassen» on the list «Verlängerungen», which then shows the day of the cancellation: `RecordContractCancellation` as S41 says. No panel on the deal.
- `app:crm:roll-contracts` and its command per contract (S41), through the term's writer of #125; the step in `bin/cron-daily`, with ShellCheck and `make deploy-test`.
- A rolled contract gets its renewal task again for the new end: the cycle changes the uniqueness of the renewal task as research finds simplest (a migration on `crm_tasks`).
- «Verlängern» goes (S41).
- `docs/operations.md` § Cron names the new step and gets a read-only count with what each outcome means: the contracts the first night will roll by the rule of S41, and the won deals with a past end it leaves alone (another package on the Eintrag, or renewed by a later deal). The CTO reads the count before the deploy and puts it into `STATE.md`.
- Size L: the plan marks a handoff point (suggested: after the cancellation and the list; then the roll, the cron step and the removal of «Verlängern»).
- UI checks of S11 for the list.
- **Done when:** «Kündigung erfassen» closes the admin's task and writes «Paket zurückstufen» for the end date (DM-7, second half); the job rolls a contract of 12 and one of 13 months by their length on their end date, leaves a cancelled one, one that ends tomorrow, one whose Eintrag has another package and one that a later deal renewed alone, brings a contract that ended two lengths ago to an end after today in one run, and changes nothing on a second run; a rolled contract appears on «Verlängerungen» again when its new end comes near and gets a new renewal task; no class, route or key of `RenewDeal` is left; `make lint` and the `ops-lint` checks are green.

## W4 Acceptance

### 130. `acceptance`

- Depends on every other cycle and is alone in its wave.
- Walks the flows A to F of `docs/scope-sales-flow.md` and the nine lines of its "Done means" in the running application with the seeded data, as a Mitarbeiter, as an admin and as the venue. Each one passes, is fixed here, or is listed in the report.
- Compares the cycles with each other: logic that two lanes each built (the two forms that send a templated mail, the two dialogs for «Gewonnen», the writers of the term, the lists under «Deals»), different names for the same thing, code that no requirement asks for, and leftovers of what this plan removed (`negotiation`, the two-page deal form, `ApplyDealPackage`, `RenewDeal`, the phase select). It fixes what is small and lists the rest in the report as "not scheduled"; the CTO decides whether one becomes a cycle.
- Checks the two rules of S36 across the whole flow: no handler of sales dispatches a command of administration or the other way round, and a Mitarbeiter finds no sum, invoice or invoice status on any screen of this plan.
- Checks S31: nothing of the list was built.
- Moves the present `docs/release-report.md` unchanged to `docs/release-report-v3.md` and writes a new one: each requirement R-114 to R-138 with its state, what is pending for a human (G23 to G30, the count query of #115, the texts of G29, the deploy), what is not scheduled.
- A cycle that the CTO adds after this one has a bullet in its section: bring the release report up to date.
- **Done when:** every flow and every "Done means" line passes or is in the report; the gates are green; the report exists.

## W5 Venues that sign up themselves

### 131. `self-signup`

- **The owner's words (2027-01-02):** «we will also send a newsletter to venues that don't yet exist on hochzeitslocation.ch and they'll be asked to create the venue on our platform themselves. that's why we also need to track these. they sign up, choose a package with the price, they create their venue and we wanna send them an invoice. we currently don't handle these, you cannot track them accordingly.»
- **Changes S31:** a registration may now create a deal (D-093). The other lines of S31 stay: no newsletter sending from the back office, no newsletter list, no online payment.
- **Wanted:** a venue follows the link of the newsletter, creates an account, chooses Standard or Premium and sees its price, and enters its Location. The back office sees each of them from the sign-up on: who came, how far they are (account, package, Location entered, submitted, online), and who stopped. The chosen package and price are on a deal, and an admin gets the task «Rechnung stellen» with the form prefilled, as after any other win.
- **Research first, no code:** what exists (`/konto` sign-up, the entry flow `/konto/eintragen`, the review of new locations, the price page and «Paketanfrage», the link «Location eintragen», activation #125, invoice #126, `CreateDeal` and its rule that a Location needs an Eintrag) and what is missing; where the visitor leaves today; how a newsletter link can be told apart without personal data and without a new tool; where the back office shows these sign-ups with the least new screen; when the deal starts, when it is won, when the invoice task is written; what happens to an existing CRM company of the same venue.
- **Research also lists the questions only the owner can answer**, at most five, each with a default. Known: the prices (`docs/product.md` question 5), and whether the invoice goes out at the choice, at the submission or when the Eintrag is online.
- **Answered (D-094, D-095), planned 2027-01-02:** for self sign-ups this cycle also changes S31 (fixed prices: 250 / 650, half in the first year when first submitted up to 30 June 2027), S35 (the code writes the draft invoice), S36 (who a deal without «Zuständig» belongs to: everybody) and S39 (a task may have no person, «Alle»). S33 stays: only admins open, transfer and send an invoice.

## Out of scope / proposals (not scheduled)

What the scope document excludes is in S31, where teammates read it. Ideas noted for later:

- A price per package as a setting that prefills the deal dialog (Q-2).
- More fields on the confirmation page, once the owner names them (G23): one case each in `OfferConfirmationField`.
- Ticking off «Rechnung stellen» when the invoice of its deal is saved.
- A length on the offer, for customers who get another term than 12 months.
- Notifications for other events (a new inquiry, a task that was assigned).
- Carried over, waiting for the owner: the branch `google-rating-drop`; the security batch of the audit of 2026-11-04; the Bridebook crawler, parked. Earlier proposals: the last sections of `docs/rpi-cycles-v1.md`, `-v2.md` and `-v3.md`.
