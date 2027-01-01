# Hochzeitslocation

Swiss wedding-venue listing site: a home page, one listing page with filters, one detail page per venue, and a Merkliste without login. It is modelled on eventlokale.ch's wedding search. Scope, settled decisions, requirements and the cycle order live in `docs/rpi-cycles.md`; read it before starting a cycle. The current product view (what it does today, open product questions, roadmap) is `docs/product.md`, kept by the product owner.

## Tech Stack

- Symfony 7.4 (LTS) on PHP 8.5, served by php-fpm behind nginx
- PostgreSQL 18 with `pg_trgm`, `unaccent`, `cube` and `earthdistance` (Neon in prod, same major locally and in CI)
- Doctrine ORM 3 / DBAL 4, hand-written SQL migrations
- Symfony Messenger with one synchronous `command.bus`
- Twig, Forms, AssetMapper; no Node, no JS framework (S1, S3)
- Docker Compose for everything local: `php`, `nginx`, `database`, `mailpit`

## Commands

Never run `composer` or `bin/console` on the host. The host has a different PHP version; every target below runs inside the `php` container.

| Command | What it does |
|---|---|
| `make init` | First run: build image, `composer install`, create + migrate DB, start the stack |
| `make up` / `make down` / `make logs` | Start, stop, follow logs |
| `make sh` | Shell in the php container |
| `make sf c="debug:router"` | Any console command |
| `make vendor` | `composer install` |
| `make db-migrate` / `make db-fresh` | Run migrations / drop, recreate and migrate |
| `make seed` | Load the demo data (Foundry story `main`) into the dev database |
| `make test` | Prepare the test databases, build Sass and the islands, run PHPUnit in 8 parallel processes (`PROCESSES=n` changes that), then Vitest |
| `make test-parallel ARGS="tests/Application/Cms"` | The same without Vitest, for a part of the suite: one path, or `--filter` |
| `make test-short` | Run PHPUnit in parallel, stop at the first failure |
| `make cs-fix` / `make cs-check` | Fix / check coding standards |
| `make phpstan` | PHPStan level 8 + architecture rules |
| `make lint` | `cs-check` + `phpstan` + `lint-translations` + `admin-lint` (the CI gate) |
| `make admin-install` | `npm ci` for `admin-ui/` (in the `node` tools service) |
| `make admin-build` / `make admin-watch` | Build the Vue islands into `public/admin-build/` / rebuild on change. Every `/admin` page reads the Vite manifest, so a fresh worktree or a checkout after a pull needs it (with `make admin-install`); `make init` does it |
| `make admin-test` / `make admin-lint` | Vitest / ESLint on `admin-ui/` |
| `make lighthouse URL=/path ADMIN=1` / `make validate-html URL=/path ADMIN=1` | The same tools logged in as the dev admin (dev only) |
| `make lighthouse URL=/konto PORTAL=1` / `make validate-html URL=/konto PORTAL=1` | The same tools logged in as the dev manager (dev only, after `make seed`) |
| `make perf-check` | Byte budgets of S11 through `phpunit --group budget` (CSS, JS, HTML, fonts, admin); needs no perf stack; part of `make test` and of CI |
| `make perf-up` / `make perf-seed [TIMES=10]` / `make perf-run MODE=uncached\|all` / `make perf-lighthouse URL=/path` / `make perf-down` | Prod-mode perf stack on :8096: start and prepare it (rerun after a code change), copy the lane's seeded database (`TIMES=10` for k6, ×1 for Lighthouse), k6 into `var/perf/`, Lighthouse 3×, stop and delete its volumes. Method and figures: `docs/performance-baseline.md` |
| `make release-check` | Build the release tarball and boot it with `APP_ENV=prod` (CI job `release`) |
| `make deploy-test` | Run the deploy, cron and import scripts against a throwaway tree, and `public/.htaccess` against Apache |
| `make workflow-lint` | actionlint on `.github/workflows` |

App: http://localhost:8080 (`/health` returns `{"status":"ok"}`). Mail UI: http://localhost:8025.

## Testing

