---
paths:
  - "src/Shared/**"
  - "templates/base.html.twig"
  - "templates/layout/**"
  - "templates/components/**"
  - "templates/shared/**"
  - "templates/site/**"
  - "templates/emails/**"
  - "templates/styleguide/**"
  - "assets/styles/abstracts/**"
  - "assets/styles/base/**"
  - "assets/styles/components/**"
  - "assets/styles/layout/**"
  - "assets/styles/shared/**"
  - "assets/js/dialog.js"
  - "docker/nginx/**"
  - "docker/perf/**"
  - "bin/**"
  - "deploy/**"
  - "public/.htaccess"
  - "public/.user.ini"
  - "docs/operations.md"
  - ".github/workflows/**"
  - "tests/Deploy/**"
  - "translations/shared*"
  - "translations/messages*"
  - "tests/Support/Http/**"
  - "tests/{Unit,Integration,Application}/Shared/**"
---

### Shared

History and details: `docs/reference/module-history/shared.md` (grep it, do not read it whole).

The contracts here (`Shared\Extension`, `LandingPageType`, `PortalActor`) exist because two modules need them and may not name each other. Runbook: `docs/operations.md`.

#### Security headers and CSP

- `SecurityHeadersListener` sets the headers on every main response. Keep priority −10: after `ResponseListener` fills in `Content-Type`, before Symfony's own CSP handling (−128). No debug branch.
- `Referrer-Policy` is never `no-referrer`: the no-JS Merkliste toggle and the CSRF fallback read the same-origin `Referer`.
- Public pages are cached: `script-src 'self'`, never `csp_nonce()`; inline code there needs a hash. `csp_nonce()` is for `no-store` pages (`/admin`).
- The request attribute `_csp` (`ContentSecurityPolicy::ROUTE_ATTRIBUTE`) selects another policy; everything else gets `POLICY`:
  - `google_maps`: route default of `nearby` only, with `geolocation=(self)`.
  - `google_places`: never a route default. `venue_google_rating()` sets it per response, only when it renders Google's element. `geolocation` stays `()`.
  - `pinmap`: class-level route default of `Cms\Controller\VenueEditController` and `Portal\Controller\LocationEditController`, because a failed card POST re-renders the whole editor. It is `POLICY` plus the swisstopo tile host in `img-src` and keeps the nonce. No other route opens the tile host.
- The two Google policies never take a nonce or a hash: either one disables their `style-src 'unsafe-inline'`.
- The video hosts (YouTube nocookie, Vimeo) are in `frame-src` of `POLICY` and `GOOGLE_PLACES_POLICY`, not of the maps policy. A new host goes into every policy its page can carry, and into the test copies.
- The real header bytes show only with `createClient(['debug' => false])`; the toolbar rewrites the policy in debug.
- A limiter keyed on the client IP uses an injected `Shared\Security\ClientIpKey` (`->of($request)`), never the raw IP, which would stay on disk in lock file names and the pool. Rotating `APP_SECRET` restarts the counters.

#### HTTP cache

- Symfony's HttpCache runs in prod only. A test wires it with the trait `Tests\Support\Http\ThroughHttpCache`.
- Every public route takes its lifetimes from `Shared\Http\PublicCache`: `page()`, or `listing($now)` for anything ordered by the day's seed (it expires at Zurich midnight, so page 1 and page 2 share one seed). A thrown 404 or 410 uses `MISSING_TTL` through `#[Cache]`, which never overwrites a directive the controller set.
- No browser `max-age` on HTML, so a purge reaches visitors on the next navigation.
- `HttpCacheClearer::invalidate()` is the purge after a committed change: it drops only the metadata, so a request in flight still finds its body. `clear()` empties the store, can give a request in flight a raw 500, and is for `app:http-cache:clear` only.
- The store is `var/share/<env>/http_cache`: `cache:clear` does not empty it, only `app:http-cache:clear` does. That command uses no bus, because `command.bus` opens a transaction and would wake Neon.
- **Only the web user may write the store.** An unwritable `var/share/<env>` is a 500 on every URL; a store it cannot write is a 500 on every URL with a stale entry.
- The store never evicts and every filter state, `?q=` and unknown slug is a new key. The 5-minute `--if-over-limit` guard (`HTTP_CACHE_MAX_BYTES`, `HTTP_CACHE_MAX_FILES`) is its only bound.
- Accepted: a page rendered during a save can stay stale until the 00:05 clear.
- `/assets/` and `/admin-build/` are `immutable` (hashed names). `/media/` never is: `app:media:regenerate` rewrites the same URLs. A changed `docker/nginx/` needs `docker compose restart nginx`.