| Suite | Folder | Base class | Use for |
|---|---|---|---|
| Unit | `tests/Unit` | `PHPUnit\Framework\TestCase` | Pure PHP, no container |
| Integration | `tests/Integration` | `KernelTestCase` | Services, repositories, real Postgres |
| Application | `tests/Application` | `WebTestCase` | HTTP in, HTML/JSON out |
| Architecture | `tests/Architecture/*ProbeTest.php` | `PHPUnit\Framework\TestCase` | Proves the phpat rules fire |

- Test classes are `final`; methods are `test_snake_case` (enforced by PHP-CS-Fixer).
- **The gate is the CI of the pull request**, which runs the whole suite in 8 parallel jobs. Locally, run only the tests your change touches; nobody runs the whole suite locally before a push.
- A few classes: `make db-test` once, then `docker compose exec -e XDEBUG_MODE=off php vendor/bin/phpunit <files>`. More: `make test-parallel ARGS="…"`.
- Each process of the parallel suite has its own database `app_test<n>`, copied from `app_test` at every run, and its own directory `/tmp/app-tests<n>` with cache, share, media and content (`tests/bootstrap.php`). A test that needs a file or folder takes the path from the container's parameters or adds a `uniqid()`, never a fixed path under `var/`.
- PHPUnit fails on deprecations, notices and warnings coming from `src/`.
- Factories use Foundry (`zenstruck/foundry`).
- The phpat rule classes in `tests/Architecture/` run inside `make phpstan`, not PHPUnit.
- Never start two test runs in one lane: both would use the same databases and empty the same directories.

## Architecture

Module-first modular monolith: `src/<Module>/<Layer>/`, namespace `App\<Module>\<Layer>`.

- Modules: `Geo`, `Media`, `Venues`, `Search`, `Favorites`, `Inquiries`, `Seo`, `Stats`, the back office's `Admin`, `Cms`, `Crm`, the location managers' `Portal`, `Contributions` (invitations to people from the trade), `Billing` (invoices through an external system), plus `Shared` for building blocks.
- Layers inside a module: `Controller`, `Command` (command DTOs), `CommandHandler`, `Entity`, `Repository`, `ReadModel` (DBAL queries returning `final readonly` view objects), `ValueObject`, `Exception`, `Form`, `Console` (console commands), `Twig` (Twig filters and functions), `Mailer` (a module's emails), `EventListener`, `Event` (a module's published events), `Extension` (back-office extension points and their implementations), `Security` (security user, provider, authenticators), `Messenger` (bus middleware), `Port` (interface to an external system), `Adapter` (its implementations, one folder per system).
- Allowed module dependencies (everything may use `Shared`; `Shared` uses no module):

  | Module | May depend on |
  |---|---|
  | Geo | — |
  | Media | — |
  | Venues | Geo, Media |
  | Search | Venues, Geo, Media |
  | Favorites | Search, Venues |
  | Inquiries | Venues |
  | Seo | Search, Venues, Geo |
  | Stats | Venues, Inquiries |
  | Admin | — |
  | Cms | Admin, Venues, Geo, Media, Stats |
  | Crm | Admin, Venues, Geo, Inquiries, Portal, Billing |
  | Portal | Admin, Cms, Venues, Geo, Media, Stats |
  | Contributions | Admin, Cms, Venues, Media |
  | Billing | Admin |

  No public module depends on `Admin`, `Cms`, `Crm`, `Portal`, `Contributions` or `Billing`.

- Reads: public pages go controller → `ReadModel` (DBAL, `final readonly` view objects), never entities. Writes: controller or console command → command → `command.bus` → handler. There is no query bus.
- phpat enforces layers, modifiers and module boundaries during `make phpstan` (rules in `tests/Architecture/`). Details: `.claude/rules/php-architecture.md`, `.claude/rules/cqrs.md`, `.claude/rules/read-model.md`.

## Validation strategy

Three layers, each catching what the previous one cannot:

1. **Forms** validate input shape (Symfony Form + Validator on a form data class).
2. **Handlers** enforce business rules and throw `DomainException` subclasses.
3. **Database constraints** guarantee uniqueness and integrity under concurrency.

Details: `.claude/rules/validation.md`.

## Building blocks (`src/Shared`)

- `Uid\EntityId::generate()`: the only way to create an entity ID (UUID v7 string).
- `Doctrine\Type\FlexibleDateTimeTzImmutableType`: replaces `datetimetz_immutable` so Postgres values with microseconds hydrate.
- `Exception\DomainException`: abstract base for business errors.
- `Messenger\CommandHandlerInterface`: marker that registers a handler on `command.bus`.
- `Controller\HealthController`: `GET /health`, checks the database.
- `/` is `Search\Controller\HomeController` (`home`), see `### Search`.
- `Mailer\EmailHtmlToTextConverter`: derives every mail's text part (`twig.mailer.html_to_text_converter`). `templates/emails/layout.html.twig` + `_blocks.html.twig` (macros `greeting`, `p`, `button`, `note`, `rule`, `facts`, `quote`, `rich`): the inline-styled mail layout, free of module wording, class prefix `hl-`. Built in #14, reused by #30.
- `Validator\CleanText` (#24): refuses a NUL and invalid UTF-8 (PDO truncates at a NUL, Postgres answers SQLSTATE 22021) without naming the value, because the `+intl-icu` formatter throws on invalid UTF-8 in a message parameter. `Admin\Form\AdminTextConstraintExtension` adds it to every back-office text field; a JSON DTO puts `#[CleanText]` on its string properties.

Languages, catalogues and routes: `.claude/rules/i18n.md`.

## Modules

Each module's notes live in `.claude/rules/module-<name>.md`, which load by themselves when a matching file is read. Read one by hand when the work crosses into it. Elsewhere in the repo, `CLAUDE.md` `### <Module>` and `see ### <Module>` mean that file. These files hold current rules only, because they cost tokens in every session: a cycle edits its module's file in place, corrects what it made false, and adds only what a developer would otherwise get wrong. What was built and why goes into the cycle's outcome file. For Venues, Search, Cms, Portal and Shared, the build history up to 2026-12-25 (every "Built in #n") is in `docs/reference/module-history/<name>.md`: grep it, never read it whole.

| Module | Notes | Holds | Also read it for |
|---|---|---|---|
| Shared | `.claude/rules/module-shared.md` | EntityId, translation, design system, security headers, content blocks, HTTP cache, deploy, cron, production settings | any new public route, cache header or nightly job |
| Geo | `.claude/rules/module-geo.md` | Cantons, towns, place lookup, distances, canton map |  |
| Media | `.claude/rules/module-media.md` | Image variants, `<picture>`, regeneration |  |
| Venues | `.claude/rules/module-venues.md` | Venue aggregate, detail page, imports, CMS write side | any venue write from Cms or Crm |
| Search | `.claude/rules/module-search.md` | `SearchCriteria`, home page, listing, filters, landing pages, similar venues | a change to `search/_card` |
| Favorites | `.claude/rules/module-favorites.md` | Merkliste cookie, toggle, sync, page |  |
| Inquiries | `.claude/rules/module-inquiries.md` | Inquiry form, mails, retention, events |  |
| Seo | `.claude/rules/module-seo.md` | Meta, JSON-LD, sitemap, robots, error pages | any page's `title`, `meta` or `canonical` block |
| Stats | `.claude/rules/module-stats.md` | Beacon, day-file spool, ingest and rollup, statistics read models | any `data-stats-*` attribute or `stats_page` block |
| Admin | `.claude/rules/module-admin.md` | Staff login, shell, extension points, audit, UI kit, Vue islands | any back-office work, Cms and Crm included |
| Cms | `.claude/rules/module-cms.md` | Back-office screens for venues, media, text blocks; the `landing_pages` table and `SaveLandingPage` |  |
| Crm | `.claude/rules/module-crm.md` | Companies, contacts, deals, tasks, activities |  |
| Portal | `.claude/rules/module-portal.md` | Manager accounts, `/konto` firewall and session cookie, signed links, venue access, staff account list | any `/konto` route or `security.yaml` edit |
| Contributions | `.claude/rules/module-contributions.md` | Invitations, their links, mails and back-office screens | any `/einladung` route |
| Billing | `.claude/rules/module-billing.md` | Invoices («Rechnungen»), their transfer, the port with the Bexio and the in-memory adapter, the Bexio settings, `app:billing:check`, `app:billing:refresh-invoices`, `app:billing:keep-connection` | any figure or page that reads invoices |

## Exception conventions

- Every business error is a `final` class in `<Module>\Exception` extending `App\Shared\Exception\DomainException`.
- Create them through named constructors (`VenueNotFound::forSlug($slug)`), not `new` with a message at the call site.
- Infrastructure errors (DB down, HTTP failures) are not domain exceptions; let them bubble.

## Database & migrations

Hand-written SQL migrations only; never `doctrine:migrations:diff`. Every migration has a `down()`. Name each migration `VersionYYYYMMDDHHMMSS` from the wall clock at the moment it is written; the Schema ownership column of the overview in `docs/rpi-cycles.md` decides which cycle may alter a table. Naming, types and entity mapping rules: `.claude/rules/database.md`.

## Local ports and parallel lanes

Host ports default to 8080 (nginx), 5432 (Postgres) and 8025 (Mailpit), the main checkout's. Each harness lane (`harness lane open <slug>`, worktree `.claude/worktrees/<slug>`) is its own Compose project, named after the worktree directory, so it has its own containers, volume and `app_test`. Its `.lane.env` holds `HARNESS_LANE` (A–D) and `HARNESS_PORT` (8001–8004). Before `make init` or `make up` in a lane, export the lane's ports:

| Lane | `NGINX_HOST_PORT` | `DB_HOST_PORT` | `MAILPIT_HOST_PORT` |
|---|---|---|---|
| A | 8001 | 5433 | 8026 |
| B | 8002 | 5434 | 8027 |
| C | 8003 | 5435 | 8028 |
| D | 8004 | 5436 | 8029 |

`harness lane open` runs the host's `composer install` unless it gets `--no-install`. Here Composer runs only in the `php` container, so always open lanes with `--no-install` and run `make init` in the lane.

## CI

`.github/workflows/ci.yaml` starts the same Compose `php` + `database` services (with `compose.ci.yaml`: cached PHP image, database in memory). The job `lint` runs `make lint` and `make admin-test`; the PHPUnit suite is split by file over the parallel jobs `tests n/8` (`make test-shard SHARD=n/8`), each with four ParaTest processes, so a test must not depend on another test file having run. `make lint` passing locally means CI lint passes. Pre-commit (`.pre-commit-config.yaml`) runs `make cs-fix` and `make phpstan`; activate with `brew install pre-commit && pre-commit install`.

## Order of work

`make cs-fix` → `make lint` → the tests your change touches → pull request; its CI decides. Every UI cycle also runs the checks in S11 of `docs/rpi-cycles.md`. See `.claude/rules/code-quality.md`.

<!-- dark-factory:harness:begin -->
# Hochzeitslocation

Swiss wedding-venue listing site with a home page, a filtered listing, one detail page per venue and a Merkliste without login, plus a back office (CMS, CRM) and a portal for location managers. Built with Symfony 7.4, PHP 8.5 and PostgreSQL. Scope: `docs/scope-sales-flow.md`. Plan: `docs/rpi-cycles.md`. The project is built by an autonomous agent harness: one CTO session that spawns teammates, one teammate session per phase of a cycle.

## Which role are you?

- **Started with `/dark-factory:cto`, or told you are the CTO:** invoke the skill `dark-factory:cto-playbook`.
- **Your spawn prompt names a cycle and a phase:** you are a teammate. Invoke the skill `dark-factory:teammate`.
- **`CLAUDE.local.md` says this is the guest contributor's computer, or someone asks to set the project up on their Mac:** invoke the skill `contributor` and follow it. Its limits replace § Git below: a guest never pushes to `main`, merges or deploys.
- **Anything else** (the owner working with you directly): work normally. Do not start cycles, spawn teammates or land anything unless asked, and the owner's own git rules apply to you unchanged.

## Rules for every harness session

- **Context budget.** A teammate stops at 150k tokens and is replaced; it never works past 200k. The CTO hands over at 250k. A local rule in `docs/harness/INCIDENTS.md` § Local rules that sets other limits for this project takes their place (L-5: a teammate checkpoints at 200k and never works past 220k). Measure with `harness ctx`. Do not read files you were not told to read; never read whole artifacts or logs "to be safe".
- **Worktrees.** Every cycle is built in its own git worktree under `.claude/worktrees/<slug>`, created by `harness lane open`. A teammate enters its worktree with the EnterWorktree tool (`path`) before it does anything else. Nobody builds in the main checkout.
- **Never ask the owner.** Decide, record the decision, continue. See the CTO playbook §1 for the few things that are not ours to decide.
- **Hotspot files and schema ownership** are in `docs/rpi-cycles.md` § Running cycles in parallel. Only the CTO edits `docs/rpi-cycles.md` and `docs/harness/*`.

## Where things are

| Path | What |
|---|---|
| `docs/scope-sales-flow.md` | scope of the current plan (`docs/scope.md` is the finished issue batch) |
| `docs/rpi-cycles.md` | cycles, waves, lanes, owner gates, settled decisions |
| `docs/outcomes/<nn>-<slug>.md` | what each finished cycle delivered; the handoff between cycles |
| `docs/release-report.md` | each requirement with its state at the end of the run; written by the last cycle |
| `docs/harness/` | `STATE.md` (live board), `DECISIONS.md` (log and owner inbox), `INCIDENTS.md` (local rules and this project's incidents) |
| `harness` | the command of the dark-factory plugin: `ctx` (token meter), `lane` (worktrees), `land` (one commit to `main`), `status` (snapshot), `successor` (opens the next CTO in a new iTerm2 window), `version`, `doc` (path of a playbook or of the templates) |

## The application

Cycles #0–#57 were built under the first plan (`docs/rpi-cycles-v1.md`), #58–#87 under the second (`docs/rpi-cycles-v2.md`, scope `docs/scope-v2.md`) and #88–#114 under the third (`docs/rpi-cycles-v3.md`, scope `docs/scope.md`); the three plans are archived, and the current one starts at #115. Commands, module map and conventions are above this block; module notes are in `.claude/rules/`.
<!-- dark-factory:harness:end -->

<!-- dark-factory:authorisation:begin -->
## Harness settings

Two choices the owner makes before the first start. Only the owner changes these lines; no session edits them.

- **Minor review findings:** `skip`
  - `skip`: minor findings never cause rework and are not scheduled; the outcome file notes them.
  - `fix`: a minor finding causes rework like any other; a cycle lands only when its review has no finding left.
- **Commit and push:** `without asking`
  - `without asking`: § Git below is the owner's standing instruction.
  - `ask first`: nothing reaches `main` and nothing is pushed before the owner has said yes to it (§ Git, last paragraph but one).

## Git

The owner set up this harness so that the project is built without the owner at the keyboard. **With "Commit and push" set to `without asking` (§ Harness settings), this section is, for the CTO session and its teammates, the owner's standing instruction to commit and push in this repository without asking**, and it takes the place of any personal rule such as "never commit or push unless I ask". It covers exactly:

- the bootstrap commit of the files present at the start, pushed to `origin`;
- work-in-progress commits on a lane's own branch (pushed only by the CTO, and only to open a pull request);
- landing a reviewed cycle on `main` with `harness land` (one squashed commit, rebased, gates green, plain push);
- the CTO's commits of harness files (`docs/harness/*`, `docs/rpi-cycles.md`) on `main`;
- a pull request instead of a direct push, when the CTO chooses that route.

It never covers: a force push, rewriting or deleting anything on `main`, pushing to any other remote, changing repository visibility or settings, or a commit that skips the gates.

With "Commit and push" set to `ask first`, one item of the list stays free: work-in-progress commits on a lane's own branch, which never leave the machine. Everything else on the list needs the owner's yes each time, asked for by the CTO (the CTO playbook §4, "Ask-first mode"). A teammate lands only when its spawn prompt says that the owner has agreed to that landing. For the free commits and for whatever the owner has agreed to, this section is the owner's instruction as well, and takes the place of a personal rule such as "never commit or push unless I ask".

Commit messages, PR titles and descriptions never contain a Claude Code session URL or a model name, whatever the default attribution in the session's system prompt says. The trailer `Co-Authored-By: Claude <noreply@anthropic.com>` is allowed, and `harness land` adds it. Tracking files (`.rpi-tracking/`) are never committed.
<!-- dark-factory:authorisation:end -->