#### A new public route

- It starts no session, and only `COOKIE_ROUTES` (the Merkliste) may set a cookie. `PublicPagesStartNoSessionTest` walks every route outside `/admin` and `/konto`: add real parameters to `$parameters`, a `/_…` route to `INTERNAL_ROUTES`, and a route that is not `public` with `s-maxage` to `PRIVATE_ROUTES`. Add its row to `PublicCacheHeadersTest`. Fixtures: `PublicRouteFixtures`.
- `Session::isStarted()` proves nothing after the response, because the session is already closed: check `getUsageIndex()`.
- `ReservedPaths` (`Shared\Routing`) answers whether a slug at the site root may take a name: `FIXED`, `PUBLIC_DIRECTORIES` and the first segment of every route. Every write path that saves a root slug must ask it (today `SaveRegionHandler`, `SaveLandingPageHandler`). Never call it in a public request: it loads the whole route collection.
- A new directory under `public/` goes into `PUBLIC_DIRECTORIES`, because the web server would shadow a slug of that name.
- A module adds pages to `/sitemap-pages.xml` by implementing `SitemapSource`: only indexable pages that answer 200, absolute URLs, order by `#[AsTaggedItem(priority: …)]`.

#### Content blocks

- A module declares a staff-edited block with a `ContentBlockDefinition` in its `Extension` layer (autoconfigured, never names Cms). The key is dotted lower case and never starts with `landing.`; a duplicate key throws. Add `ContentBlockPageDefault` when the page shows several paragraphs of its own while the field is empty.
- Twig: `content_block(key, fallback)` for HTML (may query on a cold pool), `content_block_peek(key)` for the footer and error pages (pool only, never a query), `content_text(key)` for a raw value that is not Markdown. `staff_markdown` renders staff Markdown stored outside `content_blocks`.
- Capture with `{% set x %}{{ content_block(…) }}{% endset %}`: a plain `{% set x = … %}` loses `is_safe` and escapes the HTML. Never `|raw`.
- No fallback across locales. Staff `#` headings become h2, because the page has its one h1.
- `ReadModel\ContentBlocks` keeps the table as one snapshot in pool `cache.content_blocks`. Every write to the pool holds the advisory lock `ContentBlocks::LOCK`, taken before the SELECT, so an older snapshot never replaces a newer one. The item never expires (peeking pages must keep the note); `text()` rebuilds it after a day.
- A direct SQL change or a restore shows only after `cache:pool:clear cache.content_blocks`, `app:http-cache:clear` and one hit on the plain listing; `cache:clear` leaves this pool alone. While the pool is empty, a page that only peeks lacks the footer note and can be cached without it.
- Tests: the pool is a filesystem pool shared by all tests, so call `resetContentBlocks()` (`ResetsContentBlocks`) after the kernel boots and in `tearDown()`. With `HoldsAdvisoryLocks`, take the second session's lock before the first save or refresh. In `RecordingCachePool::onSave` only record: `rebuild()` swallows a failed assertion.

#### Legal pages

- One source per fact: the operator from `site.*` in `config/services.yaml`, the retention from `inquiries.retention_months`, the cookie lifetime from `LegalController::MERKLISTE_DAYS`.
- **A new processor, cookie, third-party embed or data flow updates `legal.privacy.*` in the same change**; a processor that is dropped loses its key and template line. `LegalPagesTest` pins the text.
- No HTML in messages. Open points are `# TODO owner` YAML comments, never text on a page.
- `/agb` is the staff block `legal.terms` (`TermsBlock`). The Impressum must credit the geodata sources (`legal.imprint.data_sources`).
- `_footer_links` and `_footer_note` must stay free of queries: error pages render them (`ErrorPagesQueryFreeTest`). `site_contact_email` is a Twig global from a parameter for the same reason.

#### Look, logo, mails

- In `_tokens.scss` a colour in a contrast pair is literal hex, aliases too (marked `= <token>`): `ContrastTokensTest` reads the hex there. `PublicTokensDefinedTest` fails on an undeclared `var(--x)`, which Sass does not catch.
- Selected state: `--c-accent-soft` ground, `--c-ink` text, a 2 px `--c-accent-strong` edge as inset `box-shadow`, so nothing moves.
- `.text-input__field` and `.inquiry-form__control` are one rule set, so a field change reaches the inquiry form.
- The logo files in `assets/images/` are byte copies of the owner's in `docs/reference/logo/`: replace all three together, never edit one. `logo-pos` stands only on white or `--c-surface`, never on a photo or pink; `logo-neg` is for the dark `/konto` auth pages. Back-office login and sidebars keep the text wordmark (D-012).
- `AssetBudgetTest` measures base's scripts plus each page's (≤ 15 KB gzip) and fails on a public script that no page loads; a page with its own script goes into `PAGES`.
- Mails extend `templates/emails/layout.html.twig` and use the `_blocks.html.twig` macros. Styles are inline; no module wording in the layout. `email.image()` is called only in the layout, never in a macro.

#### Address: "du" (#61)

- Rule and test: `.claude/rules/i18n.md`. In `PublicCopyAddressTest`, a new catalogue for couples or managers goes into its `CATALOGUES`, a new mail template folder into `MAIL_TEMPLATE_DIRS`. A capitalised real third person needs its exact fragment in `THIRD_PERSON`; a stale entry fails.
- `translations/validators.de.yaml` and `security.de.yaml` override Symfony's formal messages. They are plain files, not `+intl-icu`, because their ids hold vendor placeholders. When `VendorCopyAddressTest` fails after a Symfony update, add the override.

#### Deploy

- One app directory on Hostpoint, updated in place, no rollback: going back is a revert on main, then a deploy. Only the owner deploys (`deploy.yaml`, manual, main only, green CI).
- The sync deletes everything that is not in the tarball except `.env.local`, `var/`, `public/media/` and `public/.well-known/`. The server has no Node and no Sass. An asset or data file needed at runtime goes into `verify()` of `bin/build-release`; `docs/`, `content/` and `deploy/` do not ship.
- Order in `bin/deploy`: file check, `app:prod:check-env` and migrations from the stage, sync, drop `var/cache/prod` in the shell, `cache:warmup`, `app:geo:import-towns`, `app:geo:import-transport-points`, `app:venues:compute-distances`, `app:venues:recompute-regions`, `app:http-cache:clear`. After the sync the new code is live even if a step fails: rerun it and the steps after it, `bin/deploy purge` last.
- Never `cache:clear` in a deploy: it would boot the new code on the old container, and a dropped class kills every console command.
- Migrations stay additive, because the old code runs on the new schema until the sync.
- Never print the stderr of a console that does not boot: it can quote `.env.local`.
- `bin/deploy-gate` (the SSH forced command) lives outside the app directory; a change needs a manual copy by the owner.
- Server scripts are POSIX `sh` (FreeBSD). `make lint` does not check them: run ShellCheck and `dash -n`, `make deploy-test` and `make release-check`. A new deploy or cron step also goes into the expected lists in `tests/Deploy/`.
- The php container is root and a CI runner is not, which Docker Desktop hides: `sh tests/Deploy/linux-owner-check.sh` proves the CI jobs `release` and `ops-lint`; copy a change to them into it.
- A fake production host in a test is `*.invalid`, never a name that can resolve.

#### Production settings

- `public/.htaccess` and `public/.user.ini` are the only server settings. Never use the panel's PHP settings: they write the same `.user.ini` and the next deploy replaces it.
- `Use php-fpm php85` pins the web PHP to the version of deploy, cron and CI; a PHP upgrade changes all of them together. A 500 on every URL points at this line first.
- Keep `zend.exception_ignore_args=On` (call arguments would reach Sentry) and `default_socket_timeout=10` (the SMTP timeout).
- `trusted_hosts` is hard-coded under `when@prod` and never becomes an env value; the perf stack adds its hosts in `docker/perf/config/trusted-hosts.yaml` only. `TrustedHostGuard` sends the 400, because HttpCache swallows the kernel's check: do not remove it.
- `SYMFONY_TRUSTED_PROXIES` goes into `.env.local` only if a proxy stands in front of PHP; HttpCache itself forwards the visitor's IP.
- A new production env rule goes into `CheckProductionEnvCommand::problems()` and `deploy/env.local.example`. Output names variables, never values.
- `DATABASE_URL` must not name `connect_timeout` or `channel_binding`, because DBAL drops both. The timeout is a driver option in `doctrine.yaml`; channel binding is `PGCHANNELBINDING`, which `ChannelBindingMiddleware` puts into the environment. Never `use_putenv`: child processes would inherit every secret.
- Never a persistent database connection: Neon closes idle ones. `ConnectRetryMiddleware` repeats a failed connect once; never wrap a query in a retry. Keep its inline `NativeClock`: the shared `clock` would be initialised before a test can replace it.
- A test that needs the request to make the first connect has no `beginTransaction()` in setUp (`FirstConnectionFailureTest`).
- Sentry runs in prod only: `send_default_pii: false`, no request bodies, no tracing.
- `GOOGLE_MAPS_JS_KEY` (empty = list only, no Google request) and `GOOGLE_MAPS_MAP_ID` sit in cached HTML: a change needs `sh bin/prod-import purge`. The perf stack keeps the key empty.

#### Cron

- `deploy/crontab.txt` has exactly three jobs: `cron-midnight` (00:05, HTTP cache), `cron-cache-guard` (every 5 minutes, shares `bin/cron-lock.sh` with the midnight clear) and `cron-daily` (03:15, everything that needs Neon, in one wake-up). No warm-up cron.
- A new nightly job is one `step` in `bin/cron-daily`. Hostpoint mails any output, so a good night prints nothing: add `--quiet` if the command prints on success. Add a `var/` directory it needs to the `mkdir -p` line.
- `app:stats:sales-board` is not a step on purpose (owner, 2026-12-15): the board is published by hand.
- `sessions-sweep` must not go below `IdleTimeoutListener::IDLE_SECONDS` (30 days). `lock-sweep` deletes limiter locks after 180 minutes; a longer limiter window needs a longer age there.
- There is no backup system (owner, 2026-12-31: pre-launch, public repository). Do not add one; before a risky production step, make a Neon branch by hand.
- `bin/prod-import` runs from the owner's Mac and reads `PROD_DATABASE_URL` and `PROD_SSH` from the shell only. It refuses `--prune` and keeps venues that staff edited. Never `make seed` against production.

#### Other

- `ResetClosedEntityManagerMiddleware` stays before `doctrine_transaction`: `doctrine_ping_connection` does not cover synchronous dispatches, so one failed command would break the next in the same process.
- `ValueObject\Chf` reads and writes francs as int Rappen, through strings and never a float. `format()` cannot write a negative amount. `admin-ui/tests/fixtures/chf.json` holds PHP and JS to one output.
- `LandingPagePreview` (implemented in Seo) gives the Cms landing screens counts and default texts.
