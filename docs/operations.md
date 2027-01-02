# Production operations

This is the runbook for the live site: Hostpoint runs PHP, Neon runs PostgreSQL, GitHub Actions
builds and ships every release, and the owner imports content from the Mac. The site has one
operator, so each section says what to run, what a good result looks like and what to do when
it goes wrong.

The account user is `djweddin`. `PROD_SSH` below is the owner's own unrestricted login,
`djweddin@<host from the panel>`, set in the shell and never in a file.

PHP on the server is `/usr/local/php85/bin/php`. The server's Composer runs on an older PHP and is
never needed, because CI ships `vendor/`. Console commands below run in the app directory.

## Layout

The app lives in **one directory**, `/home/djweddin/www/hochzeitslocation.ch`, and a deploy updates
it in place. There is no release history on the server and no rollback command.

| Path | What it is | After a deploy |
|---|---|---|
| `~/www/hochzeitslocation.ch` | The app directory | Replaced, except for the four paths below. A file that is not in the tarball is deleted. |
| `.env.local` | Secrets, chmod 600, written by hand | Kept |
| `var/` | Sessions, cache pools, the HTTP cache store, media originals, import staging, locks | Kept |
| `public/media/` | Generated image variants and PDFs | Kept |
| `public/.well-known/` | Whatever Let's Encrypt left there | Kept |
| `~/deploy/hochzeitslocation/deploy-gate` | The forced command of the deploy key, chmod 700 | Not touched: it is outside the app directory and copied by hand |
| `~/deploy/hochzeitslocation/stage` | The unpacked tarball during a deploy | Deleted when the deploy ends |

Panel docroot: `~/www/hochzeitslocation.ch/public` (**unconfirmed**: the owner has not yet seen the panel accept it; if the panel demands an existing folder, create it empty first and the first deploy fills it).

The docroot must never be the bare app directory, because `.env.local`, `var/` and `vendor/` would
then be served to the public.

Two caches live under `var/share/prod/`, not under `var/cache/prod/`, because `.env` sets
`APP_SHARE_DIR=var/share`:

- `var/share/prod/pools/app` is `cache.app`: the rate-limiter counters, the footer's canton links
  and the content-block snapshot.
- `var/share/prod/http_cache` is the HTTP cache store (#19).

`cache:clear` empties neither. Both survive a deploy because `var/` is protected. A deploy empties
the HTTP cache store with `app:http-cache:clear`. If `var/share/prod` stops being writable, every
URL answers 500, `/health` included. A 500 on `/assets/` too points at `public/.htaccess` instead,
see [When a deploy fails](#when-a-deploy-fails).

`.user.ini` and `.htaccess` in `public/` are versioned. Never use the panel's "PHP settings": it
writes the same `.user.ini`, and the next deploy replaces it. A change to `.user.ini` takes effect
after `user_ini.cache_ttl`, which is 300 s by default.

## First-time setup

Do these in order. Steps 1 to 6 happen once. `deploy/` is not in the tarball, so everything named
`deploy/…` is copied from a checkout on the Mac.

### Before you start

These are the accounts and choices only the owner can make. Nothing below works without them, and
steps 1 and 2 already use the first two.

1. **Neon project.** Create it in the region **`aws-eu-central-1` (Frankfurt)** on **Postgres 18**.
   Both are set when the project is created, and changing either later means moving the data. The
   Datenschutz page states Frankfurt as a fact. Pick the plan from [Neon plan](#neon-plan), and keep
   the direct connection string in the password manager.
2. **SSH.** Enable SSH for `djweddin` in the panel, add your own key without restrictions, and note
   the host. This login is `PROD_SSH`.
3. **Mailbox.** Create `hallo@hochzeitslocation.ch` in the panel; if it wants the domain first, add
   the domain, then the mailbox. Give it a password of letters and digits only (see [Mail](#mail)):
   step 5 needs it.
4. **Sentry.** Create the organisation with the data storage location **EU**, which cannot be changed
   later, then one PHP project and one uptime monitor (see
   [Monitoring](#monitoring)). Without Sentry, `SENTRY_DSN` stays empty and
   `legal.privacy.hosting.errors` and its template line are deleted.

### 1. Website, DNS and directories

In the Hostpoint panel, create the website `hochzeitslocation.ch` with the alias `www` and PHP 8.5,
and set the docroot from [Layout](#layout). Keep the panel's nginx cache off, because nothing on
the server can purge it. Move the nameservers to Hostpoint (on 2026-10-31 they were still at Wix),
then point A and AAAA for the apex and `www` at the server. Turn on Let's Encrypt for both names
only after the apex resolves to Hostpoint.

Create the directories. No deploy creates `var/media`, because `var/` is outside the sync:

```sh
ssh "$PROD_SSH" 'mkdir -p deploy/hochzeitslocation www/hochzeitslocation.ch/public www/hochzeitslocation.ch/var/media'
```

### 2. Probe the account

`deploy/probe.sh` (over SSH) and `deploy/probe.php` (on the web, in the docroot from step 1) answer
what the rest of this page assumes: PHP extensions, libpq version, the server's time zone, whether a
proxy sits in front of PHP, and the upload and timeout limits. The headers of both files say how to
run them. Delete the probe files and `~/probe.env` in the same session.

Read five answers before the first deploy:

- `flock` must say `works` in both probes, or every limited route fails.
- `opcache.validate_timestamps` must be on with a short `opcache.revalidate_freq`, or the web keeps
  old bytecode after a deploy.
- A `Use php-fpm` line in the document root's `.htaccess` must go into `public/.htaccess`, because a
  deploy replaces that file.
- `zend.exception_ignore_args` in `probe.sh`'s check 12 should be `'1'`. `public/.user.ini` never
  reaches the console, so the host's `php.ini` decides, and at `'0'` the stack frames of console
  commands keep their arguments in Sentry. To change that, pass `-d zend.exception_ignore_args=1` in
  the cron scripts.
- `pm.max_requests` prints `not visible`, because PHP cannot read it: **ask Hostpoint**. #25 needs
  the answer, together with `disable_functions` and the worker count, which the web probe prints.

### 3. Deploy key and gate

On the Mac, in a checkout (`var/` is git-ignored):

```sh
ssh-keygen -t ed25519 -N '' -C github-deploy -f var/deploy_key
scp bin/deploy-gate "$PROD_SSH":deploy/hochzeitslocation/deploy-gate
ssh "$PROD_SSH" 'chmod 700 deploy/hochzeitslocation/deploy-gate'
```

Add `var/deploy_key.pub` to `~/.ssh/authorized_keys` on the server, with the prefix shown in
`deploy/authorized_keys.example`. The path there is absolute because `authorized_keys` does not
expand `$HOME`. Check that the panel did not rewrite the line.

Test the key. The first command must fail with an error about the missing `bin/deploy`, because
nothing is deployed yet. The second must be refused with exit 2 and give no shell:

```sh
ssh -i var/deploy_key -o IdentitiesOnly=yes djweddin@<host> check
ssh -i var/deploy_key -o IdentitiesOnly=yes djweddin@<host> id
```

### 4. GitHub secrets

In the GitHub environment `production`, set the four secrets `deploy.yaml` reads:

| Secret | Value |
|---|---|
| `HOSTPOINT_SSH_KEY` | The content of `var/deploy_key`. Delete `var/deploy_key*` afterwards. |
| `HOSTPOINT_SSH_HOST` | The host from the panel |
| `HOSTPOINT_SSH_USER` | `djweddin` |
| `HOSTPOINT_KNOWN_HOSTS` | The output of `ssh-keyscan <host>`, checked against the fingerprint in the panel |

### 5. `.env.local`

Copy the template, then fill it in on the server, not on the Mac:

```sh
scp deploy/env.local.example "$PROD_SSH":www/hochzeitslocation.ch/.env.local
ssh "$PROD_SSH" 'chmod 600 www/hochzeitslocation.ch/.env.local'
```

Replace every `__PLACEHOLDER__`, generate `APP_SECRET` and `ADMIN_TOTP_KEY` with the one-liners in
the file's comments, and copy every value into the password manager. `__MAILER_PASSWORD__` is the
mailbox's password from [Before you start](#before-you-start). See [`.env.local`](#envlocal) for the
rules, especially for Neon's connection string.

### 6. First deploy, crontab, content

1. Run the Deploy workflow (see [Deploy and purge](#deploy-and-purge)).
2. Enter the crontab (see [Cron](#cron)), then run the nightly job once by hand. It must print
   nothing and exit 0:
   ```sh
   ssh "$PROD_SSH" 'cd www/hochzeitslocation.ch && sh bin/cron-daily'; echo "exit $?"
   ```
3. Import the content (see [Content import](#content-import)) **before any staff edit**.
4. Create the first admin. The command asks for the password twice:
   ```sh
   ssh -t "$PROD_SSH" 'cd www/hochzeitslocation.ch && /usr/local/php85/bin/php bin/console app:admin:create-user <e-mail> --role=admin'
   ```
   Then sign in at `/admin` with e-mail and password. With `ADMIN_TOTP_REQUIRED=1` the first login enrols the authenticator app.
5. Set up mail and monitoring: see [Mail](#mail) and [Monitoring](#monitoring).

## Deploy and purge

Both run from **Actions → Deploy → Run workflow**, on `main`. The input `action` chooses.

**`deploy`** refuses unless CI passed on that commit. It builds the tarball in CI, because the
server has no Node and no Sass, and pipes it through the gate. On the server:

1. The gate takes a lock and unpacks the tarball into `~/deploy/hochzeitslocation/stage`. It then
   runs the stage's own `bin/deploy install <sha>`, so a release is installed by its own newest
   logic.
2. `bin/deploy` checks that the tarball is complete and that `.env.local` exists, then runs
   `app:prod:check-env` from the stage, against the real `.env.local`.
3. Migrations run from the stage, while the old code is still live. That is safe because
   migrations are additive. The exceptions are #55, #56, the second migration of #59, the
   second migration of #65 and #83 (M1), see §CRM contacts switch (#55), §CRM one Eintrag per
   Location (#56), §Venue kinds (#59), §Packages (#65) and §Form cleanup (#83).
4. `rsync --delete` copies the stage over the app, keeping the four protected paths.
5. In the app: the shell empties `var/cache/prod`, then `cache:warmup`, `app:geo:import-towns`,
   `app:geo:import-transport-points`, `app:venues:compute-distances` (§Geo automation (#85)),
   `app:venues:recompute-regions` (§Regions (#60)) and `app:http-cache:clear`.

The sync takes seconds. During those seconds the live tree is a mix of old and new files, and a
request can fail. This is accepted. The compiled cache goes right after the sync, so from then on
the old container no longer runs the new code. Until `cache:warmup` takes its lock, a request can
compile the container itself, which is slow. If that request still runs OPcache's old copy of a
class whose wiring this release changes, the compiled container is wrong: the deploy stays green,
the smoke tests pass, and one page stays at 500. It is rare, because it also takes a request that
loaded that class shortly before the sync. The remedy is the last row under
[When a deploy fails](#when-a-deploy-fails).

The workflow then smoke-tests `/health`, the security headers and gzip on the listing, the sitemap
and `robots.txt`, the `www` and `http` redirects, the admin login's `no-store`, a media file, and
finally `check` on the server. These tests always use `https://hochzeitslocation.ch`, so they fail
until DNS and the certificate are ready, even when the install was fine. Read which step went red.
Before DNS moves, this checks the server directly; `-k` only skips the certificate check:

```sh
curl -kI --resolve hochzeitslocation.ch:443:<server ip> https://hochzeitslocation.ch/health
```

Hostpoint's preview host cannot stand in for this: production answers 400 to every host other than
`hochzeitslocation.ch` and `www.hochzeitslocation.ch`.

**`purge`** empties the HTTP cache on the server.

### When a deploy fails

| The log says | State of the site | What to do |
|---|---|---|
| `…, nothing was changed` | Old version, untouched | Fix the cause (usually `.env.local`, the guard names the variable), deploy again |
| `the console in … does not boot`, then `the env guard could not run, nothing was changed` | Old version, untouched | The log withholds the console's output, because it can quote a secret. Over SSH, in the app directory: `/usr/local/php85/bin/php bin/console about`. It usually names a line of `.env.local`. If it passes there, the release itself does not boot: fix it on `main` and deploy again. On the first deploy the app directory has no `bin/console` yet and the stage is already gone, so that command cannot run: compare `.env.local` with `deploy/env.local.example` from a checkout, fix the file, deploy again |
| `the migration failed, the app is unchanged` | Old code. Migrations that finished before the failing one stay applied. | Read the error, fix on `main`, deploy again |
| `the sync failed, the live tree may be a mix of old and new files` | Mixed old and new files, and a request can fail. The migrations have run. | Fix what rsync's line above names, usually the disk quota (`sh bin/deploy check` shows the free disk), then deploy again. The deploy repeats the sync, and the migrations have nothing left to do |
| `files are live but cache:warmup failed`, or `… var/cache/prod could not be emptied` | New files, no compiled cache. The site may answer 500. | Run the command the log prints, in full: `cd ~/www/hochzeitslocation.ch && rm -rf var/cache/prod var/cache/prod.old && /usr/local/php85/bin/php bin/console cache:warmup`. Never `cache:clear`: it boots on the old container and dies the same way. Then do the next three rows |
| `files are live but the towns import failed` | New version live, old pages cached: the deploy stopped before the HTTP cache clear | Run `/usr/local/php85/bin/php bin/console app:geo:import-towns` in the app directory, then do the next four rows |
| `files are live but the transport points import failed` | New version live, old pages cached: the deploy stopped before the HTTP cache clear, before the distance computation | Run the command the log prints: `cd ~/www/hochzeitslocation.ch && /usr/local/php85/bin/php bin/console app:geo:import-transport-points`, then do the next three rows |
| `files are live but the distance computation failed` | New version live, old pages cached: the deploy stopped before the HTTP cache clear | Run the command the log prints: `cd ~/www/hochzeitslocation.ch && /usr/local/php85/bin/php bin/console app:venues:compute-distances`, then do the next two rows |
| `files are live but the region recomputation failed` | New version live, old pages cached: the deploy stopped before the HTTP cache clear | Run the command the log prints: `cd ~/www/hochzeitslocation.ch && /usr/local/php85/bin/php bin/console app:venues:recompute-regions`, then do the next row |
| `files are live but the HTTP cache could not be cleared` | New version live, old pages cached | Run the `purge` action |
| `purge` ends with `the console in … does not boot` | Nothing was cleared, old pages stay cached | Same check over SSH as in the row on the env guard, then run the `purge` action again |
| `another deploy is running` | A deploy is running, or one died | If none is running, `rm -r ~/deploy/hochzeitslocation/.lock` |
| The `/health` smoke check is red and every URL answers 500, assets included | New files live, nothing serves: Apache refuses `public/.htaccess` | Check the `Use php-fpm php85` line first: Hostpoint may not take it. Revert the `php-pin` commit on `main`, not only the line, because a test pins it and Deploy needs green CI. Deploy again: it runs over SSH, so it needs no working site |
| Nothing: the deploy was green, but a page answers 500 (a 500 reaches Sentry) | That page is broken, the rest serves | Run the warmup row's command, in full: `cd ~/www/hochzeitslocation.ch && rm -rf var/cache/prod var/cache/prod.old && /usr/local/php85/bin/php bin/console cache:warmup`. Or deploy again |

To see what is deployed, run this in the app directory, which prints `OK`, the sha, the PHP version
and the free disk:

```sh
sh bin/deploy check
```

### Going back

There is no rollback. To go back, **revert the commit on `main`, let CI pass, and run a deploy**. A
run always deploys the head of `main`, and the workflow has no input for an older commit.

Migrations are never reverted, so the reverted code runs on the newer schema. That works because
migrations are additive, except #55's, #56's, #59's second, #65's second and #131's second,
`Version20270102124621` (their own undo is in
§CRM contacts switch (#55), §CRM one Eintrag per Location (#56), §Venue kinds (#59),
§Packages (#65) and §Selbstanmeldung (#131)). If data itself is wrong, see [Restore](#restore).

### CI on harness-only commits (#58)

Since #58, CI starts no run for a push that changes only `docs/harness/**`, `docs/rpi-cycles.md` or
`docs/rpi-cycles-v1.md`. The deploy still asks for a green `ci.yaml` run on the exact commit it
deploys, the head of `main`. When that head is a harness-only commit, it has no run: the deploy's
first step prints `CI for <sha>: none` and fails, and nothing is deployed.

Before such a deploy, start a CI run on that commit and wait until it is green:

```sh
gh workflow run ci.yaml --ref main
```

**Actions → CI → Run workflow**, on `main`, does the same. The run belongs to the head of `main` at
that moment. If `main` moves before the deploy, start another one.

## `.env.local`

`deploy/env.local.example` is the template. A deploy leaves the file alone, and `bin/deploy` changes
nothing while the file fails `app:prod:check-env`. The command prints variable names, never values.

| Variable | Rule |
|---|---|
| `APP_ENV`, `APP_DEBUG` | `prod` and `0` |
| `APP_SECRET` | At least 32 characters |
| `DEFAULT_URI` | Exactly `https://hochzeitslocation.ch` |
| `DATABASE_URL` | Neon's direct string, see below |
| `PGCHANNELBINDING` | `require`, unless the probe shows it cannot connect |
| `MAILER_DSN` | A real transport, never `null://` or Mailpit |
| `MAILER_FROM` | `Hochzeitslocation <hallo@hochzeitslocation.ch>` |
| `INQUIRY_RECIPIENT_OVERRIDE` | **Must stay empty.** Any value sends every venue's inquiries and every CRM mail to that one address. |
| `ADMIN_TOTP_KEY` | Base64 of 32 bytes, different from the dev key in `.env` |
| `ADMIN_TOTP_REQUIRED` | Not set (default `0` from `.env`): password only. `1` in `.env.local` brings 2FA back; staff who enrolled before keep their app entry. `ADMIN_TOTP_KEY` stays required either way. |
| `ADMIN_DEV_AUTOLOGIN` | Must stay empty |
| `MEDIA_ROOT` | `/home/djweddin/www/hochzeitslocation.ch/var/media`, absolute, inside `var/` so it survives a deploy |
| `MEDIA_MAX_PIXELS`, `MEDIA_MAX_PORTRAIT_RATIO` | `20000000` and `2` for a CMS photo. Raise the pixels only together with `memory_limit` in `public/.user.ini`. |
| `GOOGLE_MAPS_EMBED_KEY` | Optional. Restrict the key to the Maps Embed API and the referrer `https://hochzeitslocation.ch/*`. Empty: only the link to Google Maps. After a change, run `sh bin/prod-import purge`, or cached pages keep the old map for up to a day. |
| `GOOGLE_MAPS_JS_KEY` | Optional. The near-me map (#52), the map on region pages (GH-98) and the Google rating on venue pages (#53). A separate key, restricted to **Maps JavaScript API and Places UI Kit** and the referrers `https://hochzeitslocation.ch/*` and `https://www.hochzeitslocation.ch/*`. Empty: no map on the near-me page and the region pages (the list only), and venue pages show only the link to the venue's reviews on Google Maps; neither makes a request to Google. Map loads are billed after 10,000 a month with no cap (owner, 2026-11-05); the rating's cap is optional, see §Google rating (#53). After a change, run `sh bin/prod-import purge`. |
| `GOOGLE_MAPS_MAP_ID` | Required when `GOOGLE_MAPS_JS_KEY` is set: the raster JavaScript Map ID. `app:prod:check-env` refuses `DEMO_MAP_ID` then. After a change, purge as above. |
| `FLIPNOTE_BOARD_ID`, `FLIPNOTE_TOKEN` | Optional. The sales board on flipnote.laravel.cloud: board ID and publish-only token. It loops through an overview, detail screens for listings, clicks, inquiries and deal money, and three jokes. Nothing updates it by itself for now: the nightly step is switched off in `bin/cron-daily` (2026-12-15, the comment there says how to switch it back on). `bin/console app:stats:sales-board` publishes it, `--dry-run` only prints. Anyone with the board link can read it. Empty: nothing is published. |
| `SENTRY_DSN` | Optional. Empty: no error reports. |
| `SYMFONY_TRUSTED_PROXIES` | Only if the probe shows a proxy in front of PHP. The exact address, never `REMOTE_ADDR`. |

`MEDIA_PUBLIC_DIR` is not set in production; it stays on the default `public/media`.
`SENTRY_RELEASE` is not set here either: each deploy writes it into `.env.prod.local`.

**`DATABASE_URL`.** Neon's console hands out a string ending in
`sslmode=require&channel_binding=require`. **Delete `channel_binding=require`.** DBAL drops it and
`connect_timeout` without a word, so they would look like protection and give none, and
`app:prod:check-env` refuses a URL that names either of them. Both exist elsewhere:

- The connect timeout is `PDO::ATTR_TIMEOUT: 10` in `config/packages/doctrine.yaml`, under
  `when@prod`.
- Channel binding is the line `PGCHANNELBINDING=require` in `.env.local`.
  `ChannelBindingMiddleware` hands that one variable to libpq just before each connection.

`DATABASE_URL` must contain no `%`, because Symfony resolves the value, so a password that needs
percent-encoding gets replaced rather than encoded. If the probe shows libpq below 14, use the
commented `endpoint=` form in the template and drop `PGCHANNELBINDING`.

**Applying a change.** There is no compiled env file, so an edit applies on the next request and
needs no deploy. Run `sh bin/deploy check` in the app directory afterwards.

**Rotating `APP_SECRET`.** Generate a new value with the template's one-liner, replace it in the
file and in the password manager, and run `check`. The cost is small and passes within minutes: a
guest with the inquiry form open sees the "too fast" error once and sends it again, a confirmation
link already open stops showing the confirmation, a double submit across the change is not
recognised as one, and the counters of the inquiry and phone limiters start again.

**Losing `ADMIN_TOTP_KEY`.** It encrypts the staff's authenticator secrets. Without it, nobody can
pass the second login step until an admin has been reset. Set a new key, run this for every staff
member, and each enrols again at the next login:

```sh
/usr/local/php85/bin/php bin/console app:admin:reset-2fa <e-mail>
```

A forgotten password is `app:admin:reset-password <e-mail>`.

### Near-me map key (#52)

The page `/in-meiner-naehe` shows its list without a key. The map needs a Maps
JavaScript API key and a Map ID, both the owner's to create:

1. In the Google Cloud console, open the project that holds the Embed key, and check under Billing
   that a billing account is linked.
2. Open the **Maps JavaScript API** product page and click **Enable**.
3. Go to **Google Maps Platform → Keys & Credentials → Create credentials → API key**. Name it
   "hochzeitslocation near-me (prod)".
4. In "Select API restrictions", keep **only Maps JavaScript API**, then click **Create**.
5. Open the key. Under application restrictions, choose **Websites** and add
   `https://hochzeitslocation.ch/*` and `https://www.hochzeitslocation.ch/*`. Save.
6. Optional, for the real-key CSP check: repeat steps 3–5 for a **development key**, name
   "near-me (dev)", Maps JavaScript API only, websites `http://localhost:8080/*` and the lane ports
   in use. Keep localhost off the production key. The dev key goes in a lane's git-ignored
   `.env.local`, never in a committed file.
7. Go to **Google Maps Platform → Map Management → Create map ID**. Name "near-me", map type
   **JavaScript**, **Raster**. Copy the Map ID.
8. Optional: **Billing → Budgets & alerts → Create budget**, scoped to this project, with the
   50/90/100 % alerts to the billing admins. A budget alert only warns; it never stops the map.
9. On the server, set `GOOGLE_MAPS_JS_KEY` and `GOOGLE_MAPS_MAP_ID` in `.env.local`, run
   `sh bin/deploy check`, then `sh bin/prod-import purge` so cached pages pick up the map.

There is no quota cap (owner, 2026-11-05, kept on 2027-01-01 for the region pages): each view of the
near-me page with a key is one map load, free up to 10,000 a month and billed above that without a
limit. A region page (`/zuerich`, GH-98) uses the same key and Map ID. Its map is one load once it is in
view on a computer, and after a tap on «Karte» on a phone or tablet.

### Google rating (#53)

A venue page shows the venue's Google stars and review count when three things hold: the server has
`GOOGLE_MAPS_JS_KEY`, staff have set the venue's Google place ID (CMS card "Google-Bewertung", or
the one-off lookup below), and the switch "Google-Bewertung ausblenden" is off. Google's own element
(Places UI Kit, compact Place Details) draws name, stars, count and attribution in the visitor's
browser, after the page has loaded and once that part of the page is in view. We store only the
place ID; no rating, count or name from Google is stored or cached. Without the key, when the key
or the quota fails, or without JavaScript, the page shows the link "Bewertungen auf Google Maps
ansehen" instead. Our own ratings and reviews are retired (below).

**1. The owner's Google Cloud steps.**

1. Billing address: answered on 2026-11-05, it is in Switzerland, so nothing to change.
2. In the project of the Embed and near-me keys, open **Places UI Kit**
   (`placewidgets.googleapis.com`) and click **Enable**. Enable the **Maps JavaScript API** as well
   if #52's steps have not.
3. Open the `GOOGLE_MAPS_JS_KEY` key → **API restrictions** → add **Places UI Kit** and keep
   **Maps JavaScript API**. Leave the website restrictions as they are. The dev key of #52's step 6
   gets the same addition.
4. **Quota cap, optional** (as #52's budget alert; the owner accepts paying for loads): **APIs &
   Services → Places UI Kit → Quotas**, set the requests per day to, for example, 1,000. That is at
   most about 30,000 a month: 10,000 are free, then USD 1.00 per 1,000. Once the cap is reached,
   venue pages show the link instead of the stars until the next day. This cap is the rating's own;
   #52's "no cap" for the map stays.
5. If the server already has `GOOGLE_MAPS_JS_KEY` (and #52's `GOOGLE_MAPS_MAP_ID`, which
   `app:prod:check-env` requires with it), nothing on the server changes. Otherwise set both as in
   §Near-me map key (#52), run `sh bin/deploy check`, then `sh bin/prod-import purge`.

Each view of a venue page that has a place ID and scrolls the rating into view is one "Places UI
Kit" request. The CMS and `/konto` previews show a note instead and cost nothing.

**Real-key check (owner follow-up).** #53 was built against Google's documentation with a dummy key;
the element has not yet rendered with a real one. Before or right after the release:

1. Give the dev key (#52's step 6) the API restrictions **Maps JavaScript API** and **Places UI
   Kit** and the website `http://localhost:8136/*` (or the port of the lane you use; keep
   localhost off the production key). Put it into the lane's git-ignored `.env.local` as
   `GOOGLE_MAPS_JS_KEY=…`, never into a committed file.
2. Give one dev venue a real place ID, for example
   `UPDATE venues SET google_place_id = 'ChIJ…' WHERE number = 1;` (a venue you know on Google
   Maps), and open its page at 390 and 1440 px.
3. Check and write down:
   - the element's real height at both widths. The box reserves `min-block-size: 7rem` (112 px) in
     `assets/styles/venues/detail/_google-rating.scss` (`.venue-google-rating--live`), a
     provisional value because Google documents no height. Set it to the measured height, so the
     page does not move when the element appears;
   - the look: name, stars and count on our light ground, and Google's attribution visible;
   - the labels are German (`language=de`);
   - the console shows no CSP violation, and the element fires `gmp-load` (the link to Google Maps
     disappears);
   - `make lighthouse URL=/location/<slug>` with the box in view: LCP and CLS as without
     the key. A miss caused only by Google's script is accepted (#53's Outcome).
4. Afterwards remove the key from `.env.local` and reset the venue
   (`UPDATE venues SET google_place_id = NULL, google_rating_hidden = FALSE WHERE number = 1;`).

A failure here (a CSP violation, a wrong height that moves the page, English labels) goes back to
the dev team; the page keeps showing the link meanwhile.

**2. Finding the place IDs, once (#57).** In the main checkout, with `make up` running, as for
§Content import. The lookup reads Neon, so the venue numbers are production's. It sets an ID on its
own only where Google's answer clearly is the venue; every other venue lands on the owner's to-do
list with a reason, to be set by hand. The normal path is find → dry run → apply (steps 3, 5, 6),
with no editing of the CSV.

1. **Key (owner).** In the Cloud console, in the project with billing: enable **Places API (New)**,
   then **Credentials → Create credentials → API key**, named "place-ID lookup (one-off)".
   - **API restrictions:** Places API (New) only (not the legacy "Places API").
   - **Application restrictions:** IP addresses = the Mac's public IP as Google sees it (behind a
     router: the network's public IP, as any "what is my IP" page shows it).

   The key lives in the shell only, never in `.env*`, the repo or the server's files:
   ```sh
   read -rs GOOGLE_PLACES_API_KEY && export GOOGLE_PLACES_API_KEY
   ```
2. **Cost.** One Text Search Pro request per venue without a place ID, with up to 5 results each at
   no extra charge: about 249 requests, inside the 5,000 free Pro requests a month, so USD 0. Even
   20 reruns in a month stay free; above the free amount it would be USD 0.032 per venue.
3. `PROD_DATABASE_URL` and `PROD_SSH` in the shell, as in §Content import; then
   `sh bin/prod-import places-find`. It asks Google for every venue without a place ID (any status)
   and writes `content/owner/google-places-report.csv`, one row per venue, by number:
   - `confidence`: `confident`, `doubtful`, `not found` or `failed`;
   - `reason`: one German sentence saying why (for example "Google kennt diese Wörter unseres
     Namens nicht: …", "Derselbe Google-Ort passt auch zu Location …");
   - `apply`: pre-filled `yes` on confident rows only, empty on all others;
   - `maps_url`: a Google Maps link on every row (the found place, or a search for our question
     when Google found nothing or the request failed);
   - `place_id`, `google_name`, `google_address`: Google's top answer;
   - `distance_km`: to the venue's pin (empty without a pin or with only the town centre);
   - `query`: what was asked; and `number`, `name`, `published`.

   It writes nothing to the database. **Write down** the two lines it prints:
   `Looked up: C confident, D doubtful, N not found, X failed.` and
   `Doubtful: name_differs …, google_name_longer …, …` (reason codes and counts). Expected on the
   Q3 data: about two thirds confident (at most 168 of 247), the rest on the to-do list.
   - **Outcome A:** X = 0 → go on.
   - **Outcome B:** X > 0 (it exits 1) → run it again later. It asks only the venues still without
     an ID and **replaces the CSV**, so apply first (step 6) if rows were marked by hand.

   If nearly every row is `canton_unknown` or `place_differs`, stop and tell the dev team: Google's
   answer could not be read.

   **The owner's to-do list** is every row whose `apply` is empty (doubtful, not found, failed).
   Filter the CSV on the `confidence` column, or print number, name, confidence, Maps link and
   reason:
   ```sh
   docker compose exec -T php php -r '$f = fopen($argv[1], "r"); $h = fgetcsv($f, null, ",", "\"", ""); while (false !== ($r = fgetcsv($f, null, ",", "\"", ""))) { $r = array_combine($h, $r); if ("" === $r["apply"]) { echo implode(" | ", [$r["number"], $r["name"], $r["confidence"], $r["maps_url"], $r["reason"]]), "\n"; } }' content/owner/google-places-report.csv
   ```
4. **Optional: open a few Maps links** of confident rows. Nothing needs editing; to stop a wrong
   one, clear its `apply` cell before step 6.
5. `sh bin/prod-import places-apply-dry`. It writes nothing. **Write down** both lines:
   `Report: C confident, D doubtful, N not found, X failed; Y rows marked yes.` and
   `Dry run: A assigned, K kept (already had a place ID), R refused (not a place ID), U unknown venue.`,
   followed by the numbers of the kept, refused and unknown rows.
   - **Outcome A:** Y = C minus the cells cleared in step 4, plus any `yes` written by hand; A = Y,
     K = R = U = 0 → go on.
   - **Outcome B:** K > 0: a venue got an ID in the CMS meanwhile; it keeps it, fine. R > 0 or
     U > 0 (it exits 1): a hand-edited cell is not a place ID, or a venue was deleted → fix or
     clear those cells and repeat.
6. `sh bin/prod-import places-apply`. It sets only the `yes` rows through the audited command
   (actor `console`), never overwrites a venue that already has an ID (`kept`, no audit row), and
   then empties the server's page cache. A place ID does not stamp `cms_edited_at`, so later folder
   imports still reach these venues. Running it a second time assigns nothing and writes no audit row
   (`0 assigned, … kept`).
7. `unset GOOGLE_PLACES_API_KEY`, and **delete the key in the Cloud console**.
8. **The owner, by hand.** For every row of the to-do list (step 3), open the venue in the CMS card
   "Google-Bewertung", check with `maps_url` (or search by hand), and paste the right place ID or
   leave it empty. The `reason` says why the row was not trusted.
9. **Delete** `content/owner/google-places-report.csv` once the to-do list is done. It holds Google's names
   and addresses, which the Maps terms (§3.2.3) do not let us keep; only the place IDs in the
   database stay (they are exempt).
10. **Real-key check (owner).** On hochzeitslocation.ch (the server has `GOOGLE_MAPS_JS_KEY`), open
    one venue whose Google place has reviews and one whose place has none. Pick both from the
    report's Maps links before deleting the CSV, or later from the CMS card's "Auf Google Maps
    prüfen". Write down what each page shows: stars and count / a name alone / only the link
    "Bewertungen auf Google Maps ansehen". Nothing is built for the no-reviews case; if it shows a
    lone name, tell the PO, and that becomes a separate small cycle.

**Undo:** clear the ID in the CMS card. Google recommends refreshing place IDs older than 12 months: clear
the venue's ID and rerun steps 1, 3 and 5–7 (key, find, dry run, apply, unset and delete the key).
A confident row that later proves wrong is undone the same way: clear the ID in the CMS card, and
paste the right one if there is one. There is no cron.

**3. Retiring our own ratings: the production check before the drop.** #53 removes every reader
and writer of our own rating, rating highlights and reviews (CMS tab "Bewertungen", rating card,
public sections, listing cards, JSON-LD, the content format), but the columns
`venues.rating_score`, `venues.rating_count` and the tables `venue_rating_highlights` and
`venue_reviews` stay until a second commit drops them. That commit, `google-rating-drop`, waits on
its own branch for this check.

Run it **after** the release with #53 is deployed, because only then can nobody add a rating or a
review. In the main checkout, with `make up` running. The php image has no `psql`, so the
`database` service runs it; the connection string reaches the container by name only:

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT
  (SELECT count(*) FROM venues WHERE rating_score IS NOT NULL) AS rated_venues,
  (SELECT count(*) FROM venue_rating_highlights)              AS highlights,
  (SELECT count(*) FROM venue_reviews)                        AS reviews,
  (SELECT count(DISTINCT venue_id) FROM venue_reviews)        AS venues_with_reviews;
SQL
```

- **All four are 0:** nothing is lost. Tell the dev lead; `google-rating-drop` may land and go out
  with the next deploy.
- **Any is not 0:** look at the rows first, with the same command and this SQL:
  ```sql
  SELECT v.number, v.name, v.rating_score, v.rating_count FROM venues v WHERE v.rating_score IS NOT NULL ORDER BY v.number;
  SELECT v.number, r.first_name, r.reviewed_month FROM venue_reviews r JOIN venues v ON v.id = r.venue_id ORDER BY 1, 3;
  ```
  Then decide: (a) drop anyway, optionally after saving the rows to a git-ignored file first
  (`\copy` would write inside the container, so use `COPY … TO STDOUT` and redirect):
  ```sh
  docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql -q "$PROD_DATABASE_URL"' > content/owner/own-ratings-<date>.csv <<'SQL'
  COPY (SELECT v.number, v.name, v.rating_score, v.rating_count FROM venues v WHERE v.rating_score IS NOT NULL ORDER BY v.number) TO STDOUT WITH (FORMAT csv, HEADER);
  SQL
  ```
  (the same with the `venue_reviews` query for the reviews); or (b) keep the tables, and the drop
  commit does not land.
- **The drop must not be deployed until the owner has seen 0 rows or decided about the rows.**
  Neon's point-in-time restore (§Restore production) is the undo for an unwanted drop.

### CRM contacts switch (#55)

#55 makes the CRM's contacts the contact card of their Location (`crm_companies`), and couples
leave the CRM: an inquiry stays an Anfrage (`inquiries`, `crm_inquiry_links` and the `inquiry`
entries keep every row), but no couple is a contact any more. The contact pages, the contact list,
erase, the JSON export, the nightly couple purge and deal contacts are gone. One migration,
`Version20261105193544`, moves the data:

- couple contact rows are deleted;
- the e-mail is unique per Location (`uk_crm_contacts_company_email`), no longer across the CRM;
- a person is copied once onto a Location they belong on but are missing from (same e-mail, or
  same names when there is none): the person of a deal contact link (E6) onto the deal's
  Location, a person with entries on another Location (C6) onto that Location, and every active
  manager onto their venue's Location with the position "Location-Manager";
- a task on a contact moves to its Location; the tasks on nothing (F5, 18 staff to-dos written on
  the task list) stay exactly as they are;
- `crm_activity_contacts` and `crm_deal_contacts` are dropped, the one deal contact link of
  2026-11-05 included;
- `crm_contacts.kind`, `owner_id`, `crm_tasks.contact_id` and `crm_inquiry_links.contact_id` are
  dropped, and `crm_contacts.company_id` becomes NOT NULL: deleting a Location deletes its
  contacts.

The migration guards itself. It runs in one transaction: a failed precondition or postcondition
rolls the whole migration back, so production keeps the old schema and the old code.

**1. Before the deploy (read-only).** In the main checkout, with `make up` running, as in §Google
rating (#53) step 3. The guard counts are the migration's own queries, word for word, and the
labels are those of its `#55 pre:` lines in the deploy log:

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT 'A6 companies with 2+ venues' AS metric, (WITH cv AS (SELECT company_id, count(*) AS venues FROM crm_company_venues GROUP BY company_id) SELECT count(*) FROM cv WHERE venues > 1) AS n
UNION ALL SELECT 'V2 venues on 2+ companies', (SELECT count(*) FROM (SELECT venue_id FROM crm_company_venues GROUP BY venue_id HAVING count(*) > 1) x)
UNION ALL SELECT 'C4 non-couple contacts without a company', (SELECT count(*) FROM crm_contacts WHERE kind <> 'couple' AND company_id IS NULL)
UNION ALL SELECT 'C5 couples with a company', (SELECT count(*) FROM crm_contacts WHERE kind = 'couple' AND company_id IS NOT NULL)
UNION ALL SELECT 'D4 staff entries on a couple', (SELECT count(*) FROM crm_activities a WHERE a.type_code <> 'inquiry' AND EXISTS (SELECT 1 FROM crm_activity_contacts l JOIN crm_contacts p ON p.id = l.contact_id WHERE l.activity_id = a.id AND p.kind = 'couple'))
UNION ALL SELECT 'D6 inquiry entries with no company link', (SELECT count(*) FROM crm_activities a WHERE a.type_code = 'inquiry' AND NOT EXISTS (SELECT 1 FROM crm_activity_companies l WHERE l.activity_id = a.id))
UNION ALL SELECT 'E7 deal links to a couple', (SELECT count(*) FROM crm_deal_contacts dc JOIN crm_contacts p ON p.id = dc.contact_id WHERE p.kind = 'couple')
UNION ALL SELECT 'T-couple tasks on a couple', (SELECT count(*) FROM crm_tasks t JOIN crm_contacts p ON p.id = t.contact_id WHERE p.kind = 'couple')
UNION ALL SELECT 'X0 entries with no link before the switch', (SELECT count(*) FROM crm_activities a WHERE NOT EXISTS (SELECT 1 FROM crm_activity_companies l WHERE l.activity_id = a.id) AND NOT EXISTS (SELECT 1 FROM crm_activity_deals l WHERE l.activity_id = a.id) AND NOT EXISTS (SELECT 1 FROM crm_activity_contacts l WHERE l.activity_id = a.id))
UNION ALL SELECT 'C3 couples', (SELECT count(*) FROM crm_contacts WHERE kind = 'couple')
UNION ALL SELECT 'C6 non-couple contacts with entries on another company', (SELECT count(*) FROM crm_contacts p WHERE p.kind <> 'couple' AND EXISTS (SELECT 1 FROM crm_activity_contacts l JOIN crm_activity_companies lc ON lc.activity_id = l.activity_id WHERE l.contact_id = p.id AND lc.company_id IS DISTINCT FROM p.company_id))
UNION ALL SELECT 'E6 deal contact links', (SELECT count(*) FROM crm_deal_contacts)
UNION ALL SELECT 'F1 tasks on a company', (SELECT count(*) FROM crm_tasks WHERE company_id IS NOT NULL)
UNION ALL SELECT 'F2 tasks on a contact', (SELECT count(*) FROM crm_tasks WHERE contact_id IS NOT NULL)
UNION ALL SELECT 'F4 tasks on a deal', (SELECT count(*) FROM crm_tasks WHERE deal_id IS NOT NULL)
UNION ALL SELECT 'F5 tasks on nothing', (SELECT count(*) FROM crm_tasks WHERE num_nonnulls(company_id, contact_id, deal_id) = 0)
UNION ALL SELECT 'I1 active manager access rows', (SELECT count(*) FROM portal_venue_access WHERE status = 'active')
UNION ALL SELECT 'I2 managers with a CRM contact of the same e-mail', (SELECT count(*) FROM portal_users u WHERE EXISTS (SELECT 1 FROM crm_contacts p WHERE p.email = u.email))
UNION ALL SELECT 'B2 venues without a company', (SELECT count(*) FROM venues v WHERE NOT EXISTS (SELECT 1 FROM crm_company_venues x WHERE x.venue_id = v.id))
UNION ALL SELECT 'inquiries', (SELECT count(*) FROM inquiries)
UNION ALL SELECT 'inquiry links', (SELECT count(*) FROM crm_inquiry_links)
UNION ALL SELECT 'inquiry entries', (SELECT count(*) FROM crm_activities WHERE type_code = 'inquiry')
UNION ALL SELECT 'entries', (SELECT count(*) FROM crm_activities)
UNION ALL SELECT 'tasks', (SELECT count(*) FROM crm_tasks)
UNION ALL SELECT 'non-couple contacts', (SELECT count(*) FROM crm_contacts WHERE kind <> 'couple')
UNION ALL SELECT 'audit rows', (SELECT count(*) FROM admin_audit_log);
SQL
```

Then name the rows the deploy will copy, and check where the tasks on nothing come from, with the
same command and this SQL:

```sql
-- E6: each deal contact link. on_deal_location false: the deploy copies the person onto the deal's Location.
SELECT d.name AS deal, c.name AS deal_location, p.first_name, p.last_name, p.email, p.company_id = d.company_id AS on_deal_location
FROM crm_deal_contacts dc
JOIN crm_deals d ON d.id = dc.deal_id
JOIN crm_companies c ON c.id = d.company_id
JOIN crm_contacts p ON p.id = dc.contact_id;
-- C6: each person with entries on another Location, and that Location. The deploy copies the person there.
SELECT DISTINCT p.first_name, p.last_name, p.email, own.name AS own_location, other.name AS other_location
FROM crm_contacts p
JOIN crm_activity_contacts l ON l.contact_id = p.id
JOIN crm_activity_companies lc ON lc.activity_id = l.activity_id
JOIN crm_companies other ON other.id = lc.company_id
LEFT JOIN crm_companies own ON own.id = p.company_id
WHERE p.kind <> 'couple' AND lc.company_id IS DISTINCT FROM p.company_id;
-- I1: each active manager and their venue's Location. already_there false: the deploy adds them as "Location-Manager".
SELECT u.email, c.name AS location, EXISTS (SELECT 1 FROM crm_contacts p WHERE p.company_id = cv.company_id AND p.email = u.email) AS already_there
FROM portal_venue_access a
JOIN portal_users u ON u.id = a.portal_user_id
JOIN crm_company_venues cv ON cv.venue_id = a.venue_id
JOIN crm_companies c ON c.id = cv.company_id
WHERE a.status = 'active';
-- F5: where the tasks on nothing come from. Expected: one row, on_kind empty, count = F5.
SELECT a.changes->>'on' AS on_kind, count(*)
FROM crm_tasks t
JOIN admin_audit_log a ON a.subject_type = 'task' AND a.subject_id = t.id::text AND a.command = 'App\Crm\Command\CreateTask'
WHERE num_nonnulls(t.company_id, t.contact_id, t.deal_id) = 0
GROUP BY 1;
SELECT count(*) AS f5_written_by_staff FROM crm_tasks WHERE num_nonnulls(company_id, contact_id, deal_id) = 0 AND created_by_id IS NOT NULL;
```

Expected on 2026-11-05 (the owner's counts on Neon). The first eight rows
are the guards: any of them above 0 stops the deploy.

| Row | Expected | Above the expected value |
|---|---|---|
| A6 companies with 2+ venues | 0 | Stops the deploy. Tell the lead: that Location must be split first (#56's business) |
| V2 venues on 2+ companies | 0 (a unique key forbids it) | Stops the deploy. Tell the lead |
| C4 non-couple contacts without a company | 0 | Stops the deploy. Staff attach those people to a Location or delete them in the old contact list, then deploy again |
| C5 couples with a company | 0 | Stops the deploy. Tell the lead: deleting those couples would delete staff work |
| D4 staff entries on a couple | 0 | Same as C5 |
| D6 inquiry entries with no company link | 0 | Stops the deploy. Tell the lead: those Anfrage entries would be left with no link |
| E7 deal links to a couple | 0 | Same as C5 |
| T-couple tasks on a couple | 0 | Same as C5 |
| X0 entries with no link before the switch | 0 (not measured on 2026-11-05) | Stops the deploy: the switch deletes no entry unseen. Stop and tell the owner |
| C3 couples | 0 | Never stops it: the deploy deletes those couples, their Anfragen stay |
| C6 non-couple contacts with entries on another company | 1 | More people are copied. The second query names them |
| E6 deal contact links | 1 | More links are dropped, each person copied onto the deal's Location if missing there. The first query names them |
| F1, F2, F4 tasks on a company, contact, deal | 0, 0, 0 | F2 above 0: those tasks move to the contact's Location |
| F5 tasks on nothing | 18 | Staff wrote more to-dos; they stay untouched |
| I1 active manager access rows | 3 | More managers; each gets a row on their Location unless already there (third query) |
| I2 managers with a CRM contact of the same e-mail | 1 | Informational |
| B2 venues without a company | 0 | A manager of such a venue gets no row; staff link the venue to a Location first |
| inquiries, inquiry links, inquiry entries | not measured | Must stay unchanged by the deploy |
| entries | 1204 | Must stay unchanged by the deploy |
| tasks, non-couple contacts | 18, 1255 | The postconditions start from these |
| audit rows | not measured (1505 on a company, 1 on a contact) | Must stay unchanged by the deploy |

The F5 query should give one row, `on_kind` empty, with the F5 count, and `f5_written_by_staff`
the same count. Another result does not stop the deploy (the migration leaves those tasks alone);
tell the lead.

`SELECT version();` must start with `PostgreSQL 18`: the copies use `uuidv7()`, the first
PostgreSQL 18 function a deployed migration calls. On an older server the migration stops with
`function uuidv7() does not exist` and changes nothing.

**2. What the deploy prints.**

- **Every guard 0:** the deploy goes on. Its log shows the `#55 pre:` lines with the numbers above,
  for example `[notice] #55 pre: C6 non-couple contacts with entries on another company = 1`.
- **A guard above 0:** the migration aborts with one message that names every failing row, for
  example
  `#55 precondition failed: C4 = 2 (non-couple contacts without a company); D4 = 1 (staff entries on a couple). See docs/operations.md "CRM contacts switch (#55)".`,
  then `bin/deploy` says `the migration failed, the app is unchanged`. Nothing of #55 has
  changed: the old code serves on the old schema. Migrations before #55 in the same release stay
  applied, as always. Do what the table says for the named rows, tell the lead, and deploy again.
- **A postcondition fails:** `#55 postcondition failed: <check>: expected <n>, got <m>[; <check>: …]. Nothing was changed. See docs/operations.md "CRM contacts switch (#55)".`
  The migration did not do what it promised on this data. Same state as above; tell the lead, do
  not retry. Concurrent traffic cannot cause it: before its first count the migration locks every
  table it counts against writers (`LOCKED`, SHARE ROW EXCLUSIVE mode), so a guest inquiry or a staff or
  `/konto` action sent meanwhile waits the second the migration takes.
- **`canceling statement due to lock timeout`:** a query held one of those tables for 15 s, so
  the migration gave up before changing anything. Same state as above; deploy again at a quieter
  moment.

**3. The deploy window.** This migration is the one exception to "migrations are additive"
(§Deploy and purge, step 3): it drops tables and columns the old code still reads. For the seconds
between the migration and the sync, the old code meets the new schema: CRM pages can fail, and an
inquiry sent then is saved but not ingested. Deploy on a quiet evening. A manager confirmed in that
window gets no row on their Location: staff add the row on the Location's contact card, or remove
and add the manager on the panel.

**4. After the deploy.** In the app directory over SSH, ingest whatever the window missed (the
night's `cron-daily` would do it too):

```sh
/usr/local/php85/bin/php bin/console app:crm:backfill-inquiries
```

Then, read-only, from the main checkout as in step 1 (this query reads `crm_company_venues`, so
it only works before #56; after #56, use the checks of §CRM one Eintrag per Location (#56)):

```sql
SELECT 'migration head' AS metric, (SELECT max(version) FROM doctrine_migration_versions) AS n
UNION ALL SELECT 'contacts', (SELECT count(*) FROM crm_contacts)::text
UNION ALL SELECT 'contacts without a Location', (SELECT count(*) FROM crm_contacts WHERE company_id IS NULL)::text
UNION ALL SELECT 'contacts with position Location-Manager', (SELECT count(*) FROM crm_contacts WHERE position = 'Location-Manager')::text
UNION ALL SELECT 'active managers missing on their Location', (SELECT count(*) FROM portal_venue_access a JOIN crm_company_venues cv ON cv.venue_id = a.venue_id JOIN portal_users u ON u.id = a.portal_user_id WHERE a.status = 'active' AND NOT EXISTS (SELECT 1 FROM crm_contacts p WHERE p.company_id = cv.company_id AND p.email = u.email))::text
UNION ALL SELECT 'tasks', (SELECT count(*) FROM crm_tasks)::text
UNION ALL SELECT 'tasks on nothing', (SELECT count(*) FROM crm_tasks WHERE num_nonnulls(company_id, deal_id) = 0)::text
UNION ALL SELECT 'entries', (SELECT count(*) FROM crm_activities)::text
UNION ALL SELECT 'entries with no link', (SELECT count(*) FROM crm_activities a WHERE NOT EXISTS (SELECT 1 FROM crm_activity_companies l WHERE l.activity_id = a.id) AND NOT EXISTS (SELECT 1 FROM crm_activity_deals l WHERE l.activity_id = a.id))::text
UNION ALL SELECT 'inquiries', (SELECT count(*) FROM inquiries)::text
UNION ALL SELECT 'inquiry links', (SELECT count(*) FROM crm_inquiry_links)::text
UNION ALL SELECT 'inquiry entries', (SELECT count(*) FROM crm_activities WHERE type_code = 'inquiry')::text
UNION ALL SELECT 'audit rows', (SELECT count(*) FROM admin_audit_log)::text
UNION ALL SELECT 'H1 audit rows on company', (SELECT count(*) FROM admin_audit_log WHERE subject_type = 'company')::text
UNION ALL SELECT 'H2 audit rows on contact', (SELECT count(*) FROM admin_audit_log WHERE subject_type = 'contact')::text
UNION ALL SELECT 'old tables left', (SELECT num_nonnulls(to_regclass('crm_activity_contacts'), to_regclass('crm_deal_contacts')))::text
UNION ALL SELECT 'old columns left', (SELECT count(*) FROM information_schema.columns WHERE (table_name, column_name) IN (('crm_contacts', 'kind'), ('crm_contacts', 'owner_id'), ('crm_tasks', 'contact_id'), ('crm_inquiry_links', 'contact_id')))::text
UNION ALL SELECT 'K2 Liechtenstein venues on a Location', (SELECT count(*) FROM venues v JOIN crm_company_venues x ON x.venue_id = v.id WHERE v.canton_code = 'li')::text;
```

| Row | Expected |
|---|---|
| migration head | `DoctrineMigrations\Version20261105193544` |
| contacts | `non-couple contacts` of the deploy log plus the copies: 1255 + 1 (C6) + 0–1 (E6) + 0–3 (managers), so 1256–1260 with the 2026-11-05 numbers. The step 1 queries say which copies to expect: E6 rows with `on_deal_location` false, the C6 rows, I1 rows with `already_there` false |
| contacts without a Location, active managers missing on their Location, entries with no link, old tables left, old columns left | 0 |
| contacts with position Location-Manager | at least the managers copied |
| tasks | `tasks` of the deploy log minus T-couple (18) |
| tasks on nothing | F5 of the deploy log (18) |
| entries | `entries` of the deploy log (1204): the switch deletes no entry |
| inquiries, inquiry links, inquiry entries, audit rows | as in the deploy log |
| H1, H2 audit rows on company, on contact | as before the deploy (1505 and 1 on 2026-11-05, plus staff edits since) |
| K2 Liechtenstein venues on a Location | 4 |

Finally, check that the E6 and C6 people from step 1 sit on both Locations now (put in the e-mails
the step 1 queries printed; an e-mail-less person: look them up by name on the Location's card):

```sql
SELECT c.name AS location, p.first_name, p.last_name, p.email, p.position
FROM crm_contacts p JOIN crm_companies c ON c.id = p.company_id
WHERE p.email IN ('<e6 e-mail>', '<c6 e-mail>')
ORDER BY p.email, c.name;
```

**Undo.** Revert the #55 commits on `main` and wait for CI. Then restore Neon to just before the
deploy (§Restore production) and run the deploy at once. The migration's `down()` restores the
schema only: the deleted couples, the entry and deal links, the moved tasks' contact, `kind` and
`owner_id` come back only from the restore. Reverting the code alone does not work: the old code
needs the old schema.

### CRM one Eintrag per Location (#56)

#56 moves the Location's Eintrag onto the Location: one migration, `Version20261105214935`, adds
`crm_companies.venue_id` (unique, `ON DELETE SET NULL`: deleting a venue frees its Location),
copies every row of `crm_company_venues` into it and drops that table. Staff now "Eintrag
zuordnen" on a Location without one and "Lösen" on a Location with one; a Location holds one
Eintrag at most. The Locations list gets the tabs "Alle / Mit Eintrag / Ohne Eintrag", and a new
deal takes its Location's Eintrag.

**Deploy #56 alone**, after #55 is live and step 4 of §CRM contacts switch (#55) passed. A deploy
runs each migration in its own transaction (there is no `--all-or-nothing`), so if #56's guard
stopped a deploy that also carried #55, #55's migration would stay applied under the old code.

The migration guards itself, in one transaction: a failed precondition or postcondition rolls it
back, so production keeps the old schema and the old code.

**1. Before the deploy (read-only).** In the main checkout, with `make up` running, as in §CRM
contacts switch (#55) step 1. The counts are the migration's own queries, word for word, and the
labels are those of its `#56 pre:` lines in the deploy log. #55 already proved the server is
PostgreSQL 18 (`down()` uses `uuidv7()`), so `SELECT version();` is not needed again.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT 'A6 companies with 2+ venues' AS metric, (WITH cv AS (SELECT company_id, count(*) AS venues FROM crm_company_venues GROUP BY company_id) SELECT count(*) FROM cv WHERE venues > 1) AS n
UNION ALL SELECT 'V2 venues on 2+ companies', (SELECT count(*) FROM (SELECT venue_id FROM crm_company_venues GROUP BY venue_id HAVING count(*) > 1) x)
UNION ALL SELECT 'A1 companies', (SELECT count(*) FROM crm_companies)
UNION ALL SELECT 'A5 companies with a venue', (SELECT count(DISTINCT company_id) FROM crm_company_venues)
UNION ALL SELECT 'links', (SELECT count(*) FROM crm_company_venues)
UNION ALL SELECT 'B1 venues', (SELECT count(*) FROM venues)
UNION ALL SELECT 'B2 venues without a company', (SELECT count(*) FROM venues v WHERE NOT EXISTS (SELECT 1 FROM crm_company_venues x WHERE x.venue_id = v.id))
UNION ALL SELECT 'K2 Liechtenstein venues on a company', (SELECT count(*) FROM crm_company_venues x JOIN venues v ON v.id = x.venue_id WHERE v.canton_code = 'li');
SQL
```

Expected on 2026-11-05 (the owner's counts on Neon; #55 neither adds nor removes a Location or a
link). The first two rows are the guards: either above 0 stops the deploy.

| Row | Expected | Above the expected value |
|---|---|---|
| A6 companies with 2+ venues | 0 | Stops the deploy. List them with the query below; staff "lösen" the extra Einträge on the old card and give each its own Location with "Location anlegen" on the venue's CRM panel, then deploy again |
| V2 venues on 2+ companies | 0 (a unique key forbids it) | Stops the deploy. Tell the lead |
| A1 companies | 1499 | Locations staff created since. Informational; the postconditions start from the live value |
| A5 companies with a venue, links | 249, 249 | Equal while A6 is 0. More: staff linked venues since |
| B1 venues | 249 | More venues since; informational |
| B2 venues without a company | 0 | A venue without a Location stays without one |
| K2 Liechtenstein venues on a company | 4 | Must stay the same after the deploy |

```sql
-- A6 above 0: the Locations holding 2 or more Einträge.
SELECT c.id, c.name, count(*) FROM crm_company_venues l JOIN crm_companies c ON c.id = l.company_id GROUP BY c.id, c.name HAVING count(*) > 1;
```

**2. What the deploy prints.**

- **Both guards 0:** the deploy goes on. Its log shows the `#56 pre:` lines with the numbers
  above, for example `[notice] #56 pre: links = 249`.
- **A guard above 0:** the migration aborts with one message that names every failing row, for
  example
  `#56 precondition failed: A6 = 1 (companies with 2+ venues). Nothing was changed. See docs/operations.md "CRM one Eintrag per Location (#56)".`,
  then `bin/deploy` says `the migration failed, the app is unchanged`. The old code serves on the
  old schema. Do what the table says, tell the lead, and deploy again.
- **A postcondition fails:** `#56 postcondition failed: <check>: expected <n>, got <m>[; <check>: …]. Nothing was changed. See docs/operations.md "CRM one Eintrag per Location (#56)".`
  The checks are `P-links` (Locations with an Eintrag = links), `P-copied` (every link copied
  exactly), `P-companies` (A1), `P-venues` (B1), `P-B2` and `P-K2`. Same state as above; tell the
  lead, do not retry. Concurrent traffic cannot cause it: before its first count the migration
  locks `crm_companies`, `crm_company_venues` and `venues` against writers (SHARE ROW EXCLUSIVE
  mode), so a staff action sent meanwhile waits the second the migration takes.
- **`canceling statement due to lock timeout`:** a query held one of those tables for 15 s, so
  the migration gave up before changing anything. The first lock lets readers through, but the
  later `ALTER TABLE` and `DROP TABLE` take ACCESS EXCLUSIVE on `crm_companies` and on the public
  `venues` table (the dropped link table's FKs point at both), so a long reader (a cron, a slow
  query) can cause it too. Public venue pages wait while those statements run, normally well
  under a second, at most 15 s. Same state as above; deploy again at a quieter moment.

**3. The deploy window.** The second exception to "migrations are additive" (§Deploy and purge,
step 3): the migration drops `crm_company_venues`, which the old code still reads. For the seconds
between the migration and the sync:

- CRM pages and the venue editor's CRM panel answer 500;
- an inquiry sent then is saved but not ingested (step 4 ingests it, or the night's `cron-daily`);
- a manager confirmed then gets no row on their Location: staff remove and add the manager on the
  panel;
- a venue first published then gets no "Rechnung stellen" task: `CreateInvoiceTaskListener` logs
  it and never retries, so staff add the task by hand.

Deploy on a quiet evening.

**4. After the deploy.** In the app directory over SSH, ingest whatever the window missed:

```sh
/usr/local/php85/bin/php bin/console app:crm:backfill-inquiries
```

Then, read-only, from the main checkout as in step 1:

```sql
SELECT 'migration head' AS metric, (SELECT max(version) FROM doctrine_migration_versions) AS n
UNION ALL SELECT 'locations', (SELECT count(*) FROM crm_companies)::text
UNION ALL SELECT 'with an Eintrag', (SELECT count(*) FROM crm_companies WHERE venue_id IS NOT NULL)::text
UNION ALL SELECT 'venues without a Location', (SELECT count(*) FROM venues v WHERE NOT EXISTS (SELECT 1 FROM crm_companies c WHERE c.venue_id = v.id))::text
UNION ALL SELECT 'Liechtenstein Einträge', (SELECT count(*) FROM crm_companies c JOIN venues v ON v.id = c.venue_id WHERE v.canton_code = 'li')::text
UNION ALL SELECT 'link table left', (to_regclass('crm_company_venues') IS NOT NULL)::text;
```

A Location with 2 or more Einträge is impossible now (`uk_crm_companies_venue_id` is one venue
per Location row), so it is not queried.

| Row | Expected |
|---|---|
| migration head | `DoctrineMigrations\Version20261105214935` |
| locations | A1 of the deploy log (1499 + Locations created since) |
| with an Eintrag | `links` of the deploy log (249) |
| venues without a Location | B2 of the deploy log (0) |
| Liechtenstein Einträge | K2 of the deploy log (4) |
| link table left | `false` |

**Undo.** Revert the #56 commits on `main` and wait for CI. Then restore Neon to just before the
deploy (§Restore production) and deploy at once. Reverting the code alone fails: the old code needs
`crm_company_venues`. `down()` is complete (every Eintrag comes back as a link row, with new ids and
timestamps), so the lead may instead run, in the app directory before deploying the revert,

```sh
/usr/local/php85/bin/php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20261105214935' --down --no-interaction
```

which keeps the writes made since the deploy.

### URL move (#64)

#64 moves the venue pages from `/hochzeitslocation/<slug>` to `/location/<slug>`: the page, its
`.md` twin, `/telefon` and the inquiry POST `/anfrage`. The near-me page moves from
`/hochzeitslocation-in-meiner-naehe` to `/in-meiner-naehe`. Each old path answers a permanent
redirect to the new one. There is no migration and no new `.env.local` variable, and
`public/.htaccess` is unchanged. A deploy ends with `app:http-cache:clear` (§Deploy and purge,
step 5), so no page cached before the deploy keeps a link to an old path.

**After the deploy**, check both redirects from the canonical origin, with the slug of a published
venue:

```sh
curl -sI https://hochzeitslocation.ch/hochzeitslocation/<slug>
curl -sI https://hochzeitslocation.ch/hochzeitslocation-in-meiner-naehe
```

Expect one 301 each, the first with `location: /location/<slug>`, the second with
`location: /in-meiner-naehe`. A slug the venue had earlier also answers one 301, straight to
`/location/<current slug>`. An unknown slug answers 404 and an unpublished venue 410. The venue
redirects drop the query, the near-me redirect keeps it. The old inquiry POST answers 308, not 301,
so a form sent from a page opened before the deploy keeps its method and its fields.

**`www` or `http` plus an old path takes two hops.** `public/.htaccess` first redirects host and
scheme to `https://hochzeitslocation.ch` and keeps the old path, then the app redirects the path:

```sh
curl -sIL http://www.hochzeitslocation.ch/hochzeitslocation/<slug> | grep -i '^location:'
```

Expect two lines: `https://hochzeitslocation.ch/hochzeitslocation/<slug>`, then `/location/<slug>`.

**`DEFAULT_URI`.** Canonical links and sitemap entries take their host from it. On the server:

```sh
grep -n '^DEFAULT_URI=' ~/www/hochzeitslocation.ch/.env.local
```

Expect exactly one line. After the line number it reads exactly
`DEFAULT_URI=https://hochzeitslocation.ch`: no `www`, no trailing slash. With any other result,
correct `.env.local` (§`.env.local`), run `sh bin/deploy check`, then run the `purge` action.

### Regions (#60)

#60 adds the 37 regions of the site (10 hubs, 27 areas) and the regions of each venue. A region
has a rule: cantons, municipalities by their BFS number, circles around a point. A venue is in
every region whose rule matches its canton, its town or its coordinates, and in the regions staff
state for it in the CMS card "Regionen". The venue page shows them since #69 and the region
landing pages list them since #66. One migration, `Version20261212171808`:

- creates `regions` and fills it with the 37 regions and their rules;
- creates `venue_regions` and leaves it empty.

The migration is additive (§Deploy and purge, step 3): it re-keys, changes and deletes nothing
that exists, and the old code reads neither table. So there is no count query before the deploy
and no deploy window.

**1. What the deploy runs.** After the towns import, `bin/deploy` runs
`app:venues:recompute-regions`, which writes each venue's regions into `venue_regions`. Its one
line is in the deploy log:

```text
Venues: <n>. Changed: <n>, unchanged: <n>, without a region: <n>.
```

- `Changed` counts the venues whose rows it wrote. A venue whose regions stay the same is not
  written, so the command is safe to repeat: every later deploy runs it again, and a second run
  right after the first prints `Changed: 0`.
- `without a region` counts the venues no rule matches, for example a venue with no canton, no
  town and no coordinates. It never fails the deploy; step 3 names the published venues whose
  place has a gap.
- A second line, `Locked primary region no longer matches, proposal applied: #12, #40`, comes only
  when a venue's primary region was fixed by staff and the venue is no longer in that region. The
  command then takes the proposed primary region. Staff look at the venues named, in the card
  "Regionen". Without that line there was no such venue.

**2. When the deploy log says `files are live but the region recomputation failed`.** The new
version is live and old pages are cached, because the deploy stopped before the HTTP cache clear:
the state of the towns-import row in [When a deploy fails](#when-a-deploy-fails), where this
message has its own row. Run the command the log prints, over SSH, then run the `purge` action:

```sh
cd ~/www/hochzeitslocation.ch && /usr/local/php85/bin/php bin/console app:venues:recompute-regions
```

If the command fails again, read its error: it is the one the deploy log shows above that message.
Fix on `main` and deploy again. Until then the site serves; `venue_regions` is incomplete.

**3. After the deploy (read-only).** First the seed, from the main checkout with `make up`
running, as in §Google rating (#53) step 3:

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT count(*) FROM regions;
SQL
```

| Result | Meaning | What to do |
|---|---|---|
| 38 (37 before #93) | The seed is in | Nothing |
| `relation "regions" does not exist` | The migration did not run | Read the migration step of the deploy log, then [When a deploy fails](#when-a-deploy-fails) |
| Another figure | Regions were added or removed after the seed. This release has no screen that does it, so it is a later cycle's work or a hand-written statement | Tell the lead before changing anything |

Then, over SSH in the app directory. Neither command writes without its option:

```sh
/usr/local/php85/bin/php bin/console app:venues:recompute-regions --dry-run
/usr/local/php85/bin/php bin/console app:venues:report-place-gaps
```

The first prints `Dry run: Venues: <n>. Changed: <n>, unchanged: <n>, without a region: <n>.`

| Result | Meaning | What to do |
|---|---|---|
| `Changed: 0` | `venue_regions` is up to date with the rules | Nothing |
| `Changed:` above 0 | That many venues would get other regions: the deploy's run did not finish, or a rule or the towns changed since | Run it without `--dry-run` (step 5) |

The second prints three lists of published venues, each with its count in the heading, and always
exits 0. A count of 0 means that list has nothing to do. Staff correct every line in the CMS, in
the venue's card "Adresse & Lage"; a save there recomputes the venue's regions at once.

| Heading | A line | Meaning | What staff do |
|---|---|---|---|
| `Published venues without a town: <n>` | `#<number> <name>` | No municipality list can match the venue; its canton and its own coordinates still count | Choose the town |
| `Published venues without coordinates: <n>` | `#<number> <name> (<town>)`, or `(no town)` | A circle measures from the town centre instead of the venue; with `(no town)` no circle matches | Enter the coordinates, or choose "Ortsmitte übernehmen" (or step 4, for all of them at once) |
| `Published venues with coordinates outside their canton: <n>` | `#<number> <name>: canton <code>, nearest town <town> (<code>), <km> km`, or `…, no town within 20 km` | The town nearest to the pin lies in another canton, or no town is near it: the pin or the canton may be wrong. A venue close to a canton border can be listed and be right | Compare the pin with the address; correct the coordinates or the canton, or leave it |

**4. `--fill`, when the owner wants it.** This one writes:

```sh
/usr/local/php85/bin/php bin/console app:venues:report-place-gaps --fill
```

It gives every published venue that has a town and no coordinates the centre of its town, as
"Ortsmitte übernehmen" does, and the venue's regions follow. Each fill is a CMS save, with all
that a save brings:

- one audit row per venue, with the actor `console`;
- `cms_edited_at` is set, so a later folder import reports the venue as `cms_edited` and leaves it
  alone, its coordinates included (§Content import). A venue whose folder is still to bring its
  own coordinates should not be filled.

The three lists it prints first are the state before the fill. Its last line is
`Filled from the town centre: <n>. Not fillable (no town): <n>. Failed: <n>.`

| Result | Meaning | What to do |
|---|---|---|
| `Failed: 0`, exit 0 | Every venue with a town has coordinates now | Run it once more without `--fill`: the second list holds only `(no town)` lines, or none |
| `Failed:` above 0, exit 1 | Each failed venue has a line `#<number>: <reason>` above the last line, for example a staff save of that venue during the run. The others are filled | Run it again: it fills what is left |
| `Not fillable (no town):` above 0 | Those venues have no town to take a centre from | Staff choose the town first (step 3) |

**5. Recompute by hand.** A rule changes only through a migration (this release has no screen for
it), and the deploy that brings the migration recomputes. By hand, over SSH in the app directory,
after a rule was changed in any other way or when the dry run of step 3 says so:

```sh
/usr/local/php85/bin/php bin/console app:venues:recompute-regions
```

Its output is that of step 1. It needs no `purge` action: since #66 a run that changed a set or
added "Am See" purges the listings itself, which empties the whole HTTP cache.
The regions staff stated for a venue stay; a primary region staff fixed stays as long as the venue
is still in it.

**6. Once a year: the BFS numbers.** Municipalities merge on 1 January, and a rule's municipality
list holds BFS numbers. After an update of `data/geo/towns.csv`, run `make test`:

- **`RegionSeedTest` passes:** every seeded number still has a row in `towns`. Nothing to do.
- **`RegionSeedTest` fails:** it names every seeded number that vanished in a merger. Replace each
  in `data/geo/regions/seed.json` by its successor from the BFS directory, and write a migration
  that updates the rule of each region concerned. The next deploy imports the towns and
  recomputes. Sources and method: `data/geo/regions/SOURCE.md`, §Yearly check.

**Undo.** As in §Going back: revert the #60 commits on `main`, let CI pass, deploy. The migration
is not reverted and need not be: the previous release has no code and no command that reads
`regions` or `venue_regions`, and its `bin/deploy` does not run the recomputation. The two tables
stay, with what staff stated in them, for the day #60 comes back. The migration's `down()` drops
both tables; nothing in production calls it.

### Region Zentralschweiz (#93)

#93 adds the region Zentralschweiz (LU, UR, SZ, OW, NW, ZG), its landing page `/zentralschweiz`
and the column `regions.aliases`, further names under which the home search suggests a region
("Innerschweiz"). One migration, `Version20261231132102`, additive (§Deploy and purge, step 3).

`venue_regions` fills in the same deploy: `bin/deploy` always runs
`app:venues:recompute-regions`, so there is no manual step. Until the deploy reaches it,
`/zentralschweiz` lists no venue. The region is a further one for each venue and is meant to be the
primary region of none; the two counts below check that.

**1. Before the deploy (read-only).** From the main checkout with `make up` running, as in
§Regions (#60) step 3:

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT 'slug already taken' AS metric,
       (SELECT count(*) FROM regions WHERE slug = 'zentralschweiz')
     + (SELECT count(*) FROM landing_pages WHERE slug = 'zentralschweiz') AS n
UNION ALL
SELECT 'venues that would change their primary region', count(*)
FROM venues v
WHERE v.canton_code IN ('lu', 'ur', 'sz', 'ow', 'nw', 'zg')
  AND NOT EXISTS (
      SELECT 1 FROM venue_regions vr JOIN regions r ON r.id = vr.region_id
      WHERE vr.venue_id = v.id AND vr.is_primary
        AND (vr.primary_locked OR r.type = 'area' OR r.slug = 'vierwaldstaettersee')
  );
SQL
```

| Row | Result | Meaning | What to do |
|---|---|---|---|
| slug already taken | 0 | The slug is free | Nothing |
| | above 0 | Staff created the region or the page in the CMS; the migration would stop on the unique slug | Do not deploy, tell the lead |
| venues that would change their primary region | 0 | No primary region moves | Nothing |
| | above 0 | That many venues have no primary region yet, or theirs is another hub. They may get Zentralschweiz | Count again after the deploy (step 2) |

The second row assumes that the rule of the Vierwaldstättersee still lists its cantons and that its
name still sorts before "Zentralschweiz". The count after the deploy is the proof.

**2. After the deploy (read-only).** With the same `psql` call:

```sql
SELECT count(*) AS venues, count(*) FILTER (WHERE vr.is_primary) AS as_primary
FROM venue_regions vr JOIN regions r ON r.id = vr.region_id
WHERE r.slug = 'zentralschweiz';
```

| Result | Meaning | What to do |
|---|---|---|
| `as_primary` 0 | No venue has Zentralschweiz as its primary region | Nothing |
| `as_primary` above 0 | That many venues have it as their primary region now | Staff choose another one in the venue's card "Regionen" where they want it |
| `venues` 0 | The recomputation did not run | §Regions (#60) step 2 |
| `venues` 1 or 2 | The page answers, but stays `noindex` and out of the sitemap below 3 venues | Nothing |

**Undo.** As in §Going back: revert the #93 commit on `main`, let CI pass, deploy. The migration is
not reverted and need not be: the column and the rows may stay. The previous release then still
shows the region and its page, because it reads them from the tables; it does no harm.

### Venue kinds (#59)

#59 replaces the old Gebäude-Art group (39 codes, `term_group = 'building'`) by the 13 venue kinds.
Every venue gets one Haupt-Art (`venues.main_kind`) and up to three weitere Arten (terms of the
group `kind`). Two migrations, in this order:

- M1 `Version20261212161438` is additive: the columns `venues.main_kind` and
  `venues.apero_location`, the term groups `kind` and `style`, the setting `forest`.
- M2 `Version20261212204830` re-keys every venue, then deletes the old group from `venue_terms`
  and `taxonomy_terms`.

M2's rule for a venue: the Haupt-Art is the kind of its main old term; without a main one, the
kind of its old term with the lowest position; without any old term, `special`. Its other old
terms become weitere Arten, without the Haupt-Art and without `special`, three at most. A venue
with the old term `forest_hut` also gets the setting `countryside`. No Stil is derived.

M2 guards itself, in one transaction: a failed precondition or postcondition rolls it back. A
deploy runs each migration in its own transaction, so M1 stays applied when M2 stops. M1 is
additive, so the old code goes on serving.

**1. Before the deploy (read-only).** In the main checkout, with `make up` running, as in §CRM
one Eintrag per Location (#56) step 1. The query writes nothing. Its labels are those of M2's
`#59 pre:` lines in the deploy log, in the same order, except L1 and L2: M2 does not print them
(they were added to this runbook after M2 had landed, and a landed migration is not edited).

The query is not M2's own, word for word: M2 reads `venues.main_kind` and the group `kind`, which
production gets only with M1 in the same deploy. This query reads neither, so it runs on the
schema before the deploy. It prints 0 for G1 and G2 without counting them: both count venues that
have a main kind or a `kind` term, and a database without M1 cannot hold either. Every other row
is M2's count. On a development database with old terms its output was the same as M2's, line for
line.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
WITH m (code, kind) AS (VALUES
    ('bar_club', 'special'), ('farm_barn', 'farm_barn'), ('mountain_hut', 'mountain_lodge'), ('brewery_winery',
    'winery'), ('medieval_castle', 'castle'), ('cafe', 'special'), ('casino', 'special'), ('digital_venue',
    'special'), ('experience_creative', 'special'), ('event_hall', 'hall'), ('event_venue', 'special'),
    ('factory_hall', 'industrial_loft'), ('mobile_venue', 'special'), ('leisure_facility', 'special'),
    ('gallery_studio', 'special'), ('garden_greenhouse', 'garden_pavilion'), ('hangar_shipyard', 'special'),
    ('historic_site', 'special'), ('wedding_venue', 'special'), ('cave_fortress', 'special'), ('hotel', 'hotel'),
    ('cinema', 'special'), ('congress_centre', 'special'), ('cultural_centre', 'villa'), ('exhibition_hall',
    'special'), ('museum', 'special'), ('open_air', 'special'), ('party_room', 'special'), ('restaurant',
    'restaurant'), ('ship', 'ship'), ('castle', 'castle'), ('seminar_room', 'special'), ('meeting_room',
    'special'), ('theatre', 'special'), ('tram_train_bus', 'special'), ('villa', 'villa'), ('forest_hut',
    'restaurant'), ('tent', 'garden_pavilion'), ('guild_hall', 'special')
), main AS (
    SELECT v.id, b.code, b.kind, b.position
    FROM venues v
    LEFT JOIN LATERAL (
        SELECT m.code, m.kind, t.position
        FROM venue_terms vt
        JOIN taxonomy_terms t ON t.term_group = vt.term_group AND t.code = vt.term_code
        JOIN m ON m.code = vt.term_code
        WHERE vt.venue_id = v.id AND vt.term_group = 'building'
        ORDER BY vt.is_main DESC, t.position
        LIMIT 1
    ) b ON TRUE
)
SELECT label, n FROM (
    SELECT 1 AS ord, 0 AS pos, 'G1 venues with a building term and a main kind already' AS label, 0::bigint AS n
    UNION ALL SELECT 2, 0, 'G2 venues without a main kind that have a kind term already', 0
    UNION ALL SELECT 3, 0, 'G3 building codes outside the re-keying table', (SELECT count(*) FROM taxonomy_terms t WHERE t.term_group = 'building' AND NOT EXISTS (SELECT 1 FROM m WHERE m.code = t.code))
    UNION ALL SELECT 4, 0, 'R1 venues', (SELECT count(*) FROM venues)
    UNION ALL SELECT 5, 0, 'R2 venues without a building term', (SELECT count(*) FROM venues v WHERE NOT EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'building'))
    UNION ALL SELECT 6, 0, 'R3 venues whose main kind is special afterwards', (SELECT count(*) FROM main WHERE COALESCE(kind, 'special') = 'special')
    UNION ALL SELECT 7, 0, 'R4 published venues without a main building term', (SELECT count(*) FROM venues v WHERE v.status = 'published' AND NOT EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'building' AND x.is_main))
    UNION ALL SELECT 8, 0, 'R5 content_blocks rows under landing.building.%', (SELECT count(*) FROM content_blocks WHERE key LIKE 'landing.building.%')
    UNION ALL SELECT 9, 0, 'L1 venues that lose a fourth or later weitere Art', (SELECT count(*) FROM main WHERE (SELECT count(DISTINCT m.kind) FROM venue_terms x JOIN m ON m.code = x.term_code WHERE x.venue_id = main.id AND x.term_group = 'building' AND m.kind <> 'special' AND m.kind <> COALESCE(main.kind, 'special')) > 3)
    UNION ALL SELECT 10, 0, 'L2 venues that lose a non-main old term whose kind is special', (SELECT count(*) FROM main WHERE EXISTS (SELECT 1 FROM venue_terms x JOIN m ON m.code = x.term_code WHERE x.venue_id = main.id AND x.term_group = 'building' AND m.kind = 'special' AND x.term_code <> main.code))
    UNION ALL SELECT 11, position, 'main ' || code || ' -> ' || kind, count(*) FROM main WHERE code IS NOT NULL GROUP BY code, kind, position
) c
ORDER BY ord, pos;
SQL
```

No expected figure is written here: production's counts are known only when the owner has run the
query. The first three rows are the guards. Each must be 0; one above 0 aborts M2 in the deploy,
with nothing changed.

| Row | Must be | Meaning, and what to do |
|---|---|---|
| G1 venues with a building term and a main kind already | 0 | Printed, not counted (see above). Counted by the query "G1 and G2" below, once M1 is applied |
| G2 venues without a main kind that have a kind term already | 0 | As G1 |
| G3 building codes outside the re-keying table | 0 | Above 0: the old group holds a code M2's table does not know, so a row was added by hand. Do not deploy. List the group with the query "G3" below and tell the lead: M2 needs a kind for that code first |
| R1 venues | any | All venues, every status. Informational; a postcondition starts from the live value |
| R2 venues without a building term | any | Each of them gets `special` |
| R3 venues whose main kind is special afterwards | the owner decides | **The number to look at before deploying.** R2, plus the venues whose deciding old code has no kind of its own. The query "R3" below lists them. Staff give each its real Haupt-Art in the CMS afterwards, or cycle #68's import does. If the number is not acceptable, do not deploy and tell the lead |
| R4 published venues without a main building term | any | Published venues whose Haupt-Art does not come from a main old term: it comes from their old term with the lowest position, or it is `special`. Informational |
| R5 content_blocks rows under landing.building.% | any | Texts staff wrote for the old group's landing pages. They stay in the table and nothing reads them after the deploy (step 3) |
| L1 venues that lose a fourth or later weitere Art | the owner decides | Runbook only, M2 does not print it. Venues whose old terms give more than three weitere Arten besides the Haupt-Art: M2 keeps the first three in the old position order and drops the rest, with no abort. Neither `down()` nor anything else brings a dropped one back (only the restore). Above 0: staff add the lost kind by hand afterwards where it matters, or swap it for one of the three |
| L2 venues that lose a non-main old term whose kind is special | any | Runbook only, M2 does not print it. Venues with an old term besides the deciding one whose code maps to `special` (`party_room`, `wedding_venue`, …): M2 drops it, because `special` is never a weitere Art, and `down()` does not bring it back. Informational: such a code has no kind to keep |
| main `<code>` -> `<kind>` | any | One row per old code that decides the Haupt-Art of at least one venue, in the old position order. The sum of these rows plus R2 is R1. No such row: no venue has an old term |

```sql
-- R3: the venues whose main kind becomes special. deciding_code is NULL for a venue without an old term.
WITH m (code, kind) AS (VALUES
    ('bar_club', 'special'), ('farm_barn', 'farm_barn'), ('mountain_hut', 'mountain_lodge'), ('brewery_winery',
    'winery'), ('medieval_castle', 'castle'), ('cafe', 'special'), ('casino', 'special'), ('digital_venue',
    'special'), ('experience_creative', 'special'), ('event_hall', 'hall'), ('event_venue', 'special'),
    ('factory_hall', 'industrial_loft'), ('mobile_venue', 'special'), ('leisure_facility', 'special'),
    ('gallery_studio', 'special'), ('garden_greenhouse', 'garden_pavilion'), ('hangar_shipyard', 'special'),
    ('historic_site', 'special'), ('wedding_venue', 'special'), ('cave_fortress', 'special'), ('hotel', 'hotel'),
    ('cinema', 'special'), ('congress_centre', 'special'), ('cultural_centre', 'villa'), ('exhibition_hall',
    'special'), ('museum', 'special'), ('open_air', 'special'), ('party_room', 'special'), ('restaurant',
    'restaurant'), ('ship', 'ship'), ('castle', 'castle'), ('seminar_room', 'special'), ('meeting_room',
    'special'), ('theatre', 'special'), ('tram_train_bus', 'special'), ('villa', 'villa'), ('forest_hut',
    'restaurant'), ('tent', 'garden_pavilion'), ('guild_hall', 'special')
), main AS (
    SELECT v.id, b.code, b.kind, b.position
    FROM venues v
    LEFT JOIN LATERAL (
        SELECT m.code, m.kind, t.position
        FROM venue_terms vt
        JOIN taxonomy_terms t ON t.term_group = vt.term_group AND t.code = vt.term_code
        JOIN m ON m.code = vt.term_code
        WHERE vt.venue_id = v.id AND vt.term_group = 'building'
        ORDER BY vt.is_main DESC, t.position
        LIMIT 1
    ) b ON TRUE
)
SELECT v.number, v.name, v.status, main.code AS deciding_code FROM main JOIN venues v ON v.id = main.id WHERE COALESCE(main.kind, 'special') = 'special' ORDER BY v.number;
```

```sql
-- G3 above 0: the codes of the old group. A code that is not in the VALUES list of the first query is the one M2 refuses.
SELECT code, position FROM taxonomy_terms WHERE term_group = 'building' ORDER BY position;
```

```sql
-- G1 and G2, M2's own queries, word for word. They run only once M1 is applied, so after a deploy that M2 stopped.
-- Before that the answer is: column v.main_kind does not exist.
SELECT 'G1 venues with a building term and a main kind already' AS label, (SELECT count(*) FROM venues v WHERE v.main_kind IS NOT NULL AND EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'building')) AS n
UNION ALL SELECT 'G2 venues without a main kind that have a kind term already', (SELECT count(*) FROM venues v WHERE v.main_kind IS NULL AND EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'kind'));
```

**2. What the deploy prints.**

- **All three guards 0:** the deploy goes on. Its log shows these lines in this order, each after
  Doctrine's `[notice]`, then one `main` line per deciding old code:

  ```text
  #59 pre: G1 venues with a building term and a main kind already = <n>
  #59 pre: G2 venues without a main kind that have a kind term already = <n>
  #59 pre: G3 building codes outside the re-keying table = <n>
  #59 pre: R1 venues = <n>
  #59 pre: R2 venues without a building term = <n>
  #59 pre: R3 venues whose main kind is special afterwards = <n>
  #59 pre: R4 published venues without a main building term = <n>
  #59 pre: R5 content_blocks rows under landing.building.% = <n>
  #59 pre: main <code> -> <kind> = <n>
  ```

  The numbers are those of step 1, unless staff saved a venue in between. L1 and L2 of step 1 have
  no line here.
- **A guard above 0:** M2 aborts with one message that names every failing row, for example
  `#59 precondition failed: G3 = 1 (building codes outside the re-keying table). Nothing was changed. See docs/operations.md "Venue kinds (#59)".`,
  then `bin/deploy` says `the migration failed, the app is unchanged`. "Nothing was changed" is
  M2's: M1 is applied and stays, and the old code serves. For G3, do what the table says. G1 or
  G2 above 0 means a venue holds a main kind or a `kind` term next to its old terms. Neither M1
  nor the old code writes one, so it is a hand-written statement; M2 overwrites nothing. Tell the
  lead, and do not deploy again before the row is 0.
- **A postcondition fails:** `#59 postcondition failed: <check>: expected <n>, got <m>[; <check>: …]. Nothing was changed. See docs/operations.md "Venue kinds (#59)".`
  The checks are `P-venues` (R1), `P-main` (0 venues without a main kind), `P-special` (venues
  with the main kind `special` = R3), `P-kinds` (0 venues with more than three `kind` terms),
  `P-kind-is-main` (0 `kind` terms equal to the venue's main kind), `P-venue-terms` and `P-terms`
  (0 rows of the old group left in `venue_terms` and in `taxonomy_terms`). Same state as above;
  tell the lead, do not retry. Concurrent traffic cannot cause it: before its first count M2
  locks `venues`, `venue_terms` and `taxonomy_terms` against writers (SHARE ROW EXCLUSIVE mode),
  so a staff save sent meanwhile waits the second the migration takes.
- **`canceling statement due to lock timeout`:** a query held one of those tables for 15 s, so M2
  gave up before changing anything. The first lock lets readers through, but the later
  `ALTER TABLE` takes ACCESS EXCLUSIVE on `taxonomy_terms`, so a long reader can cause it too.
  Same state as above; deploy again at a quieter moment.

A note on the deploy window: M2 is not additive (§Deploy and purge, step 3, names it among the
exceptions). For the seconds between M2 and the sync the old code runs on the re-keyed data: it finds no
term of the old group and does not know the group `kind`, so a venue page that is not in the HTTP
cache can answer 500. This is read from the code, not rehearsed. Deploy on a quiet evening.

**3. After the deploy (read-only).** From the main checkout, as in step 1:

```sql
SELECT 'M2 applied' AS metric, (SELECT count(*) FROM doctrine_migration_versions WHERE version = 'DoctrineMigrations\Version20261212204830') AS n
UNION ALL SELECT 'old group rows in venue_terms', (SELECT count(*) FROM venue_terms WHERE term_group = 'building')
UNION ALL SELECT 'old group rows in taxonomy_terms', (SELECT count(*) FROM taxonomy_terms WHERE term_group = 'building')
UNION ALL SELECT 'published venues without a main kind', (SELECT count(*) FROM venues WHERE status = 'published' AND main_kind IS NULL)
UNION ALL SELECT 'venues without a main kind', (SELECT count(*) FROM venues WHERE main_kind IS NULL)
UNION ALL SELECT 'venues with the main kind special', (SELECT count(*) FROM venues WHERE main_kind = 'special')
UNION ALL SELECT 'content_blocks rows under landing.building.%', (SELECT count(*) FROM content_blocks WHERE key LIKE 'landing.building.%');
```

| Row | Expected | Otherwise |
|---|---|---|
| M2 applied | 1 | 0: M2 did not run. Read the migration step of the deploy log (step 2) |
| old group rows in venue_terms | 0 | Tell the lead: no code can read such a row |
| old group rows in taxonomy_terms | 0 | As above |
| published venues without a main kind | 0 | Tell the lead: the CMS and the import refuse to publish a venue without a Haupt-Art, so it is a hand-written statement |
| venues without a main kind | 0 right after the deploy | Above 0 later: drafts created since. A draft may have no Haupt-Art |
| venues with the main kind special | R3 of the deploy log | Lower later, as staff or #68 give these venues their real Haupt-Art |
| content_blocks rows under landing.building.% | R5 of the deploy log | See below |

- **The rows under `landing.building.%`** are left in place and never read. Do not delete them by
  hand: #66's second migration deletes every `landing.%` row (§Landing pages (#66)).
- **The old landing pages:** since #66 `/hochzeitslocations/<old-slug>` answers one 301, to the
  kind's page or to `/locations?kind[0]=<kind>`. The deploy cleared the HTTP cache, so no `purge`
  is needed.
- **The R3 list** of step 1 is the work list: each of those venues shows `special` as its
  Haupt-Art until staff choose another in the CMS.

**Undo.** Revert the #59 commits on `main` and wait for CI. Then restore Neon to just before the
deploy (§Restore production) and deploy at once. Only the restore brings back every venue's exact
old terms; the writes made since the deploy are lost with it. Reverting the code alone fails: the
old code needs the old group's rows and does not know the group `kind`.

M2's `down()` is not complete. It restores the vocabulary exactly (the 39 rows with their
positions, and the CHECK with the old group). It gives every venue one old term per kind, the
Haupt-Art as the main term, then deletes the venues' `kind` terms and sets every `main_kind` to
NULL. It cannot restore:

- an old code that shared its kind with another. `tent`, `medieval_castle`, `forest_hut` and
  `cultural_centre` come back as `garden_greenhouse`, `castle`, `restaurant` and `villa`. The 23
  codes besides `experience_creative` that became `special` come back as `experience_creative`
  only when the code was the venue's main term (the one that decided its Haupt-Art). Such a code
  among the venue's other old terms was dropped by M2 and does not come back at all (L2 of step 1);
- a fourth and later weitere Art, which M2 cut (L1 of step 1);
- which venue had no old term at all: it comes back with `experience_creative` as its main term;
- the kind `monastery_chapel`, set in the CMS since the deploy: it comes back as
  `experience_creative`;
- and it does not remove the `countryside` terms M2 added.

So the lead takes `down()` only when the writes made since the deploy count for more than the
exact old terms. In the app directory, before deploying the revert:

```sh
/usr/local/php85/bin/php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20261212204830' --down --no-interaction
```

This path is not rehearsed. Two things are read from the code only. Between `down()` and the sync
of the revert the new code runs on rows of the old group, which it does not know (the deploy
window in reverse). And M1 stays applied: a Stil saved since the deploy stays in `venue_terms`,
and the reverted code does not know the group `style`. M1's `down()` (`Version20261212161438`, the
same command) deletes those terms and drops `main_kind` and `apero_location`; it runs after M2's.

### Landing pages (#66)

#66 puts every landing page into one table, `landing_pages`: the 52 pages of «Seitenstruktur» at
their short URLs (`/zuerich`, `/schloss`, `/zuerich/hochzeitssaal`). The texts staff wrote for
v1's canton, town and kind pages lived in `content_blocks` under `landing.%`; they move into the
pages where a page takes them, and every row under `landing.%` is deleted. Two migrations, in this
order:

- M1 `Version20261212234056` is additive: it creates `landing_pages` and seeds the 52 pages, their
  texts empty. The old code does not read the table.
- M2 `Version20261213024154` carries the old texts over, then deletes every `content_blocks` row
  under `landing.%`.

M2's rule: only German rows (`de`) are carried. `landing.canton.<code>.<field>` goes to the region
page whose region's rule is exactly that one canton, with no municipalities and no circles: twelve
cantons have such a page (ag, bl, gr, li, lu, sh, so, sz, tg, ti, zg, zh). A canton inside a larger
rule (sg, for example, is part of Ostschweiz) has none. `landing.kind.<kind>.<field>` goes to the
kind's page for the eight kinds that have one (hall → `hochzeitssaal`, farm_barn →
`bauernhof-scheune`, castle → `schloss`, restaurant, winery → `weingut`, villa, ship → `schiff`,
special → `besondere-locations`); hotel, industrial_loft, garden_pavilion, mountain_lodge and
monastery_chapel have no page and carry nothing. The fields `intro`, `title` and `description`
become the page's `intro`, `title` and `meta_description`, trimmed, and only into a field that is
still empty; a blank text is skipped.
Town texts, `landing.building.%` (left by #59) and every other row are deleted without a copy.

M2 guards itself, in one transaction: a failed precondition or postcondition rolls it back. A
deploy runs each migration in its own transaction, so M1 stays applied when M2 stops. M1 is
additive, so the old code goes on serving.

**1. Before the deploy (read-only).** In the main checkout, with `make up` running, as in §CRM
one Eintrag per Location (#56) step 1. The query writes nothing. Its labels are those of M2's
`#66 pre:` lines in the deploy log, in the same order; it lists, per label, the rows carried and
the rows not carried, with the reason.

The query is not M2's own, word for word: M2 finds a canton's page through `landing_pages` and
`regions`, and production gets `landing_pages` only with M1 in the same deploy. This query names
the twelve cantons and the eight kinds instead, as M1's seed and #60's region rules give them. If
staff changed a region's cantons in the CMS since #60, M2 follows the live rule and its `carried`
figure can differ from this one. Before the deploy every page field is empty, so "only into an
empty field" removes nothing here. On a database with test rows its figures were M2's, label for
label.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT label, outcome, rows FROM (
    WITH canton (code, page) AS (VALUES
        ('ag', 'aargau'), ('bl', 'baselland'), ('gr', 'graubuenden'), ('li', 'liechtenstein'), ('lu', 'luzern'),
        ('sh', 'schaffhausen'), ('so', 'solothurn'), ('sz', 'schwyz'), ('tg', 'thurgau'), ('ti', 'tessin'),
        ('zg', 'zug'), ('zh', 'zuerich')
    ), kind (code, page) AS (VALUES
        ('hall', 'hochzeitssaal'), ('farm_barn', 'bauernhof-scheune'), ('castle', 'schloss'), ('restaurant', 'restaurant'),
        ('winery', 'weingut'), ('villa', 'villa'), ('ship', 'schiff'), ('special', 'besondere-locations')
    ), field (name, max) AS (VALUES ('intro', NULL::int), ('title', 120), ('description', 320)
    ), label (ord, label, pattern) AS (VALUES
        (1, 'R1 landing.canton.%', 'landing.canton.%'), (2, 'R2 landing.kind.%', 'landing.kind.%'),
        (3, 'R3 landing.town.%', 'landing.town.%'), (4, 'R4 landing.building.%', 'landing.building.%')
    ), b AS (
        SELECT key, locale, btrim(body_markdown, E' \t\r\n') AS body, split_part(key, '.', 2) AS type,
            split_part(key, '.', 3) AS code, split_part(key, '.', 4) AS field, split_part(key, '.', 5) AS rest
        FROM content_blocks WHERE key LIKE 'landing.%'
    ), o AS (
        SELECT COALESCE(l.ord, 5) AS ord, COALESCE(l.label, 'R5 other rows under landing.%') AS label, b.body, f.max,
            CASE
                WHEN b.type NOT IN ('canton', 'kind') THEN 'not carried: no page reads it'
                WHEN b.type = 'canton' AND b.code NOT IN (SELECT code FROM canton) THEN 'not carried: no page of exactly this canton'
                WHEN b.type = 'kind' AND b.code NOT IN (SELECT code FROM kind) THEN 'not carried: the kind has no page'
                WHEN f.name IS NULL OR b.rest <> '' THEN 'not carried: not intro, title or description'
                WHEN b.locale <> 'de' THEN 'not carried: not German'
                WHEN b.body = '' THEN 'not carried: blank'
                ELSE 'carried'
            END AS outcome
        FROM b
        LEFT JOIN label l ON b.key LIKE l.pattern
        LEFT JOIN field f ON f.name = b.field
    )
    SELECT 0 AS ord, 'G1 carried texts longer than their column' AS label, '' AS outcome,
        (SELECT count(*) FROM o WHERE outcome = 'carried' AND char_length(body) > max) AS rows
    UNION ALL SELECT ord, label, outcome, count(*) FROM o GROUP BY ord, label, outcome
) x
ORDER BY ord, outcome;
SQL
```

No expected figure is written here: production's counts are known only when the owner has run the
query. The first row is the guard. It must be 0; above 0 it aborts M2 in the deploy, with nothing
changed. A label with no row has no rows in production.

| Row | Must be | Meaning, and what to do |
|---|---|---|
| G1 carried texts longer than their column | 0 | Above 0: a canton or kind title longer than 120 characters, or a description longer than 320. v1's forms allowed 60 and 155, so the row was written by hand. M2 cuts nothing. Do not deploy; shorten the text in the old CMS screen or tell the lead |
| R1 landing.canton.% · carried | any | Texts that land on a region page. Informational |
| R1 landing.canton.% · not carried: no page of exactly this canton | any | Texts of one of the other 15 cantons (ai, ar, be, bs, fr, ge, gl, ju, ne, nw, ow, sg, ur, vd, vs): each is part of a larger region or has no region of its own. They are deleted. If one of them should live on, copy it with the list query below before the deploy and paste it into the region page in the CMS afterwards |
| R1 / R2 · not carried: not German | any | Texts in another language. The site speaks German only; they are deleted |
| R1 / R2 · not carried: not intro, title or description | any | A key no page field takes. Deleted |
| R1 / R2 · not carried: blank | any | Only spaces or line breaks. Deleted |
| R2 landing.kind.% · carried | any | Texts that land on a kind page. Informational |
| R2 landing.kind.% · not carried: the kind has no page | any | hotel, industrial_loft, garden_pavilion, mountain_lodge, monastery_chapel. Deleted; as for R1, copy one first if it should live on (`hotel` fits `/mit-uebernachtung`) |
| R3 landing.town.% · not carried | any | Town pages are gone (their URLs redirect to `/locations?place=…`). Deleted |
| R4 landing.building.% · not carried | any | #59's old group; nothing has read them since #59. Deleted |
| R5 other rows under landing.% · not carried | any | Should be none. Deleted |

```sql
-- Every row M2 deletes, with its text: run before the deploy to keep a copy of what is not carried.
SELECT key, locale, body_markdown FROM content_blocks WHERE key LIKE 'landing.%' ORDER BY key, locale;
```

**2. What the deploy prints.**

- **The guard 0:** the deploy goes on. Its log shows these lines in this order, each after
  Doctrine's `[notice]`:

  ```text
  #66 pre: G1 carried texts longer than their column = <n>
  #66 pre: R1 landing.canton.% = <n> rows, <n> carried
  #66 pre: R2 landing.kind.% = <n> rows, <n> carried
  #66 pre: R3 landing.town.% = <n> rows, 0 carried
  #66 pre: R4 landing.building.% = <n> rows, 0 carried
  #66 pre: R5 other rows under landing.% = <n> rows, 0 carried
  ```

  `rows` is the sum of the label's rows in step 1, `carried` its `carried` row. The numbers are
  those of step 1, unless staff saved a landing text in between.
- **The guard above 0:** M2 aborts with
  `#66 precondition failed: G1 = <n> (carried texts longer than their column). Nothing was changed. See docs/operations.md "Landing pages (#66)".`,
  then `bin/deploy` says `the migration failed, the app is unchanged`. "Nothing was changed" is
  M2's: M1 is applied and stays, and the old code serves. Do what the table says, then deploy
  again.
- **A postcondition fails:** `#66 postcondition failed: <check>: expected <n>, got <m>[; <check>: …]. Nothing was changed. See docs/operations.md "Landing pages (#66)".`
  The checks are `P-left` (0 rows under `landing.%`), `P-kept` (the other rows of
  `content_blocks`, as many as before) and `P-texts` (the filled text fields of `landing_pages` =
  those before plus the carried rows). Same state as above; tell the lead, do not retry.
  Concurrent traffic cannot cause it: before its first count M2 locks `content_blocks` and
  `landing_pages` against writers (SHARE ROW EXCLUSIVE mode), so a staff save sent meanwhile waits
  the second the migration takes.
- **`canceling statement due to lock timeout`:** a query held one of those tables for 15 s, so M2
  gave up before changing anything. Same state as above; deploy again at a quieter moment.

A note on the deploy window: M2 is not additive (§Deploy and purge, step 3, names #55 and #56
only). For the seconds between M2 and the sync the old code runs without its landing texts: a v1
canton, town or kind page that is not in the HTTP cache shows its catalogue text instead of the
staff text. The old code reads the texts through the `cache.content_blocks` snapshot, which can
still hold them, so it may show them all the same. No error is expected. This is read from the
code, not rehearsed.

**3. After the deploy (read-only).** From the main checkout, as in step 1:

```sql
SELECT 'M1 applied' AS metric, (SELECT count(*) FROM doctrine_migration_versions WHERE version = 'DoctrineMigrations\Version20261212234056') AS n
UNION ALL SELECT 'M2 applied', (SELECT count(*) FROM doctrine_migration_versions WHERE version = 'DoctrineMigrations\Version20261213024154')
UNION ALL SELECT 'landing pages', (SELECT count(*) FROM landing_pages)
UNION ALL SELECT 'content_blocks rows under landing.%', (SELECT count(*) FROM content_blocks WHERE key LIKE 'landing.%')
UNION ALL SELECT 'filled text fields', (SELECT count(intro) + count(title) + count(meta_description) FROM landing_pages);
```

| Row | Expected | Otherwise |
|---|---|---|
| M1 applied | 1 | 0: M1 did not run. Read the migration step of the deploy log (step 2) |
| M2 applied | 1 | 0: M2 did not run or stopped (step 2) |
| landing pages | 53 since #93 (52 before) | Another number right after the deploy: tell the lead. Later, staff may have added pages |
| content_blocks rows under landing.% | 0 | Tell the lead: no code writes such a row any more |
| filled text fields | the sum of R1's and R2's `carried` in the deploy log, right after the deploy | Higher later, as staff write texts in the CMS |

Then the venues of each page, read-only, counted as the page counts them: published venues with a
German text, in the page's region and matching its stored search. A page below 3 venues
(`landing.min_venues`) answers `noindex, follow` and is left out of the sitemap and `/llms.txt`;
it is no error. The list shows which pages need more venues before they can rank.
`unknown_keys` names a search parameter this query does not count; if it is not empty, that page's
figure is too high, and the page itself shows the right one.

```sql
SELECT p.slug, p.type, count(v.id) AS venues,
    (SELECT string_agg(k, ', ') FROM jsonb_object_keys(p.criteria) k WHERE k NOT IN ('kind', 'setting', 'amenity', 'price', 'guests', 'capacity_min')) AS unknown_keys
FROM landing_pages p
LEFT JOIN venues v ON v.status = 'published'
    AND EXISTS (SELECT 1 FROM venue_translations t WHERE t.venue_id = v.id AND t.locale = 'de')
    AND (p.region_id IS NULL OR EXISTS (SELECT 1 FROM venue_regions vr WHERE vr.venue_id = v.id AND vr.region_id = p.region_id))
    AND (p.criteria -> 'kind' IS NULL OR v.main_kind IN (SELECT jsonb_array_elements_text(p.criteria -> 'kind'))
        OR EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'kind' AND x.term_code IN (SELECT jsonb_array_elements_text(p.criteria -> 'kind'))))
    AND (p.criteria -> 'setting' IS NULL OR EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'setting' AND x.term_code IN (SELECT jsonb_array_elements_text(p.criteria -> 'setting'))))
    AND (p.criteria -> 'amenity' IS NULL OR (SELECT count(*) FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = 'amenity' AND x.term_code IN (SELECT jsonb_array_elements_text(p.criteria -> 'amenity'))) = jsonb_array_length(p.criteria -> 'amenity'))
    AND (p.criteria -> 'price' IS NULL OR v.price_level IN (SELECT jsonb_array_elements_text(p.criteria -> 'price')))
    AND (p.criteria -> 'capacity_min' IS NULL OR v.capacity_max >= (p.criteria ->> 'capacity_min')::int)
    AND (p.criteria -> 'guests' IS NULL OR v.capacity_max BETWEEN
        CASE WHEN (p.criteria ->> 'guests')::int <= 50 THEN 1 WHEN (p.criteria ->> 'guests')::int <= 100 THEN 51 WHEN (p.criteria ->> 'guests')::int <= 150 THEN 101 ELSE 151 END
        AND CASE WHEN (p.criteria ->> 'guests')::int <= 50 THEN 50 WHEN (p.criteria ->> 'guests')::int <= 100 THEN 100 WHEN (p.criteria ->> 'guests')::int <= 150 THEN 150 ELSE 2147483647 END)
GROUP BY p.slug, p.type, p.criteria
ORDER BY venues, p.slug;
```

Nothing more is needed: the deploy cleared the HTTP cache, so no `purge`.

**Undo.** Revert the #66 commits on `main` and wait for CI. Then restore Neon to just before the
deploy (§Restore production) and deploy at once. Only the restore brings back the deleted
`landing.%` rows; the writes made since the deploy are lost with it. Without the restore the
reverted code works, but its canton, town and kind pages show their catalogue texts.

M2's `down()` changes nothing: it cannot restore the deleted rows, and the carried texts stay in
`landing_pages`. M1's `down()` drops `landing_pages`, carried texts included. So without the
restore, keep a copy of the carried texts first:

```sql
SELECT slug, title, meta_description, intro FROM landing_pages WHERE title IS NOT NULL OR meta_description IS NOT NULL OR intro IS NOT NULL ORDER BY slug;
```

In the app directory, before deploying the revert, M2 first, then M1:

```sh
/usr/local/php85/bin/php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20261213024154' --down --no-interaction
/usr/local/php85/bin/php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20261212234056' --down --no-interaction
```

This path is not rehearsed.

### Packages (#65)

#65 replaces the venue's tier (`venues.tier`: `beliebte_location`, `empfehlung`, `top_premium`,
`premium`, `basic`) by two things: the **package** a venue bought (`venues.package`: `free`, shown
as Gratis, `standard` or `premium`) and the **award** staff give it (`venues.award`: `empfehlung`
or `beliebte_location`, or none). Lists order by `venues.package_rank` (Premium, Standard, Gratis),
shuffled per day inside each package. A CRM deal sells a package (`crm_deals.package`: `standard`
or `premium`, or none) in place of its tier. Two migrations, in this order:

- M1 `Version20261212231602` is additive: `venues.package` (`DEFAULT 'free'`, so every venue is
  Gratis), `venues.award` (NULL), the generated `venues.package_rank`, `crm_deals.package` (NULL),
  each with its CHECK.
- M2 of #65 (the second migration, `Version20261213035357`) copies what the tier still says, then drops
  `venues.tier`, `venues.tier_rank`, `venues.awaits_first_publish` and `crm_deals.tier` with their
  CHECKs.

M2's rule: a venue whose tier is `empfehlung` or `beliebte_location` gets the award of that name
(only where `award` is still NULL); its package stays Gratis. No venue gets a paid package from its
tier, because no tier was sold (R-7): a venue with the tier `premium` or `top_premium` becomes
Gratis and loses its rank (V8). A deal with the tier `premium` or `top_premium` sells Premium (only
where its `package` is still NULL); a deal with any other tier is left without a package (C3).

M2 runs in one transaction: a failed postcondition or any error rolls it back. A deploy runs each
migration in its own transaction, so M1 stays applied when M2 stops. M1 is additive, so the old
code goes on serving.

**1. Before the deploy (read-only).** In the main checkout, with `make up` running, as in §CRM
one Eintrag per Location (#56) step 1. The query writes nothing. Its labels are those of M2's
`#65 pre:` lines in the deploy log, in the same order. It reads only the tier columns and
`admin_audit_log`, which exist before and after M1, so it runs on the schema before the deploy and
counts what M2 counts.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT label, n FROM (
    SELECT 1 AS ord, 'V1 venues' AS label, (SELECT count(*) FROM venues) AS n
    UNION ALL SELECT 2, 'V2 venues with tier beliebte_location', (SELECT count(*) FROM venues WHERE tier = 'beliebte_location')
    UNION ALL SELECT 3, 'V3 venues with tier empfehlung', (SELECT count(*) FROM venues WHERE tier = 'empfehlung')
    UNION ALL SELECT 4, 'V4 venues with tier top_premium', (SELECT count(*) FROM venues WHERE tier = 'top_premium')
    UNION ALL SELECT 5, 'V5 venues with tier premium', (SELECT count(*) FROM venues WHERE tier = 'premium')
    UNION ALL SELECT 6, 'V6 venues with tier basic', (SELECT count(*) FROM venues WHERE tier = 'basic')
    UNION ALL SELECT 7, 'V7 venues whose tier is an award', (SELECT count(*) FROM venues WHERE tier IN ('empfehlung', 'beliebte_location'))
    UNION ALL SELECT 8, 'V8 venues with tier premium or top_premium, which become Gratis', (SELECT count(*) FROM venues WHERE tier IN ('premium', 'top_premium'))
    UNION ALL SELECT 9, 'C1 deals with a tier', (SELECT count(*) FROM crm_deals WHERE tier IS NOT NULL)
    UNION ALL SELECT 10, 'C2 deals with tier premium or top_premium, which sell Premium', (SELECT count(*) FROM crm_deals WHERE tier IN ('premium', 'top_premium'))
    UNION ALL SELECT 11, 'C3 deals with another tier, left without a package', (SELECT count(*) FROM crm_deals WHERE tier IN ('beliebte_location', 'empfehlung', 'basic'))
    UNION ALL SELECT 12, 'A1 audit rows of a tier change', (SELECT count(*) FROM admin_audit_log WHERE command = 'App\Venues\Command\ChangeVenueTier' OR (command = 'App\Venues\Command\ChangeVenueBasics' AND jsonb_exists(changes -> 'changed', 'tier')))
) c
ORDER BY ord;
SQL
```

No expected figure is written here: production's counts are known only when the owner has run the
query. No row aborts M2; V8 is the one to look at.

| Row | Must be | Meaning, and what to do |
|---|---|---|
| V1 venues | any | All venues, every status. Right after the deploy all of them are Gratis. V2 to V6 add up to V1 |
| V2 venues with tier beliebte_location | any | They get the award "Beliebte Location" and are Gratis |
| V3 venues with tier empfehlung | any | They get the award "Empfehlung" and are Gratis |
| V4 venues with tier top_premium | any | Part of V8 |
| V5 venues with tier premium | any | Part of V8 |
| V6 venues with tier basic | any | They become Gratis, as before at the bottom of the lists. Informational |
| V7 venues whose tier is an award | V2 + V3 | They show the award badge after the deploy |
| V8 venues with tier premium or top_premium, which become Gratis | the owner decides | **The number to look at before deploying.** Above 0: those venues lose their rank and become Gratis, with no badge. List them with the query "V8" below and keep the list. Decide before the deploy which of them get a package, and set it right after the deploy in the CMS card "Paket" (the old code has no package field). A change to Standard or Premium writes the task "Rechnung stellen" (G15), so set a paid package only where it was sold. If that is not acceptable, do not deploy and tell the lead |
| C1 deals with a tier | C2 + C3 | All deals that name a tier. Informational |
| C2 deals with tier premium or top_premium, which sell Premium | any | Their deal sells Premium afterwards. Every venue is Gratis right after the deploy, so the record of such a deal with a Location offers to apply Premium to it; applying writes "Rechnung stellen" (G15; until #125, an activation writes none). Apply only what was sold |
| C3 deals with another tier, left without a package | any | Those deals lose their tier: `basic` and the two awards are no package a deal sells. List them with the query "C3" below; staff set a package on a deal by hand where one was sold |
| A1 audit rows of a tier change | any | Past tier changes (the command `ChangeVenueTier`, and `ChangeVenueBasics` when it changed the tier). They leave the CRM timeline after the deploy and stay in `admin_audit_log`, where the query "A1" below still reads them. Informational |

```sql
-- V8: the venues that become Gratis and lose their rank. Keep the result: after M2 the tier is gone.
SELECT number, name, status, tier FROM venues WHERE tier IN ('premium', 'top_premium') ORDER BY number;
```

```sql
-- C3: the deals whose tier is lost. Keep the result: after M2 the tier is gone.
SELECT d.name, d.tier, d.stage_code, v.number AS venue_number FROM crm_deals d LEFT JOIN venues v ON v.id = d.venue_id WHERE d.tier IN ('beliebte_location', 'empfehlung', 'basic') ORDER BY d.name;
```

```sql
-- A1: the past tier changes. Reads the same before and after the deploy.
SELECT created_at, subject_id AS venue_number, command, changes ->> 'tier' AS tier FROM admin_audit_log WHERE command = 'App\Venues\Command\ChangeVenueTier' OR (command = 'App\Venues\Command\ChangeVenueBasics' AND jsonb_exists(changes -> 'changed', 'tier')) ORDER BY created_at;
```

The invoice task moves too (G15): the CRM writes "Rechnung stellen", due the same day, when a
venue's package changes to a paid one (Gratis to Standard or Premium, and Standard to Premium or
back), no longer on the first publication of a venue made in the CMS or the portal. A venue that
was waiting for that first publication loses its flag with M2 and gets no task when it goes
online. Runbook only, M2 does not print it; staff decide whether such a venue needs a task by hand:

```sql
-- Venues still waiting for their first publication (they get no invoice task after the deploy).
SELECT number, name, status FROM venues WHERE awaits_first_publish ORDER BY number;
```

**2. What the deploy prints.**

- **M2 runs through:** its log shows these lines in this order, each after Doctrine's `[notice]`:

  ```text
  #65 pre: V1 venues = <n>
  #65 pre: V2 venues with tier beliebte_location = <n>
  #65 pre: V3 venues with tier empfehlung = <n>
  #65 pre: V4 venues with tier top_premium = <n>
  #65 pre: V5 venues with tier premium = <n>
  #65 pre: V6 venues with tier basic = <n>
  #65 pre: V7 venues whose tier is an award = <n>
  #65 pre: V8 venues with tier premium or top_premium, which become Gratis = <n>
  #65 pre: C1 deals with a tier = <n>
  #65 pre: C2 deals with tier premium or top_premium, which sell Premium = <n>
  #65 pre: C3 deals with another tier, left without a package = <n>
  #65 pre: A1 audit rows of a tier change = <n>
  ```

  The numbers are those of step 1, unless staff saved a venue or a deal in between.
- **A postcondition fails:** M2 checks, before it drops anything, that nothing was left
  unconverted: no venue whose tier is an award is without an award, and no deal with the tier
  `premium` or `top_premium` is without a package. If one is, it stops with a message that names
  the check and ends `Nothing was changed. See docs/operations.md § Packages (#65).`, then
  `bin/deploy` says `the migration failed, the app is unchanged`. "Nothing was changed" is M2's:
  M1 is applied and stays, and the old code serves. Tell the lead, do not retry.
- **Any other error in M2** (a lock timeout, a dropped connection): the same state, because M2's
  transaction rolls back. Deploy again at a quieter moment; if it repeats, tell the lead.

A note on the deploy window: M2 is not additive (§Deploy and purge, step 3, names it among the
exceptions). For the seconds between M2 and the sync the old code runs without `venues.tier`,
`tier_rank`, `awaits_first_publish` and `crm_deals.tier`, which it selects: listing, home and
venue pages that are not in the HTTP cache answer 500, and so do the CMS and CRM screens and a
staff save. This is read from the code, not rehearsed. Deploy on a
quiet evening.

**3. After the deploy (read-only).** From the main checkout, as in step 1:

```sql
SELECT 'M2 applied' AS metric, (SELECT count(*) FROM doctrine_migration_versions WHERE version = 'DoctrineMigrations\Version20261213035357') AS n
UNION ALL SELECT 'tier columns left', (SELECT count(*) FROM information_schema.columns WHERE table_schema = current_schema() AND ((table_name = 'venues' AND column_name IN ('tier', 'tier_rank', 'awaits_first_publish')) OR (table_name = 'crm_deals' AND column_name = 'tier')))
UNION ALL SELECT 'venues Gratis', (SELECT count(*) FROM venues WHERE package = 'free')
UNION ALL SELECT 'venues Standard', (SELECT count(*) FROM venues WHERE package = 'standard')
UNION ALL SELECT 'venues Premium', (SELECT count(*) FROM venues WHERE package = 'premium')
UNION ALL SELECT 'venues with an award', (SELECT count(*) FROM venues WHERE award IS NOT NULL)
UNION ALL SELECT 'deals with a package', (SELECT count(*) FROM crm_deals WHERE package IS NOT NULL);
```

| Row | Expected | Otherwise |
|---|---|---|
| M2 applied | 1 | 0: M2 did not run. Read the migration step of the deploy log (step 2) |
| tier columns left | 0 | Above 0 with M2 applied: tell the lead |
| venues Gratis | V1 of the deploy log, right after the deploy | Lower later, as staff set packages in the card "Paket" or through a deal |
| venues Standard | 0 right after the deploy | Above 0 later: set by staff, each with its "Rechnung stellen" task (until #125; a package activated from a deal writes none, its task came when the deal was won) |
| venues Premium | 0 right after the deploy | As above |
| venues with an award | V7 of the deploy log | Different later, as staff give or take awards |
| deals with a package | C2 of the deploy log | Higher later, as staff set packages on deals |

- **The V8 list** of step 1 is the work list: set each of those venues' package in the card
  "Paket", or leave it Gratis. The deploy cleared the HTTP cache, so no `purge` is needed; a card
  save purges the venue and the lists itself.
- **Content folders:** the key `tier` left the content format. Every folder written by
  `bin/prod-import export` before #65 holds `tier: basic`, and the export keeps that line (it keeps
  every key it does not own), so the import refuses such a folder (`/: Unknown properties: tier`)
  until the line is gone. In the main checkout, before the next `import-dry`:

  ```sh
  sed -i '' '/^tier:/d' content/venues/*/venue.yaml
  ```

  Removing the line changes each folder's content hash, so the first import after it reports those
  venues `updated` (or `cms_edited`, when staff edited them). Packages and awards stay as they
  are: a folder without `package` and `award` leaves both alone, and a folder can set them but
  never take an award away (`award: null` fails the schema). Details: `docs/content-format.md`.

**Undo.** Revert the #65 commits on `main` and wait for CI. Then restore Neon to just before the
deploy (§Restore production) and deploy at once. Only the restore brings back every venue's and
deal's exact tier; the writes made since the deploy are lost with it. Reverting the code alone
fails: the old code reads the tier columns that M2 dropped.

M2's `down()` is not complete. It adds the tier columns and their CHECKs again and fills them from
what is left: a venue's tier is its award's name when it has one, else `premium` when its package
is Premium, else `basic`; a deal's tier is `premium` for Premium and `basic` for Standard, NULL
without a package; `awaits_first_publish` is false for every venue. It cannot restore:

- `top_premium`: such a venue or deal comes back as `premium` at best;
- the tiers that became Gratis (V8): those venues come back as `basic`, unless staff set Premium
  since;
- the tiers of the C3 deals, which became NULL: they come back NULL;
- a venue's paid package and its award together: a venue with both comes back with the award's
  tier, and Standard comes back as `basic`;
- which venue waited for its first publication.

So the lead takes `down()` only when the writes made since the deploy count for more than the
exact old tiers. In the app directory, before deploying the revert:

```sh
/usr/local/php85/bin/php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20261213035357' --down --no-interaction
```

This path is not rehearsed; it is read from the code. Between `down()` and the sync of the revert
the new code runs on the tier columns, which the new mapping does not know (the deploy window in
reverse). M1 stays applied and is additive, so the reverted code runs on it; M1's `down()`
(`Version20261212231602`, the same command) drops `package`, `award`, `package_rank` and
`crm_deals.package`, and with them every package and award set since the deploy.

## Content import

The server has too little memory and a slow AVIF encoder, so it never imports. `bin/prod-import`
runs in the local php container against Neon and sends the media up with rsync.

Run it in the **main checkout**, which holds `content/owner/`, the photo cache and the fresh CSV
`content/owner/Locations+Startseite.csv`, with `make up` running. Set both variables in the shell.
`read` keeps the connection string out of the shell history:

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
export PROD_SSH=djweddin@<host>
```

Every command except `help` needs both, `export` included.

| Command | What it does |
|---|---|
| `sh bin/prod-import export` | Writes the content folders from the CSV. Touches neither Neon nor the server. |
| `sh bin/prod-import import` | `app:venues:import` against Neon, media into `var/prod-media` |
| `sh bin/prod-import import-dry` | `app:venues:import --dry-run` against Neon: the summary and the venues it would keep. Writes nothing. |
| `sh bin/prod-import sync` | rsync to the server. Additive: it deletes nothing there. |
| `sh bin/prod-import purge` | Empties the HTTP cache on the server |
| `sh bin/prod-import all` | `import`, then `sync`, then `purge` |
| `sh bin/prod-import regenerate [--venue=N]` | `app:media:regenerate` against Neon, then `sync`, then `purge` |

**Run order:** first deploy (it creates the schema and the towns), then `export`, then
`import-dry` until its summary is right, then `all`. Check that the summary shows no failures and
that a venue page shows its photos.

Every import keeps each venue staff or a manager have edited since its last import, and lists it as
`cms_edited`: nothing in its folder reaches it, its coordinates included. That is the import guard
doing its job (see `docs/content-format.md`, "After a CMS edit"). `import-dry` shows that list
before anything is written.

**Never:**

- `--prune`. It unpublishes every venue without a folder, except those staff have edited, so an
  empty or unmounted `venues/` folder takes every other venue offline at once. The script refuses
  it.
- `make seed` or any demo data against production.
- A Neon string in `.env.local` on the Mac, or anywhere else in a file.

To warm the cache afterwards, run `sh bin/warm-cache`, which requests every public page once, one
at a time. It runs by hand only, never from cron.

### Liechtenstein venues (#46), once

Replaced by the next section, which holds the same steps plus a saved report and an import dry
run. Done on production on 2026-11-04.

### Geocode the venues (Q3) and add Liechtenstein (#46), once

**Done on production on 2026-11-04** (the owner). The figures:
- **Geocode (step 4):** 5 folders asked. 4 found, the 4 Liechtenstein venues, with no `NO`. 1 not
  found, the Swiss venue Google had not found on 2026-11-02 either.
- **Import dry run (step 5):** `247 seen, 4 created, 0 updated, 243 unchanged, 0 failed`, 0 kept,
  photos +33.

Production already had the 242 Swiss pins: the go-live import of 2026-11-02 carried their `geo:`,
and the live pages' JSON-LD holds the folders' coordinates. This runbook had read file times the
other way round and expected about 240 "updated" lines. That was wrong; #46's "the rest
unchanged" was right.

The steps stay here for a rerun, for example after a new export or new venues. This section
replaces the standalone #46 runbook: its steps are all here, so run only this list.

One sequence for two jobs, because both arrive with the same import:

- **#46:** the release makes Liechtenstein region `li`, and the export stops skipping its 4 rows.
- **Q3:** the map pins. A venue shows a map only when it has coordinates and the server has
  `GOOGLE_MAPS_EMBED_KEY`, which the owner set on 2026-11-04. The geocoder writes the coordinates
  into the content folders as `geo:`, and the import carries them to production.

Run the steps in order; each is safe to rerun.

What each step touches:
- Steps 2 to 4 write only under `content/` in the main checkout: copies in `owner/`, a `geo:` in
  each `venues/*/venue.yaml` that has none, and `owner/geocode-report.csv`, which every geocode run
  replaces.
- Step 5 reads Neon and writes nothing.
- Step 6 writes the venues in Neon, adds media on the server and empties the server's page cache.
- Steps 7 and 8 are back-office saves.

Deploy first (step 1). Without the #46 release on the server, the import refuses the 4
Liechtenstein folders on the canton code (`fk_venues_canton_code`, exit 1). The other venues are
unaffected.

**Before you start:**

- **Main checkout:** run `git pull --ff-only`, so it holds the commit production runs, then
  `make vendor` and `make up`. Put `PROD_DATABASE_URL` and `PROD_SSH` in the shell, as above.
- **The Places key:** a key of its own, not the embed key. Restrict it to "Places API (New)", and
  to your own IP address if you like. It lives in the shell only: never in `.env*`, the repo or the
  server's files. Each search is a "Text Search Pro" call: 5,000 a month are free, then USD 32 per
  1,000. A run makes two calls per folder without `geo:`, one in the dry run and one in the real
  run: 10 on 2026-11-04. Put it in the shell with:
  ```sh
  read -rs GOOGLE_PLACES_API_KEY && export GOOGLE_PLACES_API_KEY
  ```
- **The embed key's referrer rule** in the Cloud console must allow `https://hochzeitslocation.ch/*`.
  The site sends Google only its origin (`Referrer-Policy: strict-origin-when-cross-origin`), so a
  rule naming a path never matches. `www` only redirects, so it serves no page and needs no rule.
  After any change of the key in `.env.local`, run `sh bin/prod-import purge`; otherwise cached
  pages keep the old map for up to a day.

1. **Deploy.** `bin/deploy` runs the migration, then `app:geo:import-towns`: expect 13 new towns.
   Check that `/locations?canton=li` answers 200 with 0 results and that the place search
   suggests "Vaduz".
2. **Save what is there.** Every geocode run replaces the report and lists only the folders it
   asked, so a rerun would lose the 242 results of 2026-11-02. The tarball takes the venue files as
   they are now, for the undo below.
   Both commands leave an existing copy alone, so a second run keeps the first one:
   ```sh
   cp -n content/owner/geocode-report.csv content/owner/geocode-report-2026-11-02.csv
   [ -e content/owner/venue-yaml-before-q3.tgz ] || tar -czf content/owner/venue-yaml-before-q3.tgz content/venues/*/venue.yaml
   ```
   The saved report has 243 rows: 242 `set`, 1 `not found`, and 13 rows whose `name_matches` is
   `NO` (the name Google found shares no word with ours). The 13 and the 1 are listed for step 8 in
   `content/owner/q3-pin-check.md`, which git ignores, because real names stay out of the repo.
3. **Export:** `sh bin/prod-import export`. Expect 247 venues and 4 new folders `<slug>-<id8>`. The
   243 existing folders stay byte-identical, their `geo:` included, and no line says "not in
   Switzerland".
4. **Geocode the folders without `geo:`.** On 2026-11-04 these were the 4 Liechtenstein folders
   and the Swiss one Google did not find. Since then, only that Swiss one is left without `geo:`.
   1. Dry run first. It writes only the report:
      ```sh
      docker compose exec -T -e GOOGLE_PLACES_API_KEY php php bin/console app:venues:geocode --dry-run
      ```
      Expect `Dry run: … found, … not found, 0 failed, … already had coordinates.`, with one report
      row per folder asked: on 2026-11-04, 5 rows and 242 already had coordinates. A `would set`
      row shows the name and address Google matched.
   2. Run the same command without `--dry-run`. It asks the same folders again and writes `geo:`
      into the ones it finds.
   3. Read the report again. Add every `NO` row and every `not found` row to
      `q3-pin-check.md` for step 8.
   4. If a row reads `failed` (the network, or Google's quota), the command exits 1. Run it again:
      it asks only what is still missing.
   5. When done, run `unset GOOGLE_PLACES_API_KEY`. If you won't need the key again, delete it in
      the Cloud console.
5. **Import dry run:** `sh bin/prod-import import-dry`. It reads Neon and writes nothing. First
   comes one line per venue that would change, such as `created    <folder>`,
   `updated    <folder>` or `cms_edited  <folder>`. On 2026-11-04 those were the 4 `created`
   lines. Then the summary:
   ```text
   Dry run: Venues: 247 seen, 4 created, U updated, N unchanged, 0 failed, 0 unpublished. …
   K venues kept because the CMS edited them; --overwrite-cms-edits replaces them:
   ```
   followed by the list of those folders. The "kept" line and its list appear only when K is more
   than 0, and read "1 venue kept" for one.
   - "updated": unedited venues whose folder changed since their last import, a new `geo:`
     included. On 2026-11-04: 0.
   - "unchanged": venues whose folder did not change since their last import. On 2026-11-04: 243.
   - "created": new folders. On 2026-11-04: the 4 Liechtenstein venues.
   - U + N + K is the number of folders that existed before the export, 243 on 2026-11-04.

   A `failed` line means stop: send it to the dev team. Keep the list of kept venues, because the
   import gives them no pin (step 7). Never use `--overwrite-cms-edits`: it would replace
   everything staff and managers changed on those venues.

   **The threshold.** Step 7 types at most K pins by hand: every kept folder has a `geo:`, and some
   kept venues may already have a pin from staff. If K is **more than 20**, do step 6 as usual,
   skip step 7 and ask the dev lead, who will have a command built that sets only their
   coordinates. Steps 8 to 10 go ahead, the CRM links included, because they don't depend on
   step 7.
6. **Import:** note the time, which is the point to restore to for an undo. Then run
   `sh bin/prod-import all`: import, media sync, purge. Expect the counts of step 5 without
   "Dry run".

   The 4 Liechtenstein venues now have no CRM company, but each already has one: the customer import
   of 2026-11-03 created it, linked to no venue. Do **not** run `sh bin/prod-import crm-bootstrap`,
   and do not press "Locations aus … Einträgen anlegen" on the CRM Locations list or "Location anlegen" in
   the CRM card of a venue in the CMS, before step 9 is done: each would create a second company
   for these venues.
7. **Pins for the kept venues, by hand,** at most 20 (step 5's threshold). For each folder in step
   5's list:
   1. Open `content/venues/<folder>/venue.yaml` and copy the two numbers under `geo:`, `lat` and
      `lng`. A folder without `geo:` has no pin to copy: skip it.
   2. In the back office, open Einträge, search the venue, open it and go to the card "Adresse &
      Lage". Look at "Breite" and "Länge" before typing:
      - **Both empty:** put `lat` into "Breite" and `lng` into "Länge", then save.
      - **Filled, with the note "Ortsmitte von …, auf der Website ohne Karte" below them:** that
        is a town centre, which shows no map. Replace it with the folder's two numbers and save.
      - **Filled, without that note:** staff set this pin. Leave it. If the venue's map shows the
        wrong place, step 8 fixes it.

      A save empties the page cache by itself.
8. **Check the possible wrong pins** with `content/owner/q3-pin-check.md`. For each venue:
   1. Open its page and press "Karte laden", or "Auf Google Maps öffnen". Compare the pin with the
      venue, for example with its website.
   2. A wrong pin: right-click the real building in Google Maps, and the first line of the menu
      holds the two numbers. Put them into "Adresse & Lage" as in step 7.
   3. If you don't know where the venue is, remove the pin: no map is better than a wrong one. How
      depends on «PLZ / Ort» in the same card:
      - **Empty** (most venues, which have only a canton): empty "Breite" and "Länge" and save.
      - **Filled:** press «Ortsmitte übernehmen». The CMS refuses empty fields for a venue with a
        town, saying "Bitte Breite und Länge eintragen oder «Ortsmitte übernehmen» wählen." A town
        centre shows no map, and the distance search then uses the town.

   The list explains the same steps.
9. **Link the 4 Liechtenstein venues to their companies, in the CRM, by hand.** The pairs are in
   `content/owner/46-crm-links.md` in the main checkout (git-ignored, real names stay out of the
   repo), one per line:
   - link venue `<LI venue 1>` to company `<LI company 1>`
   - link venue `<LI venue 2>` to company `<LI company 2>`
   - link venue `<LI venue 3>` to company `<LI company 3>`
   - link venue `<LI venue 4>` to company `<LI company 4>`

   For each pair: `/admin/crm/locations`, search the company's name, open it, then on its card
   "Einträge" press "Verknüpfen", type the venue's name or number, choose it and press
   "Verknüpfen". The toast says "Eintrag verknüpft.". A venue offered with "bei …" in its line
   already belongs to a company; stop and look before going on.

   Since #56 the card is "Eintrag" and the button "Zuordnen"; the steps are done on production.

   **Owner's check.** On `/admin/crm/locations`, a search by each company's name shows exactly one
   company, with 1 in the column "Einträge". Its page lists the venue under "Einträge", and the
   venue's CMS page shows that company in its CRM card. A search by each venue's name shows no
   second company. If the 4 were the only venues without a company, the button "Locations aus …
   Einträgen anlegen" is gone from the list.
10. **Check.**
    - **Pins.** Open five venue pages from different cantons, one of them in Liechtenstein. Each
      shows the map box with "Karte laden"; nothing loads from Google before the click. The click
      shows Google's map with the pin on the venue. A box with only "Auf Google Maps öffnen" means
      the server has no embed key: see "Before you start".
    - **Distance search.** `/locations?place=8001&radius=20` now lists venues around
      Zürich.
    - **Liechtenstein.** The 4 detail pages answer 200 and read "Liechtenstein", and `?canton=li`
      lists 4. They are in `sitemap-venues-*.xml`. `/liechtenstein` is its region
      page since #66 (`noindex` below three venues).
    - **Keep:** `geocode-report-2026-11-02.csv`, `venue-yaml-before-q3.tgz` and `q3-pin-check.md`
      stay in the main checkout's `content/owner/`. Git ignores them.

**Undo.**
- **One wrong pin:** "Adresse & Lage", as in step 8.
- **Before step 6,** nothing has reached production. If step 3 changed any of the 243 folders,
  which it should not, `tar -xzf content/owner/venue-yaml-before-q3.tgz` puts their `venue.yaml`
  back as it was in step 2, `geo:` included.
- **The whole of step 6:** use Neon's restore to the time you noted (§Restore production), then
  `sh bin/prod-import purge`. It also undoes every other change made since then, so for a few pins
  prefer the back office.

### Customer sheet (#48)

The owner's customer sheet goes into the CRM once. Put it at `content/owner/kunden-master.csv` in
the main checkout. It runs like the content import: same checkout, same two variables.

| Command | What it does |
|---|---|
| `sh bin/prod-import crm-bootstrap` | `app:crm:bootstrap` against Neon: one company per venue that has none |
| `sh bin/prod-import customers-dry` | `app:crm:import-customers --dry-run` against Neon. Writes only the report. |
| `sh bin/prod-import customers` | `app:crm:import-customers` against Neon |

Both customer commands write the report `content/owner/kunden-import-report.md`. It names rows,
company and venue names and classes, never an email or a phone number.

**Run order:**

1. Make a Neon branch first, so a bad run can be undone.
2. `sh bin/prod-import crm-bootstrap`. It is safe to run again: a second run creates nothing.
   Not while the 4 Liechtenstein venues are unlinked, though (§Geocode the venues (Q3) and add
   Liechtenstein (#46), step 9). Since #56 the card is "Eintrag" and the button "Zuordnen"; the
   steps are done on production.
   Without it, every row that matches a venue is reported as blocked.
3. `sh bin/prod-import customers-dry`, then read the report. If names need fixing, fix them in the
   sheet and run it again, until the report is right.
4. `sh bin/prod-import customers`.
5. `sh bin/prod-import customers-dry` again. It must show 0 new.

The import only creates. It never changes or deletes a company, so staff edits are safe, before and
after the run. A company staff create between the dry run and the real run is matched by name and
skipped. After the run the sheet is retired: staff edit the CRM by hand. Once staff have renamed
imported companies, don't run the import again, because the old names no longer match.

If the CRM has a task "Google Sheet Kunden importieren", close it by hand.

### eventlokale venues

Owner decision of 2026-12-25: every wedding venue of the eventlokale crawl that the site does not
have yet gets a Gratis listing, with one Google Maps photo that is downloaded once and served from
our server. Couples contact these venues like any other (same form, same mail). No eventlokale text
or photo is used, and the photo carries no credit on the site: author and source link of every
picture are in the private report. The permission for the photos is the owner's matter.

Everything runs like the content import: main checkout, `make up`, the same two variables, plus two
keys for the photos. `content/eventlokale/` (the crawl), `content/owner/kunden-master.csv` (its
"Absage" rows get no listing) and the folders the commands write stay git-ignored.

```sh
read -rs GOOGLE_PLACES_API_KEY && export GOOGLE_PLACES_API_KEY   # Places API (New)
read -rs ANTHROPIC_API_KEY && export ANTHROPIC_API_KEY           # the model that checks each picture
```

| Command | What it does |
|---|---|
| `sh bin/prod-import listings-export [--limit=N] [--status=unpublished]` | `app:crm:export-eventlokale-venues`: compares the crawl with Neon's venues and writes `content/eventlokale-listings/venues/<key>/venue.yaml`. Writes no database row. |
| `sh bin/prod-import listings-dry` | `app:venues:import --dry-run` of that root against Neon. Writes nothing. |
| `sh bin/prod-import listings` | The import of that root against Neon, then `sync`, then `purge` |
| `sh bin/prod-import listings-photos [--no-model]` | `app:crm:download-listing-photos`: reads the place IDs from Neon, writes `photos/google.jpg` into the folders. `--no-model`: without `ANTHROPIC_API_KEY`, see "Without the model" |

The export's report is `content/owner/eventlokale-venues-report.csv`: one line per crawl row with
`export`, `listed` (the site has it), `refused` (an "Absage"), `doubtful` (it may be a venue the
site has: left out) or `unusable` (no capacity, unknown ZIP, a mobile location), the reason and
the matching venue number. Writing `yes` into the `include` column of a doubtful row exports it on
the next run; the column survives every run. A folder's key ends in `-el<eventlokale id>`, which
marks the batch in `venues.content_key`.

**Run order:**

1. Free disk space on the server: `bin/deploy check` there.
2. `listings-export --status=unpublished`, `listings-dry`, `listings`. The venues exist and are
   hidden. The dry run must show only `created` lines and 0 failed.
3. `places-find` (§Google rating (#53)). Its report also lists the older venues without a place
   ID: keep `apply=yes` only on rows of this batch, then `places-apply-dry` and `places-apply`.
   About 6 in 10 new venues get a confident ID; the others stay without a photo until staff set
   the ID on the venue's card and `listings-photos` runs again, or add a photo by hand.
4. `listings-photos`. Open `content/owner/listing-photos.html`: every chosen picture, the weakest
   first, and the venues without one. To drop a picture, write `yes` into the `reject` column of
   `content/owner/listing-photos-report.csv` and run `listings-photos` again: it takes the next
   suitable candidate, or none.
5. `listings-export`, `listings-dry`, `listings`: all are live, with their photos. Step 3 does
   not stamp the venues as edited, so this import still reaches them.
   If the media sync breaks off after the import (an SSH timeout did that on 2026-12-25), the
   venues are live and their photo files are not: run `sh bin/prod-import sync` again, then
   `purge`. To prove the files are there, rerun `sync` or dry-run the rsync; do not request every
   photo over HTTP, because the host answers a burst of requests from one address with 429 for
   several minutes.
6. Check about ten live pages, a region page, `/sitemap.xml` and the counts. Send no inquiry: it
   would reach the real venue.

**What the photo run costs.** Place Details with the field mask `photos` is free. Each photo
download is USD 7 per 1,000 after 1,000 free per month; a venue costs at most five. The picture
check is one call to the model per candidate it looks at, a few cents per venue at most. Everything
paid for is kept in `content/owner/listing-photos/<key>/`, so a rerun asks only for what is
missing. Do not delete that folder.

**The picture check.** A picture passes only as an exterior, a hall as a whole, the ship or the
grounds with the venue in them, sharp and well lit; food, people, signs, details and bedrooms never
pass, and a venue rather stays without a photo. Every published picture gets the same 3:2 crop and
the same light correction (`Crm\ListingPhotoLook`). After changing its values, run
`make sf c="app:crm:download-listing-photos --relook"` (no request, no key) and `listings`.

**Without the model (`--no-model`).** No `ANTHROPIC_API_KEY` is needed; a person or a Claude Code
session checks the pictures. Each run downloads what is missing and writes, for every venue whose
search is still open, the next unchecked candidate as
`content/owner/listing-photos/<key>/<index>.preview.jpg`; the venue's result is `waiting`. Look at
the preview and write `<index>.verdict.json` beside it, in the model's schema:

```json
{"subject": "exterior", "suitable": true, "quality": 4, "reason": "the house from the garden"}
```

`subject` is a value of `Crm\ValueObject\ListingPhotoSubject`; the rules are the prompt in
`Crm\ListingPhotoJudge`. Run again: the run reads the verdicts, chooses a picture or writes the
preview of the next candidate. Repeat until no venue is `waiting`, five rounds at most. A verdict
outside the schema is ignored, and its venue keeps waiting.

**Never:**

- `--prune` on this root. It would unpublish every unedited venue of the owner's folders; the
  script refuses it.
- `sh bin/prod-import crm-bootstrap` as part of this. It would create about 650 Locations in the
  CRM, many of them duplicates of prospects the customer sheet already brought in. A new venue
  gets its Location when its first manager is confirmed or staff create one.

**Rollback (hide all of them):** `listings-export --status=unpublished`, then `listings`. A venue
staff or a manager edited since the import is skipped and listed: unpublish it in the CMS.

**One venue wants to leave:** unpublish and delete it in the CMS. The tombstone keeps the import
from creating it again.

**Remove only the photos:** `make sf c="app:crm:download-listing-photos --remove"`, then
`listings`. The pages then show the placeholder. A venue edited in the CMS is skipped: remove its
photo there. The sync never deletes on the server, so the files stay until they are removed by
hand. The originals of the batch:

```sh
ssh "$PROD_SSH" 'cd www/hochzeitslocation.ch && find var/media/content -maxdepth 1 -type d -name "*-el[0-9]*" -exec rm -rf {} +'
```

The published variants lie in `public/media/<venue number>/`, together with any photo staff
uploaded for that venue since. List the batch's numbers and delete only the folders of venues
that have no photo left in the CMS, the photo of the hosts included:

```sh
PGURL="$PROD_DATABASE_URL" docker compose exec -T -e PGURL database sh -c \
  'psql "$PGURL" -Atc "SELECT v.number FROM venues v WHERE v.content_key ~ '"'"'-el[1-9][0-9]*\$'"'"' AND v.hosts_photo IS NULL AND NOT EXISTS (SELECT 1 FROM venue_photos p WHERE p.venue_id = v.id) ORDER BY 1"'
```

### Granted Premium (#23)

#23 gives every completely filled venue Premium as a granted package (`venues.package_granted`).
A granted Premium shows and ranks like a bought one. It writes no task "Rechnung stellen", and the
sales board counts it as «Zugeteilt». "Completely filled" means: published, imported from the
owner's content folders (not an eventlokale listing), at least one gallery photo. A deploy grants
nothing. The grant is the commands below. They run like the content import: same checkout, same
two variables, and the checkout is on the `main` that was deployed.

| Command | What it does |
|---|---|
| `sh bin/prod-import grant-dry` | `app:venues:grant-premium --dry-run` against Neon: the counts and the venue numbers. Writes nothing. |
| `sh bin/prod-import grant` | `app:venues:grant-premium` against Neon, then `purge` |
| `sh bin/prod-import grant-revoke` | `app:venues:grant-premium --revoke` against Neon, then `purge` |

**Run order:**

1. The deploy that brings migration `Version20261229174251` is done. Before it the column is
   missing and `grant-dry` fails.
2. `sh bin/prod-import grant-dry`. **Write down** the line
   `Dry run: Matched: M. Granted: G, skipped as paid: P.` and the two lists of venue numbers
   below it. M is the venues the rule finds, G those that would get Premium, P those with a
   bought package, which stay as they are. What production holds is not verified: the issue
   says 247, and that matches the local folders only (248 in `content/venues`, 247 of them with
   photos).
   - **Outcome A:** M = 247 → go on.
   - **Outcome B:** another M → stop, do not run step 3. Post M and the difference to 247 on
     issue #23. The owner decides whether the rule or the number is right.
3. `sh bin/prod-import grant`. It sets each venue through the audited command (actor `console`)
   and then empties the server's page cache. A grant does not stamp `cms_edited_at`, so later
   folder imports still reach these venues.
4. `sh bin/prod-import grant-dry` again. It must show `Granted: 0`.
5. **Check.** `/locations` shows venues with the Premium badge first. Open `/guenstig` and write
   down how many venues it lists: the price filters of issue #24 need that number.

**Going back:** `sh bin/prod-import grant-revoke`. Every granted package among these venues goes
back to Gratis, the award stays, and a bought package is never touched. Two limits:

- It reads the same selection as the grant. A granted venue that was unpublished or lost its
  photos since is not reached: take its package back on the card «Paket» in the CMS.
- It cannot tell the bulk grant from a tick staff set by hand on the card «Paket». Both go back
  to Gratis, and `grant` raises a Standard that staff granted by hand to Premium.

## Cron

Enter the three lines of `deploy/crontab.txt` in the panel's Cronjob Manager. All paths are absolute.

| Line | Script | What it does |
|---|---|---|
| `5 0 * * *` | `bin/cron-midnight` | Empties the HTTP cache after listings expire at midnight |
| `2-59/5 * * * *` | `bin/cron-cache-guard` | Empties it only when it is over its size or file limit |
| `15 3 * * *` | `bin/cron-daily` | Inquiry purge, questionnaire purge and video reminders, CRM stage refresh and renewal tasks, contracts that roll on, inquiry backfill, stuck-inquiry report, statistics ingest, partner link check, state and payments of open invoices from Bexio, renewal of an unused Bexio connection, cache pool prune, staging, session and limiter-lock sweeps |

The two cache jobs share a lock, `var/cache-clear.lock`. The midnight clear waits up to 60 s for it,
and the guard skips a tick when it is held.

**Time zone.** The lines assume the server runs on Zurich time. If the probe shows UTC, use the two
commented lines in `deploy/crontab.txt` in place of the 00:05 and 03:15 lines; the guard line stays.

**What a mail from cron means.** Hostpoint mails a job's output to the account, and a good night
prints nothing, so every mail is worth reading.

| The mail says | Meaning | What to do |
|---|---|---|
| `cron-daily: inquiries-purge failed`, or `pool-prune` | The retention promise in the privacy text is at risk. Often Neon was unreachable. | Run `sh bin/cron-daily` in the app directory. If it fails again, read the error in the mail. |
| `cron-daily: contributions-purge failed` | Old questionnaires, videos or unfinished uploads were not deleted, or the reminders about videos were not sent. Often Neon was unreachable. | Nothing at first: the next night does it. If it fails again, read the error in the mail. See [Questionnaire files](#questionnaire-files-102-105-107). |
| `cron-daily: staging-sweep failed`, `sessions-sweep`, or `lock-sweep` | The sweep could not delete. `bin/cron-daily` creates its directories itself, so a missing directory is not the cause. | Read the step's own output in the mail, fix that, and run `sh bin/cron-daily` in the app directory |
| `cron-daily: crm-roll-contracts failed`, with lines `<id>: <reason>` | The contract of that deal was not moved into its next term; the others were. | Nothing at first: the next night does it. If the same id comes back, read the reason and open `/admin/crm/deals/<id>`. See [Contracts that roll](#contracts-that-roll-129). |
| `cron-daily: crm-backfill failed`, with lines `<id>: <class>` | One inquiry could not be ingested. The line names the class only. | Nothing at first: the next night retries it. If the same id comes back, read the class and check that row. A `crm-backfill` line with a count only (`1 inquiries ingested, 0 failed.`) and no "failed" line is a repaired inquiry, not an error. |
| `cron-daily: stats-ingest failed` | The day files were not loaded. Often Neon was unreachable. Nothing is lost: the files stay in `var/stats/spool`. | Nothing at first: the next night or the Statistik button loads them. If it fails again, see [Statistik](#statistik). |
| `cron-daily: billing-refresh failed` | The open invoices were not, or not all, brought up to date from Bexio. The line below it says why, for example that the token has expired. | See [Bexio](#bexio), "The mail of the night". |
| `cron-daily: billing-connection failed` | The unused connection to Bexio could not be renewed. The line below it says why. | See the table in [Bexio](#bexio). Bexio not answering is nothing to act on: the next night tries again |
| `<id> venue <n> since <time> UTC` | An inquiry stayed `pending`: its process died, and the venue may have no mail | See below |
| `cron-midnight: the cache lock stayed busy for 60 s` | A guard run held the lock | If the next night is clean, nothing. A lock older than 10 minutes is taken over by itself. |

**A stuck inquiry.** Open `/admin/crm/anfragen/<id>` and press Erneut senden.

## Statistik

Built in #47. The site counts page views, listing impressions, contact clicks, Merkliste adds and
inquiries itself, with no cookie and no third party. Figures are on `/admin/statistik`, on each
location's Statistik tab and, for managers, in `/konto`.

- **Files.** The beacon (`POST /_stats`) appends to `var/stats/spool/<Y-m-d>.ndjson`, one line per
  event, and never touches Neon. The visitor-hash salt of each day is `var/stats/salt/<Y-m-d>`.
  Both live under `var/`, which a deploy keeps. `bin/cron-daily` creates the two directories.
- **Ingest.** The `stats-ingest` step of `bin/cron-daily` (03:15) runs `app:stats:ingest`. It
  renames each day file to `<Y-m-d>.<8 hex>.claimed`, loads it into `stats_events`, logs its name
  in `stats_ingest_files`, rebuilds `stats_daily` for the days it touched, and after the commit
  deletes the logged files and the salts of past days.
- **The button.** "Jetzt aktualisieren" on `/admin/statistik` runs the same job at once, today's
  file included. The flash names how many events it loaded, and the screens show "Stand" with the
  time of the last run. It wakes Neon like any `/admin` request.
- **After a crash.** A run that died leaves a `.claimed` file whose name is not in
  `stats_ingest_files`. The next run loads it. A run never loads a file twice, and the button and
  the cron cannot run at the same time (an advisory lock).
- **Rerun by hand.** In the app directory: `php bin/console app:stats:ingest`. It prints
  `<files> files, <events> events loaded, <skipped> lines skipped, <days> days rebuilt.` Skipped
  lines are lines that do not parse; they are not loaded and are deleted with their file.
- **Size.** Raw `stats_events` are kept forever. At 100k page views a month they grow by about
  0.5 GB a year, which costs under USD 0.20 a month per year of history on Neon Launch.

## Mail

Mail goes through Hostpoint's authenticated SMTP, `asmtp.mail.hostpoint.ch`, port 587 with STARTTLS.
The address is `hallo@hochzeitslocation.ch`. Give the mailbox a password of **letters and digits
only**, so the DSN needs no escaping. The `@` of the login stays `%40`, as in the template.

The zone needs DKIM, SPF `v=spf1 redirect=spf.mail.hostpoint.ch` and, on the host `_dmarc`, the
DMARC record `v=DMARC1; p=none; rua=mailto:hallo@hochzeitslocation.ch`. Send the mailbox one mail
from an outside account, to prove it receives. Then test sending, with the sender named, because
`mailer:test` otherwise sends from `from@example.org`:

```sh
/usr/local/php85/bin/php bin/console mailer:test --from hallo@hochzeitslocation.ch <address outside hochzeitslocation.ch>
```

The message must arrive with `dkim=pass spf=pass dmarc=pass`.

Every inquiry waits for SMTP, because delivery is synchronous. `default_socket_timeout=10` in
`public/.user.ini` bounds each blocking read, so a hanging mail server costs a worker about 10 s per
read rather than 60. Read `venue_mail_sent_at - created_at` from Neon after a few real inquiries.

**The sendmail fallback.** If the median stays above about 2 s, switch `MAILER_DSN` to the commented
sendmail line in the template. It is a one-line change and answers faster, but it has a real cost:
a failed delivery is no longer a 503 that the guest sees and can retry. The mail is accepted
locally, and a failure later comes back as a **bounce to `hallo@hochzeitslocation.ch`**, so someone
has to read that mailbox.

## Bexio

Admins write invoices in the back office under «Rechnungen» and transfer them to Bexio, which numbers,
sends and books them. Without access to Bexio an invoice can be written, changed and deleted, and nothing goes
to Bexio: a transfer says «Die Rechnungsstellung ist noch nicht eingerichtet» and the invoice stays a
draft.

**Set up.** In Bexio, automatic invoice numbers must be on. Then, as an admin in the back office:

1. Open «Einstellungen → Bexio». It shows the address that Bexio sends you back to
   (`https://<our host>/bexio/verbunden`).
2. At `https://developer.bexio.com` create an app and enter that address as «Allowed redirect URL».
3. Copy the app's Client-ID and Client-Secret into the page and click «Speichern».
4. Click «Mit Bexio verbinden», log in to Bexio and agree. The site then works with the rights of the
   person who agreed, so that person needs the rights for contacts and invoices.
5. Click «Verbindung prüfen». The page shows the company and the user, and offers the choices from
   Bexio for the seven values. Choose all seven and click «Speichern».
6. Click «Verbindung prüfen» again. It must say «Alles ist eingerichtet.»

The check uses what is saved, so save before you check.

**The connection renews itself.** It ends only if somebody removes the app in Bexio, if the person who
agreed loses the access to Bexio, if another Client-ID is saved, or if it is unused for a year, which
the nightly step `billing-connection` prevents. Then click «Mit Bexio verbinden» or «Neu verbinden». A
new Client-Secret needs no new connection: save it.

**Without an app**, a token from `https://developer.bexio.com/pat` works too: paste it into «Token»,
save and check. It has the full access of the person who makes it and expires after 60 days; then paste
a new one. The site uses it only while it is not connected: «Verbindung trennen» switches to it.

**If the check says that a right is missing** although the person has it, the app's scopes are too
narrow: Bexio does not document which one the lists of accounts, taxes and currencies need, perhaps
`accounting`. A developer adds it to `BexioAuthorization::SCOPES`, then connect again.

The same check by shell, in the app directory: `/usr/local/php85/bin/php bin/console app:billing:check`.

`BEXIO_*` lines left in `.env.local` have no effect and can be deleted.

| On the page | By shell | What to do |
|---|---|---|
| «Bexio ist noch nicht eingerichtet. …» | `Billing is not configured, set …` | Connect the site or save a token, then check again |
| «Wähle noch aus und speichere: …» | `Set these to an id from their list: …` | Choose the values it names on the page and save |
| «Bexio nimmt den Token nicht an. …» | `The billing system refused the token: …` | Click «Neu verbinden». Without a connection: make a new token and save it |
| «Die Verbindung mit Bexio ist beendet. …» | `The connection to the billing system has ended. …` | Click «Neu verbinden» |
| «Bexio nimmt Client-ID oder Client-Secret nicht an. …» | `The billing system refused the client id or the client secret.` | Compare both with the app on `developer.bexio.com` and save |
| «Dem Token fehlt ein Recht. …» | `The token of the billing system lacks a right …` | Give the person who connected, or made the token, the right in Bexio; see also the scopes above |
| «Bexio antwortet gerade nicht. …» | `The billing system is not available: …` | Wait and check again. If the English text says that the *answer* is not readable or lacks something, and that stays, it is a fault in the site: pass the text on |
| «Bexio hat die Anfrage abgelehnt. …» | `The billing system refused the request: …` or `This record is not in the billing system any more.` | Repeating does not help: it is a fault in the site, so pass the English text on |

**The QR bill** comes from Bexio and needs its own setting there: «Banking» → «Bankkonto bearbeiten», at
the bottom «Rechnung mit QR-Code». Without it the PDF has no QR bill. «Zahlbar durch» is always the
customer's address in Bexio, not the one written on our invoice, and stays empty if the customer has no
country there.

**Working with invoices.**

- Once an invoice is transferred, Bexio decides its state and amounts. Record payments in Bexio. The
  site takes them over at 03:15, or at once with «Stand abrufen» or «Alle Stände abrufen».
- The night asks for open and partly paid invoices only. If you change a paid invoice in Bexio, press
  «Stand abrufen» on its page.
- **Never delete an invoice in Bexio that the site has issued: cancel it.** A deleted one stays open in
  the site, and the back office cannot close it.
- A transfer never changes an existing customer in Bexio. Name and address written on our invoice are
  printed on that invoice only; if a customer moves, change the address in Bexio yourself. Search for a
  private person by the last name.
- The VAT rate of 8.1 % is fixed in the site. A new rate is a change in the code, and a new choice under
  «Einstellungen → Bexio».

| On an invoice's page | What to do |
|---|---|
| «Ergebnis der Übertragung unbekannt. …» | Click «Erneut übertragen». It makes no second invoice |
| «Bexio kommt auf ein anderes Total. …» | The tax chosen under «Einstellungen → Bexio» is not 8.1 %. Choose the right one, save, transfer again |
| «Vielleicht ist die Mail schon draussen; …» | Look at the invoice in Bexio before you send it again |

**The mail of the night.** `cron-daily: billing-refresh failed` comes with one of these lines:

| Line | What to do |
|---|---|
| `The billing system refused the token: …` | Click «Neu verbinden», or make a new token and save it. The next night catches up |
| `The connection to the billing system has ended. …` | Click «Neu verbinden». The next night catches up |
| `Billing is not configured, set …` | There are open invoices, but access or values are missing: do **Set up** again |
| `The billing system is not available: …` | Nothing at first: the next night does it |
| `<number>: not in the billing system any more.` | The invoice was deleted in Bexio. All others are up to date. The mail comes every night until a developer closes that invoice in the database |
| Any other line | Look for it in the table of the check above. If it is not there, press «Alle Stände abrufen»; if that fails too, pass the line on |

By hand, in the app directory: `/usr/local/php85/bin/php bin/console app:billing:refresh-invoices`.

**The first real run is yours, never a session's.** All of this follows Bexio's specification, and no
session has tried it against the real Bexio. Do it before the first invoice to a customer. Make a
Location in the CRM for the test, with your own name, address and e-mail.

1. «Rechnung erstellen» on that Location, with one line whose text has an `&` and a line break. Then
   «Übertragen» with «Neuen Kunden anlegen». The invoice must be «Offen» and have a number. In Bexio
   look at the customer, both characters in the line, the due date, and the total.
2. Open «PDF»: the address and the QR bill must be complete, «Zahlbar durch» included.
3. «Senden» to yourself: the mail must have the PDF and a link that opens the invoice. A trial or sandbox
   account sends only to the e-mail address of the person who connected the site, and refuses any other.
4. Record a part payment in Bexio, but do not refresh yet. «Stornieren» must be refused. Now «Alle
   Stände abrufen»: the page must show «Teilweise bezahlt», the amount and the day.
5. Try to cancel that invoice in Bexio itself and write down what it says. If it does cancel, press
   «Stand abrufen», which must show «Storniert», and go on with step 7.
6. Remove the payment in Bexio, «Stand abrufen», then «Stornieren». Both sides must say cancelled.
   Write down which open amount Bexio shows.
7. Make a private person in Bexio with your last name and another address. Write a second invoice for the
   Location, and at the transfer choose «Anderen Kunden wählen» and search for the last name. In Bexio
   the person must be unchanged. The letter must show name and address of our invoice; the QR bill shows
   the person's own.
8. Under «Einstellungen → Bexio» choose a tax with another rate and save. Write a third invoice and transfer it. The
   page must say «Bexio kommt auf ein anderes Total», the invoice stays a draft, and Bexio has no draft
   left. Choose the right tax again and save.

- **Outcome A:** every step is as described. Cancel the second invoice and delete the third; the site
  can be used.
- **Outcome B:** a step is different. Stop, do not repeat the step, and pass on its number, the text on
  the page and what Bexio shows. Send no invoice to a customer before that is settled.

## Restore

There is no backup system (owner, 2026-12-31): the site is pre-launch and the repository is public, so a
workflow must never store a dump as an artifact. What exists:

| What | Where | Reach |
|---|---|---|
| Database, a mistake just now | Neon's restore window | 6 hours on Free, up to 7 days on Launch |
| Database, before a risky step | A Neon branch of `production`, made by hand | Until the branch is deleted |
| Media uploaded by staff | Only on the server | No copy |

`pg_dump` on the host is version 16 and cannot dump Neon 18, so **never run `pg_dump` on the server**.

### Restore production

There is no scripted restore into production. Use Neon's restore in its console: inside the window to a
point in time, otherwise from a branch made by hand.

Then finish in the app directory, because the content-block snapshot and the HTTP cache still
hold the old data, and run the `purge` action:

```sh
/usr/local/php85/bin/php bin/console cache:pool:clear cache.content_blocks
```

## Monitoring

**Sentry** reports production errors, in an EU organisation; that region cannot be changed later.
Put the DSN into `SENTRY_DSN`, then send a test and open the event:

```sh
/usr/local/php85/bin/php bin/console sentry:test
```

This event comes from the console, so it has no request part. Check that on the first error of a web
request: it must show no cookies, no request body and no IP address, in a header or anywhere else.
User-Agent, Referer, the URL and its query string do go out, and so does whatever an exception's
message quotes, a failed query's row included.

Sentry runs in production only. Each event carries the deployed sha as its release.

**Uptime** is a Sentry uptime monitor on `https://hochzeitslocation.ch/robots.txt`, every 5 minutes.
Use `/robots.txt`, not `/health`: it needs no database, so the check never wakes Neon. `/health`
queries the database and would keep the compute awake all month.

## Neon plan

Launch is the recommended plan, set to autoscale between 0.25 and 0.5 CU with scale-to-zero after
5 minutes. Even at 0.25 CU always on, it costs about USD 19 a month. Free is the fallback: 100
CU-hours a month, and running out suspends the compute until the month ends. With #19's
`stale-if-error`, public pages survive that for a day at most; `/admin`, inquiries and every
uncached page fail at once.

What wakes Neon: crawlers on filter-chip URLs, every `/admin` request, every inquiry and phone
reveal, the Statistik refresh button and the 03:15 cron job. The statistics
beacon does not: it writes a file.

**Review after a month.**

- On Launch, note the projected monthly cost after the first week, and again after the first month.
- On Free, read the CU-hours in Neon's console every week of the first month. If the month projects
  above 80, move to Launch.

## Known limits

**HTTP cache:** `HTTP_CACHE_MAX_BYTES` (5 GiB) and `HTTP_CACHE_MAX_FILES` (1,000,000) stay on `.env`'s
values. The file limit is the real bound, about 6.4 GB on disk at 1M files. Check whether the Hostpoint
quota counts blocks, and leave room for one 5-minute interval of overshoot. If the quota is tighter,
set both in `.env.local`.

**Mail from the cache guard:** `bin/cron-cache-guard` prints nothing within the limits. A mail with
`HTTP cache store: … bytes, … files.` means the store hit a limit and was emptied.

**PHP settings:** `expose_php=Off` in `public/.user.ini` has no effect, because PHP reads that
setting from `php.ini` only. `public/.htaccess` removes the `X-Powered-By` header instead.

**Rate limits:**

- The limiters count per server, in `var/share/prod/pools`. A second server would count separately.
- They now take a lock through `symfony/lock` (a `flock` store in `var/lock`), so parallel POSTs no
  longer overrun them.
- The inquiry and phone limiters count per IP, but their key is an HMAC of it with `APP_SECRET`, so
  neither a lock file's name nor a cached counter holds the address. The empty lock files stay until
  `lock-sweep` removes those older than 180 minutes, so up to about 27 hours.
- A repeat POST still costs a token, so a double click uses 2 of the 5 inquiries per hour.

**`--prune`:** `app:venues:import --prune` has no guard against an empty `venues/` folder: it would
unpublish every venue staff have not edited. `bin/prod-import` refuses it, so never run the command
directly against production.

**`deploy-gate`:** it is copied by hand. A deploy does not update it, so after a change to
`bin/deploy-gate`, repeat the `scp` and `chmod` of [step 3](#3-deploy-key-and-gate).

**Parked for the probe (not yet proven against Neon or Hostpoint):**

- The CLI's `zend.exception_ignore_args` and Hostpoint's `pm.max_requests`: see
  [step 2](#2-probe-the-account).
- Whether a Neon wake from suspend fits inside the 10 s connect timeout. libpq applies the timeout
  per IP address, so a host with several addresses can take longer.
- Whether `PGCHANNELBINDING=require` connects through the app's path, as `deploy/probe.sh` tests
  only the DSN path.
- Hostpoint's libpq version. Below 13 it ignores `PGCHANNELBINDING` silently; below 14 it has no
  SNI and needs the `endpoint=` form. That form downgrades the login, so it goes without
  `PGCHANNELBINDING`.

**Channel binding has one gap:** `bin/prod-import` runs with `sslmode=require` only. Until #63 a
worker's persistent connection opened before the setting stayed as it was; connections are no
longer persistent, so every request connects with the current setting.

## First-request errors (#63)

**What was seen.** On 2026-11-08 `/merkliste`, right after "Location merken", and `/konto` showed
"Da ist etwas schiefgelaufen" on a first request. A reload worked.

**Cause, as reproduced locally** (7 of 7 runs; this is not a statement about production, whose
logs of that day are not in the repository). `persistent: true` in `config/packages/doctrine.yaml`
kept one database connection per php-fpm worker. Neon closes idle connections when the compute
suspends after 5 idle minutes. The worker's next query then failed with
`Doctrine\DBAL\Exception\ConnectionLost`, "server closed the connection unexpectedly": one error
per worker, then fine. Only `/merkliste` with saved venues and `/konto` with a logged-in session
query the database and are not served from the HTTP cache, which is why the error showed there.
A slow wake alone gives a slow page, not an error.

**What changed.** No environment keeps a persistent connection (`ProductionConfigTest` pins it).
`Shared\Doctrine\Middleware\ConnectRetryMiddleware` repeats a failed connect once after 0.2 s.
Queries are never repeated.

**What stays.** With the database unreachable, an uncached request waits up to two connect
timeouts (2 × 10 s in production) before the error page, `/health` included. Cached public pages
keep answering through `stale-if-error`.

**Check after the deploy** (owner). Leave the site alone for 6 minutes. Then open `/merkliste`
with one saved venue, and `/konto` while logged in.

- Both load: the fix holds.
- An error page: look in Sentry for the exception class of that request and reopen #63 with it.

**Evidence for 2026-11-08** (owner, optional). In Sentry, search that day for `ConnectionLost` or
"server closed the connection unexpectedly" on `/merkliste` and `/konto`.

- A hit confirms the cause.
- No hit: the cause stays the local reproduction, and the check above decides.

**Not measured.** The connection setup time from Hostpoint to Neon, which every uncached request
now pays. If the check above shows slow pages, Neon's pooled endpoint (the `-pooler` host) is the
next thing to try.

## Venue classification (#68)

#68 brings two things. A console import, `app:venues:import-classification`, sets the Haupt-Art,
the weitere Arten, the Lage and the Stil of every venue from the sheet «Location-Zuordnung». And a
system rule: a venue that lies in a lake region (a region with `is_lake`, 7 of the 38) gets the
Lage "Am See" (`setting.lake`). No migration, no new table.

**The lake rule.** It runs on every region assignment: when a venue is created, moved, imported,
saved in the card "Regionen", and on every `app:venues:recompute-regions`. It only adds "Am See",
it never removes it:

- staff who untick "Am See" on a venue in a lake region see it come back at the next region
  assignment of that venue;
- a venue that leaves a lake region keeps "Am See" until staff untick it;
- "Am See" set by staff or the sheet on a venue in no lake region (Thunersee, Lac Léman …) stays.

**What the import does.** For each row of the sheet, in order:

- It finds the venue by column B "Slug (alt = neu)", as written, current or old slug; if B finds
  none, by the slug after `/location/` in column O "Neue URL (final)". O values such as `/zuerich`
  are not used. No case folding and no URL decoding: O covers the slugs B spells differently.
- Column E "Haupt-Art (final)" and F "Weitere Arten (max. 3)" together replace the Haupt-Art and
  all weitere Arten: an empty F leaves the venue with none.
- A non-empty G "Lage" replaces all Lage values; the first value becomes the main one, and "Am See"
  stays when the venue lies in a lake region. A non-empty H "Stil (Vorschlag)" replaces all Stil
  values. An empty G or H leaves that group as it is.
- The other five groups (suitable for, infrastructure, furniture, technology, surroundings) and
  "Apéro-Location" stay as they are.
- A row whose values equal the venue's is not written ("unchanged"). A row that changes something
  is one CMS save, with all that a save brings: one audit row (actor `console`), `cms_edited_at`
  set, and one purge of the page cache, which empties the whole store's index, so the cached pages
  show the change at once. No `purge` action needed.

What it does not do: it changes no slug (column O is #66's), no canton or town (column I), no
price, seats or ambience (columns J–N), and it never sets "Im Wald" (the sheet has no such value).

`cms_edited_at` matters for the folder import (§Content import): from now on it lists every
changed venue as `cms_edited` and leaves it alone. That is wanted, because a folder import would
otherwise replace the classification with the folder's terms. A venue the import left unchanged
is not stamped: after a folder import, run this import again (steps 4 to 6).

**1. What the deploy does.** `bin/deploy` runs `app:venues:recompute-regions` on every deploy
(§Regions (#60)). So the first deploy after #68 lands adds "Am See" to every venue in a lake
region, and purges the listings once. Its line in the deploy log ends with the new count:

```text
Venues: <n>. Changed: <n>, unchanged: <n>, without a region: <n>, lake added: <n>.
```

`lake added` counts the venues that got "Am See" in that run. Every later deploy runs it again and
prints `lake added: 0`, unless a venue entered a lake region in between.

**2. Before the import (read-only).** In the main checkout, with `make up` running, as in
§Regions (#60) step 3. Note the figures: step 7 compares them.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT count(*) AS without_main_kind FROM venues WHERE main_kind IS NULL;
SELECT term_group, count(*) FROM venue_terms WHERE term_group IN ('kind', 'setting', 'style') GROUP BY 1 ORDER BY 1;
SELECT count(*) AS lake FROM venue_terms WHERE term_group = 'setting' AND term_code = 'lake';
SQL
```

**3. Put the sheet on the server.** The input is the snapshot in the repository,
`docs/harness/workbook/Location-Zuordnung.csv`, or a fresh export of «Location-Zuordnung» as CSV
(comma-separated, UTF-8). Keep the first row as it is: the import finds its columns by the header
names. From the main checkout:

```sh
scp docs/harness/workbook/Location-Zuordnung.csv "$PROD_SSH":location-zuordnung.csv
```

**4. Dry runs.** Over SSH, in the app directory. Neither command writes with `--dry-run`:

```sh
cd ~/www/hochzeitslocation.ch
/usr/local/php85/bin/php bin/console app:venues:recompute-regions --dry-run
/usr/local/php85/bin/php bin/console app:venues:import-classification ~/location-zuordnung.csv --dry-run
```

The first must end with `lake added: 0`: the deploy of step 1 has done it. Above 0, run it once
without `--dry-run`; it adds "Am See" and purges the listings.

The second prints one line, then a list for each count above 0:

```text
Dry run: Rows: <n>. Changed: <n>, unchanged: <n>, unmatched: <n>, invalid: <n>, conflict: <n>, duplicate: <n>, refused: <n>. Ignored after row <r>: <n>.
```

`Rows` counts the venue rows, up to the first empty row; `Ignored after row` counts the notes and
the count table below it. `Changed` is what a real run would write. On the snapshot of 2026-12-13
the sheet itself reads as 249 rows, none invalid, 19 ignored after row 251. How many of them match
a venue in production is not known before this dry run.

| Heading | A line | Meaning | What to do |
|---|---|---|---|
| `Unmatched: <n>` | `row 5: slug 'gibt-es-nicht', new URL none` (or `new URL '<slug>'`) | Neither B nor O names a venue | Correct B or O in the sheet, or the venue's slug in the CMS; run again |
| `Invalid, not applied: <n>` | `row 6: column G: unknown value 'Am Meer'` (several joined with `; `) | A value that is no label, a missing Haupt-Art, more than 3 weitere Arten, or the Haupt-Art among them. Nothing of that row is written | Correct the cell; run again |
| `Conflict (slug and new URL name two venues), not applied: <n>` | `row 2: slug 'a' is #1, new URL 'b' is #2` | B and O point at two different venues | Decide which venue the row means and correct B or O |
| `Duplicate (venue already set by an earlier row), not applied: <n>` | `row 4: #2 <slug>, already set by row 3` | Two rows name one venue; the first wins | Delete or correct the later row |
| `Refused: <n>` | `row <r>: #<number> <slug>: <message>` | The venue's rules refused the save, or staff saved the venue during the run | Open the venue in the CMS, card "Merkmale"; or run again |
| `No town (canton and town: app:venues:report-place-gaps): <n>` | `row 2: #12 <slug> (Region alt: Luzern)` | The venue has no town; column I shows the old region text. Information only, the row is applied | Staff choose canton and town, §Regions (#60) step 3 |
| `Am See without a lake region: <n>` | `row 2: #12 <slug>` | The sheet says "Am See", but the venue lies in no lake region. Information only, the row is applied | Staff state the See or Gegend in the card "Regionen", or untick "Am See" |

The command exits 0 whatever the lists hold. It exits 1 only when the file cannot be read or its
first row lacks one of the columns B, E, F, G, H, I, O by name; then nothing was written.

**5. The real run.** When the dry run's lists are what the owner accepts:

```sh
/usr/local/php85/bin/php bin/console app:venues:import-classification ~/location-zuordnung.csv
```

Its line is the dry run's without `Dry run: `. Rows in the lists are not written; correct them
and run again, any number of times.

**6. Check.** The dry run again:

```sh
/usr/local/php85/bin/php bin/console app:venues:import-classification ~/location-zuordnung.csv --dry-run
```

It must say `Changed: 0`. Above 0: a staff save or a deploy came in between, or a row was refused.
Read the `Refused` list and run step 5 again. Then delete the file: `rm ~/location-zuordnung.csv`.

**7. After (read-only).** Repeat the queries of step 2. `without_main_kind` should not have grown,
and the `kind`, `setting` and `style` counts follow the sheet. The `lake` count is not smaller:
neither the rule nor a row with "Am See" in a lake region removes it, but a row with a non-empty G
without "Am See" for a venue in no lake region does.

**Undo.** There is no undo command. Every changed venue has its audit row in `/admin/audit-log`
(actor `console`), which names it and the changed fields. To set one venue back, staff edit it in
the CMS. To set them all back, see [Restore](#restore). The lake rule goes
with a revert of the #68 commits (§Going back); the "Am See" values it added stay as data.

## Missing venues (#82)

Three venues of the owner's list (R-41) were checked against the content folders and the workbook «Location-Zuordnung». One is really missing.

1. **What changes.** One new folder, `content/venues/silo-rooftop-kemptthal/` (SILO Rooftop, Kemptthal ZH: name, package, Haupt-Art, capacity, address, contact, terms, summary; no photos, no description, no coordinates). Lenkerhof Gourmet Spa Resort has a content folder as "Restaurant Bühlberg by Lenkerhof" (`restaurant-buehlberg-by-lenkerhof-61603794`) and gets nothing new; whether production holds it, the dry run shows (outcome A: unchanged or kept; created → outcome B). Klostergarten Rheinau is closed and gets no page.
2. **Before.** The folder is in the main checkout's git-ignored `content/venues/` (the CTO copies it there; it is never committed). If #65 changed the format before this run, the dry run's validation names the field to change in `venue.yaml`.
3. **Dry run.** `sh bin/prod-import import-dry`. Do not run `export` for this: SILO is not in the Wix CSV, and `export` only writes the folders of CSV rows and removes none.
   - **Outcome A:** the summary says `1 created`, and every other venue is unchanged or in the list of kept (staff-edited) venues. Go on with step 4.
   - **Outcome B:** more than one created, or any updated or failed. Production differs from the folders. Read the listed venues first and decide before the real run; do not run step 4 blind.
4. **Real run.** `sh bin/prod-import all` (import, then sync, then purge).
5. **Check.** `/location/silo-rooftop` answers 200 (or the slug with the town suffix, `silo-rooftop-kemptthal`, if the plain slug was taken), and the venue shows in the listing for canton Zürich. The map stays empty, because the folder has no coordinates: set the pin in the CMS ("Adresse & Lage", or "Ortsmitte übernehmen").
6. **Afterwards (not part of #82).** Photos and a description from the venue, through the CMS. The `Neue URL (final)` values of lines 374 (Lenkerhof) and 420 (SILO) in `docs/harness/workbook/Location-Zuordnung.csv` (they still name the old Wix slugs, so #68's import reports both unmatched), and the redirect targets of the Redirect-Map (#66).

## Partner und Backlink (#84)

- **Review:** partner submissions from `/backlink` land in `/admin/partner` ("Partner" in the sidebar, count = new submissions). "Freigeben" puts the partner on `/partner` and purges the page cache; "Ablehnen" takes an approved one off again. Rejected rows are kept. No mail goes out, to the sender or to staff.
- **Nightly link check:** `bin/cron-daily` step `partner-links` runs `app:portal:check-partner-links --quiet`. It visits every partner that is not rejected, the least recently checked first, at most 200 a night: one GET, 10 s idle and 20 s in all, at most 3 redirects, the first megabyte of the page. Private and reserved addresses are refused on every hop (`NoPrivateNetworkHttpClient`). A link counts when an `href` points at `hochzeitslocation.ch` or `www.hochzeitslocation.ch` (the host of `DEFAULT_URI`); anything else, an unreachable site included, is "nicht gefunden". The queue shows the result and its time. A good night prints nothing; a failed database write prints `<id>: <reason>` and fails the chain.
- **By hand:** `bin/console app:portal:check-partner-links --dry-run` prints each website's finding and writes nothing; without `--dry-run` it records like the nightly run.
- **Logos:** originals in `MEDIA_ROOT/partners/<id>.<ext>`, variants in `public/media/partners/<id>-<width>.<format>`. Both are kept by the deploy (`public/media/` is protected).
- **Badge files:** `public/badge/hochzeitslocation-{hell,dunkel}.{svg,png}` are copies of the logo. When the badge design arrives, replace the four files under the same names; the embed codes already out there keep working.

## Page texts (#75)

#75 brings one console import, `app:cms:import-page-texts`. It writes the texts of the sheet
«Toni Texte» into the landing pages of #66: title, meta description, H1, intro, the three sections
and the FAQ. Only rows with the status "fertig" are written. No migration, no new table.

**What the import does.** For each row of the sheet, in order:

- Column A "Status" decides: only `fertig` is read further (case and surrounding spaces do not
  matter). `offen`, `Review` and every other value are counted as `not fertig` and left alone.
- Column E "URL" names the page: one leading and one trailing `/` are dropped, and the rest must
  be a landing page's slug exactly, with no case folding. `/zuerich` is the page `zuerich`,
  `/zuerich/hochzeitssaal` the page `zuerich/hochzeitssaal`. `/` and every URL without a landing
  page are listed, never guessed. A second "fertig" row for a page already handled is listed and
  not written: the first row wins.
- A "fertig" row is the page's whole text set. K "Title", M "Meta-Description", O "H1" and
  P "Einleitung" replace the page's; an empty cell clears that field, and the page shows its
  fallback again. The pairs Q/R, S/T and U/V ("H2 – Abschnitt n" / "Text – Abschnitt n") become
  the sections, in sheet order; an empty pair drops the section. A pair with only a heading or only
  a text is skipped and listed; the other sections and fields are written.
- W "FAQ" holds the entries, separated by one blank line: the first line of an entry is the
  question and ends with `?`, the lines below it are the answer. A further block whose first line
  does not end with `?` is one more paragraph of the answer above it. An empty W clears the FAQ.
  A W that cannot be split (text before the first question, a question without an answer) leaves
  the page's FAQ as it is and is listed; the other fields of the row are written.
- Markdown in a cell stays Markdown: the page renders `[Text](/pfad)` as a link.
- A row whose texts equal the page's is not written ("unchanged"), so a second run changes
  nothing. A row that changes something is one CMS save (`SaveLandingPage`), with all that a save
  brings: its limits, the stale check, one audit row (actor `console`) and one purge of the
  listings, the landing pages with them, so the cached pages show the change at once. No `purge`
  action needed.

**The sheet wins over the back office. A page that staff edited after an import is overwritten by
the next run of its "fertig" row**: the import compares the row with the page and cannot tell a
re-run from a later delivery. To keep a staff edit, put the same text into Toni's sheet, or set
the row's status away from "fertig" before the next run.

What it does not do: it changes no name, slug, type, region, criteria, parent, main keyword or
`indexable` of a page (those are #66's and the back office's); it reads none of the columns B–D,
F–J, L, N and X–AB (X "Interne Links" included: the links belong in the texts); and it creates
no page, so a URL without a landing page stays in the list until one exists.

**1. Export the sheet.** Open «Toni Texte» and use File → Download → Comma-separated values
(.csv). The download holds only the open tab, so open «Toni Texte» first. The snapshot in the
repository, `docs/harness/workbook/Toni Texte.csv`, has the same shape. Keep the first row and the
order of the columns as they are: the import reads the columns by position, and refuses a file
whose first row does not have `Status` in A, `URL` in E, `H1` in O, and K, M, P, W starting with
`Title`, `Meta`, `Einleitung`, `FAQ`. The import reads up to the first empty row; Toni's notes
below it are only counted.

**2. Before the import (read-only).** In the main checkout, with `make up` running, as in
§Venue classification (#68) step 2. Keep the output: step 7 compares it.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT slug, title IS NOT NULL AS has_title, jsonb_array_length(sections) AS sections, jsonb_array_length(faq) AS faq, updated_at FROM landing_pages ORDER BY slug;
SQL
```

**3. Put the sheet on the server.** From the main checkout (or from the download folder for a
fresh export):

```sh
scp "docs/harness/workbook/Toni Texte.csv" "$PROD_SSH":toni-texte.csv
```

**4. Dry run.** Over SSH, in the app directory. Nothing is written with `--dry-run`:

```sh
cd ~/www/hochzeitslocation.ch
/usr/local/php85/bin/php bin/console app:cms:import-page-texts ~/toni-texte.csv --dry-run
```

It prints one line, then a list for each heading below that has a row:

```text
Dry run: Rows: <n>. Changed: <n>, unchanged: <n>, not fertig: <n>, unknown URL: <n>, duplicate: <n>, refused: <n>. Ignored after row <r>: <n>.
```

`Rows` counts the page rows, up to the first empty row; `Ignored after row` counts the rows below
it. `Changed` is what a real run would write. The dry run does not save, so it cannot see a
refusal: a text over a limit shows only in step 5's `Refused` list. On the snapshot of 2026-12-13
no row is "fertig" (63 `offen`, 23 `Review`): the dry run prints `Dry run: Rows: 86. Changed: 0,
unchanged: 0, not fertig: 86, unknown URL: 0, duplicate: 0, refused: 0. Ignored after row 88: 2.`,
and a real run on it changes nothing.

| Heading | A line | Meaning | What to do |
|---|---|---|---|
| `Unknown URL: <n>` | `row 5: '/ratgeber/hochzeit-kosten'` | No landing page has this slug. `/`, `/in-meiner-naehe`, `/die-schoensten-hochzeitslocations`, `/ratgeber/…` and `/ueber-uns` have none: their texts have no page to go to yet | A typo: correct E in the sheet and run again. One of those pages: nothing, the row waits |
| `Duplicate, not applied: <n>` | `row 9: zuerich, already handled by row 4` | Two "fertig" rows name one page; the first is written | Delete the later row or correct its URL |
| `Refused: <n>` | `row 4: zuerich: <message>` | The save refused the texts: a limit (title 120, meta description 320, H1 120, heading 120, question 200, intro, section text and answer 5000 characters, at most 20 FAQ entries), a NUL or broken character, or `The landing page "zuerich" was changed after it was loaded.` when staff saved the page during the run. Nothing of that row is written | Shorten the cell in the sheet; for the stale message, run again |
| `FAQ not split, FAQ left as it was: <n>` | `row 4: zuerich` | W has text before the first question, or a question without an answer. The row's other fields are written | Correct W (question on its own line ending with `?`, a blank line between entries); run again |
| `Incomplete section, skipped: <n>` | `row 4: section 2 has a heading without text` (or `a text without heading`) | One half of a section pair is empty. The other sections and fields are written | Fill or empty both cells of the pair; run again |
| `Ignored after row <r>: <n>` (in the first line) | — | The rows below the first empty row are not read | Normally Toni's notes. If page rows are among them, delete the empty row above them |

The lists name only "fertig" rows that found their page. The command exits 0 whatever the lists
hold. It exits 1 only when the file cannot be read or is not the «Toni Texte» sheet (`"<file>" is
not the «Toni Texte» sheet: …`); then nothing was written.

**5. The real run.** When the dry run's lists are what the owner accepts:

```sh
/usr/local/php85/bin/php bin/console app:cms:import-page-texts ~/toni-texte.csv
```

Its line is the dry run's without `Dry run: `. Rows in the lists are not written, or only in part
as the table says; correct them in the sheet and run steps 1, 3 and 5 again, any number of times.

**6. Check.** The dry run again:

```sh
/usr/local/php85/bin/php bin/console app:cms:import-page-texts ~/toni-texte.csv --dry-run
```

It must say `Changed: 0`. Above 0: a staff save came in between, or a row was refused; read step
5's `Refused` list and run step 5 again. Then open two of the changed pages, for example
`/zuerich`: title, H1, intro, sections and FAQ show, and the links work. Delete the file:
`rm ~/toni-texte.csv`.

**7. After (read-only).** Repeat the query of step 2. The pages of the changed rows have a title,
their sections and FAQ counts follow the sheet, and their `updated_at` is the run's time; every
other page is as before.

**Undo.** There is no undo command. Every changed page has its audit row in `/admin/audit-log`
(actor `console`, subject `landing_page` and the slug) with the command it ran. To set one
page back, change its row in the sheet and run again (or, from #76, edit it in the back office and
set the row away from "fertig"). To set them all back, see [Restore](#restore).

## Form cleanup (#83)

#83 removes every «Ausstattung» field the owner struck (the tab's «Gestrichen» lines) and the leftovers of
older forms, so that Grill, Party, Mobiliar, Catering and Parkplätze exist once. One migration,
`Version20261213180346` (M1), changes data and schema together, in one transaction:

- the venue's legal name is filled from its CRM company where the venue has none (trimmed, at most 150
  characters);
- `venue_translations.opening_hours` and `capacity_note` become the last paragraphs of the same row's
  `description`, after a lead-in (de «Öffnungszeiten:» / «Kapazität:», fr, it and en their own, any other
  locale the German one); both columns go;
- `capacity_seated` becomes the venue's maximum where it is set (the minimum never passes it, a NULL
  minimum stays NULL); the column goes;
- the new `venues.catering` (`in_house`, `in_house_or_own`, `own_only`, `fixed_partner`) is read from
  `own_catering` and the amenity ticks `own_kitchen`, `catering_available` and `external_caterers`, first
  match wins: `fixed_caterer` → `fixed_partner`; own catering (`allowed` or the external tick) together with an
  in-house tick → `in_house_or_own`; own alone → `own_only`; in-house alone → `in_house`; then
  `own_catering` and the three ticks go;
- every room takes its venue's daylight answer (`rooms.daylight`), and `venues.daylight` goes; a room's
  own guest range fills its empty banquet range where min ≤ max holds; the room columns for guests
  min/max, apéro min, seminar, concert, height and floor go, and so does `venues.max_room_height_m`;
- new empty columns: `venues.corkage_rappen`, `overnight_rooms`, `parking_spaces`, `parking_free`;
- merges, never doubled: `surroundings.barbecue` → `dining.grill`, `amenity.parking_area` →
  `amenity.parking`, `furniture.chairs`, `furniture.tables` and `vendor.furniture` → the new
  `service.furniture_included` («Tische und Stühle inklusive»);
- «Nutzung» is one choice: a venue keeps its usage term of the lowest position, and a unique index holds
  it to one from now on;
- the struck codes leave `venue_terms` and `taxonomy_terms`, the groups `suitable_for`, `furniture` and
  `vendor` whole; positions are renumbered 1..n in their old order. 92 terms in 14 groups stay.

M1 is not additive: it drops columns and codes the old code reads (deploy window below). It locks its
tables against writers, prints its counts as `#83 pre:` lines, and checks the result before the commit:
a failed postcondition or any error rolls the whole migration back, and the deploy stops with the app
unchanged. It has no precondition that can stop it: every step is total.

**0. Backup.** Make a Neon branch right before the deploy, named `pre-83-<date>`, so a bad run can be
undone. The branch is the only copy of the struck values (Undo below; §Restore production). Keep it
until the owner has checked the site after the deploy.

**1. Before the deploy (read-only).** In the main checkout, with `make up` running, as in §CRM one
Eintrag per Location (#56) step 1. The query writes nothing. Its labels are those of M1's `#83 pre:`
lines in the deploy log, in the same order. It is not M1's own text, word for word, but counts the same
things on the schema before the deploy. It reads `venues.legal_name` through `to_jsonb(v)`, so it runs
even when #79's migration (`Version20261213150938`, which adds that column) comes with the same deploy;
then it counts 0 legal names set, as M1 will. In the same way it reads `venue_partners` only when
`to_regclass` finds the table, through `query_to_xml`, because #70's migration (`Version20261213055702`)
creates it and may come with the same deploy; then no venue has a partner, as M1 will count. The "Vendors"
list below does the same.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
WITH vt AS (
    SELECT venue_id,
        bool_or(term_group = 'surroundings' AND term_code = 'barbecue') AS grill_source,
        bool_or(term_group = 'dining' AND term_code = 'grill') AS grill,
        bool_or(term_group = 'amenity' AND term_code = 'parking_area') AS parking_source,
        bool_or(term_group = 'amenity' AND term_code = 'parking') AS parking,
        bool_or((term_group = 'furniture' AND term_code IN ('chairs', 'tables')) OR (term_group = 'vendor' AND term_code = 'furniture')) AS furniture_source,
        bool_or(term_group = 'service' AND term_code = 'furniture_included') AS furniture,
        bool_or(term_group = 'amenity' AND term_code = 'external_caterers') AS own_tick,
        bool_or(term_group = 'amenity' AND term_code IN ('catering_available', 'own_kitchen')) AS in_house_tick,
        bool_or(term_group = 'vendor' AND term_code <> 'furniture') AS vendor_tick,
        count(*) FILTER (WHERE term_group = 'usage') AS usages
    FROM venue_terms
    GROUP BY venue_id
), partnered AS (
    SELECT DISTINCT x::text AS venue_id
    FROM unnest(xpath('//venue_id/text()', CASE WHEN to_regclass('venue_partners') IS NOT NULL THEN query_to_xml('SELECT venue_id FROM venue_partners', false, false, '') END)) AS x
), c AS (
    SELECT v.capacity_seated, v.capacity_min, v.capacity_max, v.daylight, v.max_room_height_m, v.own_catering,
        to_jsonb(v) ->> 'legal_name' AS legal_name, btrim(crm.legal_name) AS crm_legal_name,
        COALESCE(v.own_catering = 'allowed', FALSE) OR COALESCE(vt.own_tick, FALSE) AS own,
        COALESCE(vt.in_house_tick, FALSE) AS in_house,
        COALESCE(vt.grill_source, FALSE) AS grill_source, COALESCE(vt.grill, FALSE) AS grill,
        COALESCE(vt.parking_source, FALSE) AS parking_source, COALESCE(vt.parking, FALSE) AS parking,
        COALESCE(vt.furniture_source, FALSE) AS furniture_source, COALESCE(vt.furniture, FALSE) AS furniture,
        COALESCE(vt.vendor_tick, FALSE) AS vendor_tick,
        EXISTS (SELECT 1 FROM rooms r WHERE r.venue_id = v.id) AS has_room,
        EXISTS (SELECT 1 FROM partnered p WHERE p.venue_id = v.id::text) AS has_partner
    FROM venues v
    LEFT JOIN vt ON vt.venue_id = v.id
    LEFT JOIN crm_companies crm ON crm.venue_id = v.id
), cat AS (
    SELECT c.*, CASE
        WHEN own_catering = 'fixed_caterer' THEN 'fixed_partner'
        WHEN own AND in_house THEN 'in_house_or_own'
        WHEN own THEN 'own_only'
        WHEN in_house THEN 'in_house'
    END AS catering
    FROM c
), t AS (
    SELECT description IS NULL OR btrim(description) = '' AS description_empty,
        btrim(opening_hours) <> '' AS opening_hours, btrim(capacity_note) <> '' AS capacity_note,
        char_length(summary) > 160 AS long_summary
    FROM venue_translations
), r AS (
    SELECT r.capacity_min, r.capacity_max, r.capacity_banquet_min, r.capacity_banquet_max, b.banquet_max,
        COALESCE(r.capacity_banquet_min, CASE WHEN b.banquet_max IS NULL OR r.capacity_min <= b.banquet_max THEN r.capacity_min END) AS banquet_min,
        num_nonnulls(r.capacity_apero_min, r.capacity_seminar_min, r.capacity_seminar_max, r.capacity_concert_min, r.capacity_concert_max, r.height_m, r.floor_material) > 0 AS struck,
        rv.daylight IS NOT NULL AS of_daylight_venue
    FROM rooms r
    JOIN venues rv ON rv.id = r.venue_id
    CROSS JOIN LATERAL (SELECT COALESCE(r.capacity_banquet_max, CASE WHEN r.capacity_banquet_min IS NULL OR r.capacity_max >= r.capacity_banquet_min THEN r.capacity_max END) AS banquet_max) b
), d (ord, term_group, term_code) AS (VALUES
    (38, 'suitable_for', 'wedding'), (39, 'suitable_for', 'family_celebration'),
    (40, 'suitable_for', 'birthday'), (41, 'suitable_for', 'club_event'),
    (42, 'suitable_for', 'party_celebration'), (43, 'suitable_for', 'class_reunion'),
    (44, 'suitable_for', 'private_event'), (45, 'suitable_for', 'meeting'),
    (46, 'suitable_for', 'conference'), (47, 'suitable_for', 'congress'),
    (48, 'suitable_for', 'corporate_event'), (49, 'suitable_for', 'general_assembly'),
    (50, 'suitable_for', 'apero'), (51, 'suitable_for', 'team_event'),
    (52, 'suitable_for', 'christmas_party'), (53, 'suitable_for', 'concert'),
    (54, 'suitable_for', 'theatre'), (55, 'suitable_for', 'party'),
    (56, 'suitable_for', 'sports_event'), (57, 'suitable_for', 'trade_fair'),
    (58, 'suitable_for', 'public_event'), (59, 'infrastructure', 'shower'),
    (60, 'infrastructure', 'heating_ventilation'), (61, 'infrastructure', 'kitchen'),
    (62, 'infrastructure', 'backstage_rooms'), (63, 'infrastructure', 'lectern'),
    (64, 'furniture', 'flipchart'), (65, 'furniture', 'magnetic_board'),
    (66, 'furniture', 'moderation_kit'), (67, 'technology', 'interpreting_system'),
    (68, 'technology', 'tv_screens'), (69, 'surroundings', 'spa_wellness'),
    (70, 'surroundings', 'golf'), (71, 'dining', 'organic'), (72, 'dining', 'diabetic'),
    (73, 'dining', 'anything_possible'), (74, 'language', 'es'), (75, 'language', 'pt'),
    (76, 'language', 'nl'), (77, 'language', 'cs'), (78, 'language', 'ru'), (79, 'language', 'hu'),
    (80, 'language', 'ro'), (81, 'vendor', 'flowers_decor'), (82, 'vendor', 'photography'),
    (83, 'vendor', 'videography'), (84, 'vendor', 'officiant'), (85, 'vendor', 'dj'),
    (86, 'vendor', 'musicians'), (87, 'vendor', 'wedding_planner')
)
SELECT label, n FROM (
    SELECT 1 AS ord, 'venues' AS label, (SELECT count(*) FROM cat) AS n
    UNION ALL SELECT 2, 'legal_name set', (SELECT count(*) FROM cat WHERE legal_name IS NOT NULL)
    UNION ALL SELECT 3, 'legal_name fill from crm', (SELECT count(*) FROM cat WHERE legal_name IS NULL AND crm_legal_name <> '' AND char_length(crm_legal_name) <= 150)
    UNION ALL SELECT 4, 'legal_name conflict', (SELECT count(*) FROM cat WHERE legal_name IS NOT NULL AND crm_legal_name <> legal_name AND crm_legal_name <> '')
    UNION ALL SELECT 5, 'legal_name crm too long', (SELECT count(*) FROM cat WHERE legal_name IS NULL AND char_length(crm_legal_name) > 150)
    UNION ALL SELECT 6, 'opening_hours set', (SELECT count(*) FROM t WHERE opening_hours)
    UNION ALL SELECT 7, 'capacity_note set', (SELECT count(*) FROM t WHERE capacity_note)
    UNION ALL SELECT 8, 'description empty', (SELECT count(*) FROM t WHERE description_empty)
    UNION ALL SELECT 9, 'description empty, text moved', (SELECT count(*) FROM t WHERE description_empty AND (opening_hours OR capacity_note))
    UNION ALL SELECT 10, 'capacity_seated set', (SELECT count(*) FROM cat WHERE capacity_seated IS NOT NULL)
    UNION ALL SELECT 11, 'capacity_seated <> max', (SELECT count(*) FROM cat WHERE capacity_seated <> capacity_max)
    UNION ALL SELECT 12, 'capacity_seated < max', (SELECT count(*) FROM cat WHERE capacity_seated < capacity_max)
    UNION ALL SELECT 13, 'capacity_seated < min', (SELECT count(*) FROM cat WHERE capacity_seated < capacity_min)
    UNION ALL SELECT 14, 'catering signal', (SELECT count(*) FROM cat WHERE own_catering IS NOT NULL OR own OR in_house)
    UNION ALL SELECT 15, 'catering fixed_partner', (SELECT count(*) FROM cat WHERE catering = 'fixed_partner')
    UNION ALL SELECT 16, 'catering in_house_or_own', (SELECT count(*) FROM cat WHERE catering = 'in_house_or_own')
    UNION ALL SELECT 17, 'catering own_only', (SELECT count(*) FROM cat WHERE catering = 'own_only')
    UNION ALL SELECT 18, 'catering in_house', (SELECT count(*) FROM cat WHERE catering = 'in_house')
    UNION ALL SELECT 19, 'daylight set', (SELECT count(*) FROM cat WHERE daylight IS NOT NULL)
    UNION ALL SELECT 20, 'daylight set, no room', (SELECT count(*) FROM cat WHERE daylight IS NOT NULL AND NOT has_room)
    UNION ALL SELECT 21, 'rooms of daylight venues', (SELECT count(*) FROM r WHERE of_daylight_venue)
    UNION ALL SELECT 22, 'rooms capacity set', (SELECT count(*) FROM r WHERE capacity_min IS NOT NULL OR capacity_max IS NOT NULL)
    UNION ALL SELECT 23, 'rooms banquet filled', (SELECT count(*) FROM r WHERE banquet_min IS DISTINCT FROM capacity_banquet_min OR banquet_max IS DISTINCT FROM capacity_banquet_max)
    UNION ALL SELECT 24, 'rooms capacity not carried', (SELECT count(*) FROM r WHERE (capacity_min IS NOT NULL AND banquet_min IS DISTINCT FROM capacity_min) OR (capacity_max IS NOT NULL AND banquet_max IS DISTINCT FROM capacity_max))
    UNION ALL SELECT 25, 'rooms struck data', (SELECT count(*) FROM r WHERE struck)
    UNION ALL SELECT 26, 'max_room_height set', (SELECT count(*) FROM cat WHERE max_room_height_m IS NOT NULL)
    UNION ALL SELECT 27, 'merge dining.grill sources', (SELECT count(*) FROM cat WHERE grill_source)
    UNION ALL SELECT 28, 'merge dining.grill already', (SELECT count(*) FROM cat WHERE grill_source AND grill)
    UNION ALL SELECT 29, 'merge dining.grill after', (SELECT count(*) FROM cat WHERE grill_source OR grill)
    UNION ALL SELECT 30, 'merge amenity.parking sources', (SELECT count(*) FROM cat WHERE parking_source)
    UNION ALL SELECT 31, 'merge amenity.parking already', (SELECT count(*) FROM cat WHERE parking_source AND parking)
    UNION ALL SELECT 32, 'merge amenity.parking after', (SELECT count(*) FROM cat WHERE parking_source OR parking)
    UNION ALL SELECT 33, 'merge service.furniture_included sources', (SELECT count(*) FROM cat WHERE furniture_source)
    UNION ALL SELECT 34, 'merge service.furniture_included already', (SELECT count(*) FROM cat WHERE furniture_source AND furniture)
    UNION ALL SELECT 35, 'merge service.furniture_included after', (SELECT count(*) FROM cat WHERE furniture_source OR furniture)
    UNION ALL SELECT 36, 'usage > 1', (SELECT count(*) FROM vt WHERE usages > 1)
    UNION ALL SELECT 37, 'usage rows removed', (SELECT COALESCE(sum(usages - 1), 0)::bigint FROM vt WHERE usages > 0)
    UNION ALL SELECT d.ord, 'delete ' || d.term_group || '.' || d.term_code, (SELECT count(*) FROM venue_terms x WHERE x.term_group = d.term_group AND x.term_code = d.term_code) FROM d
    UNION ALL SELECT 88, 'vendor ticks, no partner', (SELECT count(*) FROM cat WHERE vendor_tick AND NOT has_partner)
    UNION ALL SELECT 89, 'summary > 160', (SELECT count(*) FROM t WHERE long_summary)
) q
ORDER BY ord;
SQL
```

No expected figure is written here: production's counts are known only when the owner has run the
query. No row stops M1. Counts are venues unless the row says rows or rooms.

| Row | Must be | Meaning, and what to do |
|---|---|---|
| venues | any | All venues, every status. M1 checks the same number afterwards (P-venues) |
| legal_name set | any | Venues with their own legal name. They keep it |
| legal_name fill from crm | any | Venues without a legal name whose CRM company has one of 1–150 characters: they get it, trimmed |
| legal_name conflict | the owner decides | Venue and CRM name differ. The venue keeps its own; the CRM keeps its own. List them with the query "Legal names" below and keep the list; staff align them by hand |
| legal_name crm too long | any | The CRM name is longer than 150 characters, so the venue stays without one. Same list; staff enter a shorter one by hand in the editor |
| opening_hours set | any | Translation rows whose opening hours move into the description. Nothing is lost on the page |
| capacity_note set | any | The same for the capacity note |
| description empty | any | Translation rows without a description. Informational |
| description empty, text moved | ≤ description empty | Of those, the rows that get a description of the moved text alone |
| capacity_seated set | any | Venues with a seated figure; it becomes their maximum |
| capacity_seated <> max | ≤ capacity_seated set | Their maximum changes |
| capacity_seated < max | ≤ capacity_seated <> max | **Their maximum drops**, so they leave listing filters for more guests than the seated figure. That is the rule (R17: the banquet figure is the seated one). Above 0: list them with the query "Capacity" below and keep the list |
| capacity_seated < min | any | Their minimum drops to the seated figure too |
| catering signal | the sum of the four rows below | Venues with `own_catering` or one of the three catering ticks; each gets exactly one catering value (P-catering) |
| catering fixed_partner | any | A fixed caterer (`own_catering` = `fixed_caterer`) |
| catering in_house_or_own | any | In-house catering, and own catering allowed |
| catering own_only | any | Own catering only |
| catering in_house | any | In-house catering only |
| daylight set | any | Venues with a daylight answer |
| daylight set, no room | the owner decides | **Their answer is lost**: daylight is a room's answer now, and they have no room. List them with the query "Daylight" below and keep the list, so staff can add a room with its daylight |
| rooms of daylight venues | any | Rooms that take their venue's answer (P-daylight) |
| rooms capacity set | any | Rooms with their own guest range, which goes |
| rooms banquet filled | ≤ rooms capacity set | Of those, the rooms whose empty banquet range takes it |
| rooms capacity not carried | any | Rooms whose own range cannot go into the banquet range (the banquet range is set already, or min ≤ max would break). The value is lost; only the Neon branch has it |
| rooms struck data | any | Rooms with an apéro minimum, seminar or concert range, height or floor. Lost, as decided |
| max_room_height set | any | Venues with a tallest-room height. Lost, as decided |
| merge dining.grill sources | any | Venues with `surroundings.barbecue` |
| merge dining.grill already | ≤ sources | Of those, the venues that have `dining.grill` already; they get no second row |
| merge dining.grill after | any | Venues with `dining.grill` afterwards (P-merge-dining.grill) |
| merge amenity.parking sources | any | Venues with `amenity.parking_area` |
| merge amenity.parking already | ≤ sources | Of those, the venues with `amenity.parking` already |
| merge amenity.parking after | any | Venues with `amenity.parking` afterwards |
| merge service.furniture_included sources | any | Venues with `furniture.chairs`, `furniture.tables` or `vendor.furniture` |
| merge service.furniture_included already | 0 | The code is new with M1 |
| merge service.furniture_included after | = sources | Venues with `service.furniture_included` afterwards |
| usage > 1 | the owner decides | Venues with more than one «Nutzung»; each keeps the one of the lowest position (`exclusive`, then `multiple_weddings`, then `wedding_and_regular`). List them with the query "Usage" below and keep the list |
| usage rows removed | any | The usage rows that go |
| delete `<group>.<code>` (50 rows) | any | Venue rows of each struck code, deleted with nothing carried. Informational |
| vendor ticks, no partner | any | Venues that ticked a Dienstleister (florist, photographer, …) and have no Partner-Dienstleister row. The ticks go with the group `vendor`. List them with the query "Vendors" below; staff can add the partners in the editor |
| summary > 160 | any | Translation rows whose summary is longer than 160 characters. M1 keeps them; the content format and the editor take 160 from #83. List them with the query "Summaries" below; see Content folders |

The lists. Keep each result: after M1, the columns and codes they read are gone.

```sql
-- Legal names: the conflicts and the CRM names too long for the venue.
SELECT v.number, v.name, CASE WHEN to_jsonb(v) ->> 'legal_name' IS NULL THEN 'crm too long' ELSE 'conflict' END AS reason, to_jsonb(v) ->> 'legal_name' AS venue_legal_name, btrim(c.legal_name) AS crm_legal_name FROM venues v JOIN crm_companies c ON c.venue_id = v.id WHERE (to_jsonb(v) ->> 'legal_name' IS NOT NULL AND btrim(c.legal_name) <> to_jsonb(v) ->> 'legal_name' AND btrim(c.legal_name) <> '') OR (to_jsonb(v) ->> 'legal_name' IS NULL AND char_length(btrim(c.legal_name)) > 150) ORDER BY v.number;
```

```sql
-- Capacity: the venues whose maximum drops to the seated figure.
SELECT v.number, v.name, v.capacity_min, v.capacity_max, v.capacity_seated FROM venues v WHERE v.capacity_seated < v.capacity_max ORDER BY v.number;
```

```sql
-- Daylight: the answers lost because the venue has no room.
SELECT v.number, v.name, v.daylight FROM venues v WHERE v.daylight IS NOT NULL AND NOT EXISTS (SELECT 1 FROM rooms r WHERE r.venue_id = v.id) ORDER BY v.number;
```

```sql
-- Usage: the venues with more than one, and the one each keeps.
SELECT v.number, v.name, string_agg(x.term_code, ', ' ORDER BY t.position) AS usages, (array_agg(x.term_code ORDER BY t.position, x.term_code))[1] AS kept FROM venue_terms x JOIN taxonomy_terms t ON t.term_group = x.term_group AND t.code = x.term_code JOIN venues v ON v.id = x.venue_id WHERE x.term_group = 'usage' GROUP BY v.number, v.name HAVING count(*) > 1 ORDER BY v.number;
```

```sql
-- Vendors: the Dienstleister ticks of venues without a partner row.
SELECT v.number, v.name, string_agg(x.term_code, ', ' ORDER BY x.term_code) AS vendors FROM venue_terms x JOIN venues v ON v.id = x.venue_id WHERE x.term_group = 'vendor' AND x.term_code <> 'furniture' AND v.id::text NOT IN (SELECT unnest(xpath('//venue_id/text()', CASE WHEN to_regclass('venue_partners') IS NOT NULL THEN query_to_xml('SELECT venue_id FROM venue_partners', false, false, '') END))::text) GROUP BY v.number, v.name ORDER BY v.number;
```

```sql
-- Summaries: longer than 160 characters.
SELECT v.number, v.name, t.locale, char_length(t.summary) AS length FROM venue_translations t JOIN venues v ON v.id = t.venue_id WHERE char_length(t.summary) > 160 ORDER BY v.number, t.locale;
```

**2. What the deploy prints.**

- **M1 runs through:** its log shows one line per row of step 1, in the same order, each after
  Doctrine's `[notice]`:

  ```text
  #83 pre: venues = <n>
  #83 pre: legal_name set = <n>
  …
  #83 pre: usage rows removed = <n>
  #83 pre: delete suitable_for.wedding = <n>
  …  (one delete line per code, 50 in all)
  #83 pre: delete vendor.wedding_planner = <n>
  #83 pre: vendor ticks, no partner = <n>
  #83 pre: summary > 160 = <n>
  ```

  The numbers are those of step 1, unless staff saved a venue in between.
- **A postcondition fails:** after its steps M1 compares the result with its counts: the number of
  venues (P-venues), legal names (P-legal-name), empty descriptions (P-description), catering values in
  all and per value (P-catering, P-catering-<value>), rooms with daylight (P-daylight), the three merge
  targets (P-merge-<target>), one usage per venue (P-usage), no struck code left in `venue_terms`
  (P-venue-terms) or `taxonomy_terms` (P-terms), positions 1..n (P-positions) and no dropped column left
  (P-columns). If one differs, it stops with `#83 postcondition failed: <check>: expected <n>, got <m>;
  …. Nothing was changed. See docs/operations.md "Form cleanup (#83)".`, and `bin/deploy` says `the
  migration failed, the app is unchanged`. M1 rolled back whole; a migration before it in the same
  deploy (such as #79's) stays applied, and is additive. Tell the lead, do not retry.
- **Any other error in M1** (a lock timeout after 15 s, a dropped connection): the same state, because
  M1's transaction rolls back. Deploy again at a quieter moment; if it repeats, tell the lead.

A note on the deploy window: M1 is not additive (§Deploy and purge, step 3, names it among the
exceptions). For the seconds between M1 and the sync the old code runs without the columns it selects
(`own_catering`, `capacity_seated`, `daylight`, `max_room_height_m`, `opening_hours`, `capacity_note`,
the room columns) and without the struck codes: venue pages, listings and the home page that are not in
the HTTP cache answer 500, and so do the CMS, the portal and a staff save. This is read from the code,
not rehearsed. Deploy on a quiet evening.

**3. After the deploy (read-only).** From the main checkout, as in step 1:

```sql
SELECT 'M1 applied' AS metric, (SELECT count(*) FROM doctrine_migration_versions WHERE version = 'DoctrineMigrations\Version20261213180346') AS n
UNION ALL SELECT 'dropped columns left', (SELECT count(*) FROM information_schema.columns WHERE table_schema = current_schema() AND (table_name, column_name) IN (('venue_translations', 'opening_hours'), ('venue_translations', 'capacity_note'), ('venues', 'capacity_seated'), ('venues', 'own_catering'), ('venues', 'daylight'), ('venues', 'max_room_height_m'), ('rooms', 'capacity_min'), ('rooms', 'capacity_max'), ('rooms', 'capacity_apero_min'), ('rooms', 'capacity_seminar_min'), ('rooms', 'capacity_seminar_max'), ('rooms', 'capacity_concert_min'), ('rooms', 'capacity_concert_max'), ('rooms', 'height_m'), ('rooms', 'floor_material')))
UNION ALL SELECT 'terms', (SELECT count(*) FROM taxonomy_terms)
UNION ALL SELECT 'term groups', (SELECT count(DISTINCT term_group) FROM taxonomy_terms)
UNION ALL SELECT 'venues with catering', (SELECT count(*) FROM venues WHERE catering IS NOT NULL)
UNION ALL SELECT 'rooms with daylight', (SELECT count(*) FROM rooms WHERE daylight IS NOT NULL)
UNION ALL SELECT 'venues with dining.grill', (SELECT count(*) FROM venue_terms WHERE term_group = 'dining' AND term_code = 'grill')
UNION ALL SELECT 'venues with amenity.parking', (SELECT count(*) FROM venue_terms WHERE term_group = 'amenity' AND term_code = 'parking')
UNION ALL SELECT 'venues with service.furniture_included', (SELECT count(*) FROM venue_terms WHERE term_group = 'service' AND term_code = 'furniture_included')
UNION ALL SELECT 'venues with more than one usage', (SELECT count(*) FROM (SELECT venue_id FROM venue_terms WHERE term_group = 'usage' GROUP BY venue_id HAVING count(*) > 1) x)
UNION ALL SELECT 'venues with a legal name', (SELECT count(*) FROM venues WHERE legal_name IS NOT NULL);
```

| Row | Expected | Otherwise |
|---|---|---|
| M1 applied | 1 | 0: M1 did not run. Read the migration step of the deploy log (step 2) |
| dropped columns left | 0 | Above 0 with M1 applied: tell the lead |
| terms | 92 | Tell the lead |
| term groups | 14 | Tell the lead |
| venues with catering | `catering signal` of the deploy log, right after the deploy | Different later, as staff set catering in the editor |
| rooms with daylight | `rooms of daylight venues` | As above |
| venues with dining.grill | `merge dining.grill after` | As above |
| venues with amenity.parking | `merge amenity.parking after` | As above |
| venues with service.furniture_included | `merge service.furniture_included after` | As above |
| venues with more than one usage | 0 | Above 0: tell the lead (the unique index forbids it) |
| venues with a legal name | `legal_name set` + `legal_name fill from crm` | As above |

- **The lists** of step 1 are the work lists: legal names to align, venues to give a room with its
  daylight, partners to add, summaries to shorten. The deploy cleared the HTTP cache, so no `purge` is
  needed; a CMS save purges the venue and the lists itself.

**Content folders.** The content format lost the struck keys and codes (`docs/content-format.md` lists
them): the object `faq`, `capacity.seated`, `translations.<locale>.opening_hours` and `capacity_note`,
the groups `terms.suitable_for`, `terms.furniture`, `terms.vendor` and `main_terms.suitable_for`, the
rooms' own `capacity`, `height_m`, `floor_material`, `seating.seminar`, `seating.concert` and the apéro
minimum, and every struck code. A folder that still holds one is refused whole by the import (`/: Unknown
properties: …` or the code's path), as #65's `tier` was. In the main checkout, before the next
`import-dry`:

1. `sh bin/prod-import export`. Both exports rewrite the keys they own: catering comes from the form as
   `catering`, the term groups hold only codes that still exist, and `terms.suitable_for`,
   `terms.vendor` and `main_terms.suitable_for` are removed.
2. Remove the keys no export removes:

   ```sh
   perl -0pi -e 's/^  seated: .*\n//mg; s/^faq:.*\n(?:  .*\n)*//mg; s/^    (?:opening_hours|capacity_note):.*\n(?:      .*\n)*//mg' content/venues/*/venue.yaml
   ```

   It deletes the line `seated:` under `capacity:`, the whole `faq:` block, and the opening hours and
   capacity note of every locale (a multi-line text with its lines). A second run changes nothing.
3. `sh bin/prod-import import-dry`. A folder that still fails is listed with the path of the key
   (`<key>: /rooms/0: Unknown properties: height_m`, for example): remove that key from its
   `venue.yaml` by hand and run the dry run again, until no folder fails. A summary longer than 160
   characters fails as `/translations/de/summary`: shorten it in the folder.

What the next real import does to the values M1 carried. The import writes a folder's values, an
omitted key as empty, so for every venue whose folder changed (after steps 1 and 2, nearly all of
them; venues staff edited stay `cms_edited` and are kept whole):

- the description is the export's again, without the opening hours and capacity note paragraphs M1
  appended (the export writes neither text any more);
- the maximum guests are the export's `capacity.max`, not the seated figure;
- a legal name M1 took from the CRM is emptied, because the export writes no `billing`;
- rooms, catering and terms are the folder's.

This is read from the import's rules, not rehearsed. The dry run lists such venues as `updated`. If M1's
values must stay for them, the owner decides before the real import: edit those venues in the CMS (they
are kept from then on), or import only what the dry run shows is wanted. Tell the lead before importing
when unsure.

**Undo.** Revert the #83 commits on `main` and wait for CI. Then restore production from the Neon branch
`pre-83-<date>` of step 0 (§Restore production) and deploy at once. Only the branch brings back every
struck value; the writes made since the deploy are lost with it. Reverting the code alone fails: the old
code reads the columns M1 dropped.

M1's `down()` is not complete. It brings back the schema, the 149 terms at their old positions and the
old CHECKs, and fills what a new value names: `catering` goes back to `own_catering` (`fixed_partner` →
`fixed_caterer`, `in_house_or_own` and `own_only` → `allowed`) with the ticks `external_caterers`
(`in_house_or_own`, `own_only`) and `catering_available` (`in_house_or_own`, `in_house`);
`service.furniture_included` goes back to `vendor.furniture`; a venue's daylight is yes when any of its
rooms says yes, else no, else unknown. It cannot restore:

- every deleted code (the 50 rows of step 1 and the whole groups `suitable_for`, `furniture`, `vendor`),
  `surroundings.barbecue` next to `dining.grill`, `amenity.parking_area` next to `amenity.parking`,
  `furniture.chairs` and `furniture.tables`, `amenity.own_kitchen`, and the usage terms after the first;
- `capacity_seated` and the maximum and minimum it replaced;
- `opening_hours` and `capacity_note` (their text stays in the description);
- the rooms' own guest range (copied values stay in the banquet range), seminar and concert ranges, apéro
  minimum, height and floor, and `venues.max_room_height_m`;
- the daylight of venues without rooms;
- which legal names came from the CRM.

So the lead takes `down()` only when the writes made since the deploy count for more than the struck
values. In the app directory, before deploying the revert:

```sh
/usr/local/php85/bin/php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20261213180346' --down --no-interaction
```

This path is not rehearsed; it is read from the code. Between `down()` and the sync of the revert the
new code runs on the old columns, which its mapping does not know (the deploy window in reverse).

## Geo automation (#85)

#85 computes each venue's nearest station, motorway exit and airport from its coordinates, and the
address card asks swisstopo for the coordinates of a typed address. Two migrations:

- `Version20261213213514` creates `transport_points` (kinds `station`, `motorway_exit`, `airport`) and
  leaves it empty. Additive.
- `Version20261213215533` adds `venues.distance_station_manual`, `distance_highway_manual` and
  `distance_airport_manual` (`BOOLEAN`, default false: every existing pair starts as computed), then
  **deletes every `venue_terms` row of `amenity.public_transport`** («ÖV-Anbindung») and the term itself.
  Its `down()` drops the three columns and puts the term back, **not the ticks**: those come back only
  from a Neon branch. "ÖV-Anbindung" is now the filter `access=station` (computed station distance ≤ 1 km).

The old code runs on the new schema in the deploy window: it reads none of the new columns, and the
term is a row, not code.

**What the deploy runs.** `bin/deploy` runs all of it by itself, in this order: migrations (from the
stage), sync, `cache:warmup`, `app:geo:import-towns`, `app:geo:import-transport-points`,
`app:venues:compute-distances`, `app:venues:recompute-regions`, `app:http-cache:clear`. Nothing is run
by hand on a normal deploy. Their lines in the deploy log:

```text
station: <n> created, <n> updated, <n> unchanged, <n> deleted, <n> invalid.
motorway_exit: …
airport: …
Venues: <n>. Changed: <n>, unchanged: <n>, without coordinates: <n>, with a pair set by hand: <n>.
```

The first deploy creates 1,714 stations, 450 exits and 3 airports (`data/geo/transport/SOURCE.md`).
`app:venues:compute-distances` writes the three pairs of every venue with coordinates, except a pair
whose `*_manual` flag is true; a venue without coordinates keeps its pairs; a kind with no row in
`transport_points` leaves its pairs alone (so a failed transport import blanks nothing). A real run that
changed a pair purges the listings once. A second run prints `Changed: 0`.

**The first computation replaces typed and imported distances.** The content import (`app:venues:import`,
`bin/prod-import`) writes a folder's distances and never sets a manual flag, and the migration starts
every flag as false. So the deploy's run replaces **every** distance pair of a venue with coordinates,
typed in the CMS or imported, with the computed nearest point (straight line, rounded to 0.1 km). Only a
pair flagged manual survives, and no pair is flagged before the deploy (the columns come with it). Later
imports do the same: the next deploy's run replaces what they wrote, unless the pair is manual.

**0. Backup.** Make a Neon branch right before the deploy, named `pre-85-<date>` (§Restore production).
It is the only copy of the `amenity.public_transport` ticks and of the distances the first run replaces.
Keep it until the owner has checked the distances after the deploy.

**1. Before the deploy (read-only).** In the main checkout, with `make up` running, as in §Regions (#60)
step 3. The queries write nothing:

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT count(*) AS venues,
    count(*) FILTER (WHERE lat IS NOT NULL) AS with_coordinates,
    count(*) FILTER (WHERE coordinates_from_town) AS on_town_centre,
    count(*) FILTER (WHERE distance_station_km IS NOT NULL) AS station_set,
    count(*) FILTER (WHERE distance_highway_km IS NOT NULL) AS highway_set,
    count(*) FILTER (WHERE distance_airport_km IS NOT NULL) AS airport_set,
    count(*) FILTER (WHERE lat IS NOT NULL AND num_nonnulls(distance_station_km, distance_highway_km, distance_airport_km) > 0) AS replaced_by_first_run
FROM venues;
SELECT count(*) AS public_transport_ticks FROM venue_terms WHERE term_group = 'amenity' AND term_code = 'public_transport';
SQL
```

A name needs its km (`chk_venues_distance_names`), so counting the km counts the pairs.

| Result | Meaning | What to do |
|---|---|---|
| `station_set`, `highway_set`, `airport_set` all 0 | No distance exists yet; nothing is lost | Nothing; the first run fills the pairs of the `with_coordinates` venues |
| A `*_set` above 0, `replaced_by_first_run` 0 | Every venue with a distance has no coordinates; the run skips it, so its pairs stay | Nothing |
| `replaced_by_first_run` above 0 | That many venues hold at least one pair the first run replaces with a computed one | By default let it: computed is #85's goal (R-46). A pair that must stay goes through step 2 |
| `with_coordinates` below `venues` | Those venues get no computed distance | Staff give them an address or a pin; `app:venues:report-place-gaps` lists the published ones (§Regions (#60) step 3) |
| `on_town_centre` above 0 | Their coordinates are the town centre, so their distances are measured from it | Step 4 lists them; a save of the street in the card asks swisstopo |
| `public_transport_ticks` 0 | No venue has the tick; the migration deletes the term only | Nothing |
| `public_transport_ticks` above 0 | The migration deletes that many ticks. A venue whose computed station is more than 1 km away leaves the «ÖV-Anbindung» filter | Accept it (P-3), or keep the list from the Neon branch of step 0 |

**2. Keep chosen pairs (only when step 1 asks for it).** The deploy runs the migration and the
computation in one go, so there is no moment to set a flag between them. Instead, before the deploy,
print a restore file of the pairs that hold a value (read-only, the file lands in the checkout's
git-ignored `var/`):

```sh
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL" -At' > var/pre-85-distances.sql <<'SQL'
SELECT format('UPDATE venues SET distance_station_km = %L, station_name = %L, distance_station_manual = TRUE WHERE number = %s;', distance_station_km, station_name, number)
FROM venues WHERE lat IS NOT NULL AND distance_station_km IS NOT NULL
UNION ALL
SELECT format('UPDATE venues SET distance_highway_km = %L, highway_name = %L, distance_highway_manual = TRUE WHERE number = %s;', distance_highway_km, highway_name, number)
FROM venues WHERE lat IS NOT NULL AND distance_highway_km IS NOT NULL
UNION ALL
SELECT format('UPDATE venues SET distance_airport_km = %L, airport_name = %L, distance_airport_manual = TRUE WHERE number = %s;', distance_airport_km, airport_name, number)
FROM venues WHERE lat IS NOT NULL AND distance_airport_km IS NOT NULL
ORDER BY 1;
SQL
```

One line per pair, by venue number. Delete every line whose pair should be computed; keep the lines that
must stay. After the deploy, first a dry run (each line prints `UPDATE 1`, then everything is rolled
back), then the real run in one transaction:

```sh
( echo 'BEGIN;'; cat var/pre-85-distances.sql; echo 'ROLLBACK;' ) | docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL" -v ON_ERROR_STOP=1'
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL" -v ON_ERROR_STOP=1 -1' < var/pre-85-distances.sql
```

The kept pairs are manual from then on: no later computation touches them, and the card "Adresse &
Lage" shows them as set by hand. Then run the `purge` action, and delete `var/pre-85-distances.sql`.
Between the deploy and the restore the site shows the computed values (minutes). A single pair can also
be typed back in the card afterwards: a typed pair is manual (P-5), and emptying both its fields makes it
computed again.

**3. After the deploy (read-only).** Over SSH in the app directory; neither command writes with
`--dry-run`:

```sh
/usr/local/php85/bin/php bin/console app:geo:import-transport-points --dry-run
/usr/local/php85/bin/php bin/console app:venues:compute-distances --dry-run
```

| Result | Meaning | What to do |
|---|---|---|
| Every kind `0 created, 0 updated, … 0 deleted` | `transport_points` matches the release's CSV | Nothing |
| `created` above 0 | The deploy's import did not run or failed | Read the deploy log; run it without `--dry-run` (§When a deploy fails) |
| `Dry run: … Changed: 0` | Every pair is up to date | Nothing. `with a pair set by hand` counts the venues with at least one manual pair (step 2 and later card edits) |
| `Changed:` above 0 | The deploy's computation did not finish, or `transport_points` changed since | Run it without `--dry-run` |

**4. Venues on their town centre (read-only).** swisstopo is asked only on an interactive save of the
address card (staff in `/admin`, managers in `/konto`): when street, ZIP or town changed, a street is
given and the pin was not moved. There is no bulk re-geocoding (swisstopo's SearchServer is for
interactive use). A miss (no hit, a `fuzzy` answer, a timeout) takes the town centre and the card shows
its town-centre hint. `app:venues:report-place-gaps` lists venues without coordinates, not those on a
town centre; this lists them, for staff to open one by one:

```sh
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT number, name FROM venues WHERE coordinates_from_town AND status = 'published' ORDER BY number;
SQL
```

**5. Rebuild `data/geo/transport_points.csv`.** When BAV, ASTRA or BAZL publish a newer state, follow
`data/geo/transport/SOURCE.md` §Rebuild (stdlib Python, `data/geo/transport/scripts/build.py` runs
`stations.py`, `exits.py` and `airports.py`), update that note's counts and hashes, check the result
locally with `make sf c="app:geo:import-transport-points --dry-run"` (or without, then
`make sf c="app:venues:compute-distances --dry-run"`), commit and deploy. The import updates changed
points, creates new ones and deletes those of a kind that left the file; a kind with no valid row in the
file is left alone. The deploy's computation then moves every non-manual pair to the new nearest point.

**Undo.** Revert the #85 commits on `main`, let CI pass, deploy. The migrations stay: the old code reads
neither `transport_points` nor the flags, and its `bin/deploy` no longer imports or computes, so the
distances stay as the last run left them. The replaced distances and the deleted ticks come back only
from the Neon branch `pre-85-<date>` (§Restore production), with the loss of every write since the
deploy. `Version20261213215533`'s `down()` restores the term (empty) and drops the flags; take it only
together with the revert.

## Home tile photos (#94)

Each of the 13 kind tiles of the home page can show a venue photo instead of its illustration. The entries are the parameter `home.tile_photos` in `config/services.yaml`: one line per kind, with the SHA-256 of the original file. It ships empty (`{}`). A change needs a commit and a deploy.

1. **Find the photo.** Open the venue's page and copy the photo's address: `/media/<number>/<photo-id>-<width>.<format>`. Ask the database for the original (read-only):

   ```sql
   SELECT v.number, v.name, v.status, v.main_kind, vp.room_id IS NULL AS venue_level, vp.original_path
   FROM venue_photos vp
   JOIN venues v ON v.id = vp.venue_id
   WHERE vp.id = '<photo-id>';
   ```

   The hash is the file name in `original_path` without its extension. `status` must be `published` and `venue_level` must be `t`; a photo of a room does not work.
2. **Enter it.** Replace `{}` by lines such as `castle: '<hash>'`, in quotes. The keys are the kinds listed in the comment above the parameter.
3. **Check after the deploy.** The tile on `/` shows the photo. A tile that still shows its illustration has a wrong key or hash, or its photo or venue is no longer online: nothing else breaks.

**Undo.** Delete the line; without any line left, write `home.tile_photos: {}`.

## Questionnaire files (#102, #105, #107)

People with an invitation upload photos, videos and an author photo in their questionnaire.

- **Where the files lie.** `var/contributions/<invitation id>/` in the app directory, never below `public/`. The names are ids: `<file id>.<ext>` is the file as it was sent, `<file id>.preview.jpg` a small preview. The original name is in the table `contribution_files`. A deploy leaves `var/` alone, so the files stay. The website serves them only below the person's link and in the back office.
- **To view or download them** open the invitation in the back office (under «Location-Empfehlungen», or on the page of its topic under «Hochzeitstipps»), panel «Dateien». A HEIC photo has no preview there; download it. A video plays in the panel; the browser may not know the format of a MOV file, then download it.
- **«unvollständig»** at a video means that its upload has stopped or is still running. The person opens the same link, chooses the same file again, and the upload goes on where it stopped. This works only before the questionnaire is sent and within 7 days of the last piece; after that the night deletes the upload and the person starts again. Nobody can open such a video before it is complete.
- **How much space.** At most 30 photos of 10 MB, one author photo of 10 MB and 10 videos of 2 GB, but never more than 12 GB for one invitation, plus the small previews. An unfinished video counts with its full size.
- **Before you invite many people**, read the free disk: run `sh bin/deploy check` in the app directory. It prints the free space of the server's volume, **not the quota of the hosting account**. The quota and what is used of it are in the Hostpoint control panel.
- **To free space**, wait for the nightly job (see «What is deleted by itself»), or delete single files or whole invitations by hand. «Löschen» at a file in the panel «Dateien» is there once the questionnaire is sent: the file goes, its row stays with «gelöscht am», and a draft already made keeps its pictures. Deleting an invitation on its screen deletes its answers and all its files. Both happen at once and cannot be undone. Download first what a report still needs.
- **To find unfinished videos**, run this query. It only reads. `updated_at` is the time of the last piece.

  ```sql
  SELECT i.name, f.original_name, f.bytes_received / 1000000 AS mb_here, f.size / 1000000 AS mb_total, f.updated_at
  FROM contribution_files f JOIN contribution_invitations i ON i.id = f.invitation_id
  WHERE f.completed_at IS NULL
  ORDER BY f.updated_at;
  ```

### What is deleted by itself

The step `contributions-purge` of `bin/cron-daily` (03:15) runs `app:contributions:purge`. It deletes:

| What | When | What stays |
|---|---|---|
| An invitation that was never sent, with its answers and files | 30 days after its link expired, also when it is locked | Nothing. Extend the link on the invitation's screen to keep it. |
| The videos of a sent questionnaire | In the night of the 90th day after the day it was sent (Zurich time); the panel «Dateien» shows the date at each video | The row in the panel «Dateien», with «gelöscht am» and the date |
| An upload that was never finished | 7 days after its last piece, also when the questionnaire was sent | Nothing |

The answers and photos of a sent questionnaire stay until staff delete them. **A deleted video
cannot be brought back**: download it before that date if a report needs it.

**The reminder.** 14 days before the videos of a questionnaire go, the same step sends one mail to the
contact address of the site. It names the person, the videos and the date, and its button opens the
invitation. When a night is missed or the mail fails, the next night sends it; a failed mail is in the
log of the application, not in a mail from cron. There is one mail per questionnaire, and none when its
videos are already deleted. `contribution_submissions.video_reminder_sent_at` holds when it went out.

To see what is due now, run this over SSH in the app directory. It changes nothing and sends nothing.

```sh
/usr/local/php85/bin/php bin/console app:contributions:purge --dry-run
```

It prints two lines. `2 invitations, 1 videos and 3 unfinished uploads would be deleted.`: invitations
that go with everything in them, videos of sent questionnaires, and unfinished uploads. Then
`1 reminders would be sent.`: one for each questionnaire whose videos go within 14 days and
that had no reminder yet. An unfinished upload of an
invitation that goes too is in both numbers. The days of the videos and of the reminder are constants in
`VideoRetention`, the other periods in `PurgeContributionsHandler`.

## Deal phases (#115)

#115 takes the pipeline from six phases to five: «Verhandlung» goes, and its deals move to «Angebot
gesendet». One migration, `Version20270101124750`, in one transaction: it prints the deals per phase,
stops on a phase it does not know, adds `crm_deals.stage_entered_at` (when the deal entered its phase:
its newest stage change, else the day it was created), moves the deals of `negotiation` to `offer` and
deletes that row. No deal is deleted, and no timeline entry is written or changed.

**1. Before the deploy (read-only).** In the main checkout, with `make up` running, as in §CRM one
Eintrag per Location (#56) step 1. The query writes nothing. It is the migration's own, so its numbers
are those of the `#115 pre:` lines in the deploy log.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT s.code, count(d.id) AS n FROM crm_deal_stages s LEFT JOIN crm_deals d ON d.stage_code = s.code GROUP BY s.code, s.position ORDER BY s.position;
SQL
```

| Outcome | Meaning |
|---|---|
| `new`, `contacted`, `offer`, `negotiation`, `won`, `lost` | The expected state: deploy |
| `negotiation` above 0 | That many deals move to «Angebot gesendet» |
| `negotiation` at 0 | No deal moves; only the row goes |
| Five rows, no `negotiation` | The migration has run already |
| Any other code | The migration stops and changes nothing. Tell the lead |

**2. What the deploy prints.**

- **All is well:** one line per phase, for example `[notice] #115 pre: offer = <n>`, and the deploy goes on.
- **An unknown phase:** `#115 precondition failed: unknown phase(s) <codes>. Nothing was changed. See docs/operations.md "Deal phases (#115)".`,
  then `bin/deploy` says `the migration failed, the app is unchanged`. The old code serves on the old
  schema. Tell the lead, do not retry.
- **`canceling statement due to lock timeout`:** a query held `crm_deals` or `crm_deal_stages` for 15 s, so
  the migration gave up before changing anything. Deploy again at a quieter moment.

**3. The deploy window.** For the seconds between the migration and the sync, the old code runs on the
new schema. The new column has a default, so a deal can be created and moved. A move to «Verhandlung»
is refused, because the phase is gone.

**4. After the deploy.** The query of step 1 shows five rows, and `offer` is the old `offer` plus the
old `negotiation`. The board has five columns.

**5. Undo.** `doctrine:migrations:execute 'DoctrineMigrations\Version20270101124750' --down` brings the row
back and drops the column. It does not bring back which deals stood in «Verhandlung»: they stay in
`offer`. If that matters, note them before the deploy, in the `psql` of step 1:

```sql
SELECT id, name FROM crm_deals WHERE stage_code = 'negotiation';
```

## Offers (#119)

#119 adds «Angebot senden» to a deal: an e-mail with a personal link, and the page behind it. One
migration, `Version20270101133549`, in one transaction: it stops when a template is already named
«Angebot mit Link», creates `crm_deal_offers`, adds `crm_email_templates.code` and writes the template
«Angebot mit Link» with the code `offer`. No existing row is changed or deleted.

**1. Before the deploy (read-only).** In the main checkout, with `make up` running, as in §Deal phases
(#115) step 1. The query writes nothing. Template names are unique, so it looks for the name the
migration needs.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT id, name FROM crm_email_templates WHERE name = 'Angebot mit Link';
SQL
```

| Outcome | Meaning |
|---|---|
| No row | The expected state: deploy |
| One row, before the deploy | Staff have a template with this name, and the migration would stop. Rename it first, as an admin under `/admin/crm/vorlagen`, then deploy |
| One row, after the deploy | The migration has run, and this is its template |

**2. What the deploy prints.**

- **All is well:** nothing of its own, and the deploy goes on.
- **The name is taken:** `#119 precondition failed: a template is already named "Angebot mit Link". Nothing was changed. See docs/operations.md "Offers (#119)".`,
  then `bin/deploy` says `the migration failed, the app is unchanged`. The old code serves on the old
  schema. Rename the template as in step 1 and deploy again.

**3. After the deploy.** The query of step 1 shows one row. `/admin/crm/vorlagen` lists «Angebot mit
Link»; admins can change its text, but not delete it.

**4. Undo.** Going back to the old code needs no undo: revert and deploy (§Going back), the old code runs
on the new schema and the offers stay stored, though their links are dead. `down()` takes the schema back
too, and it **deletes every sent offer** with what the venue confirmed on it (the invoice address and the
remark), the template with the changes admins made to it, and the column `code`. A new `up` brings none of
this back. The mails stay on the timeline, and the deals stay in their phase. To see what would be lost, run
this first, in the `psql` of step 1:

```sql
SELECT count(*) AS offers, count(*) FILTER (WHERE replaced_at IS NULL AND expires_at > now()) AS open_offers FROM crm_deal_offers;
```

#124, #126, #127, #129 and #130 build on the offers, so the revert takes them back too. The `down()` of #127 runs first,
because it finds its template by the column `code`; what it deletes stands in §Renewal notice (#127) step 4.
Then, in the app directory, before deploying the revert, because the revert takes the migrations' files away:

```sh
/usr/local/php85/bin/php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20270101150313' --down --no-interaction
/usr/local/php85/bin/php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20270101133549' --down --no-interaction
```

Until the revert is live, these fail, because the new code needs the two tables and the column: a deal's page,
«Rechnung erstellen» on a deal, «Verlängerungen», the templates page, the page of a Location with an e-mail
address, every link to an offer, and the two nightly steps `crm-renewal-tasks` and `crm-roll-contracts`.

## Activation (#125)

From #125 on a won deal waits until somebody activates it: «Paket aktivieren» on the deal's page or on
«Gewonnen, noch nicht aktiviert» (a link on «Deals») gives the Eintrag the sold package and writes the
term. It replaces «Paket anwenden». No migration, no data moves, every deal keeps the term it has. To go
back, deploy the old code; there is nothing else to undo.

**1. Two counts (read-only), before or after the deploy.** In the main checkout, with `make up` running,
as in §Deal phases (#115) step 1. The queries write nothing.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
-- 1: a term, and an Eintrag with another package
SELECT count(*) AS other_package FROM crm_deals d JOIN crm_deal_stages s ON s.code = d.stage_code
  JOIN crm_companies c ON c.id = d.company_id AND c.venue_id = d.venue_id JOIN venues v ON v.id = d.venue_id
  WHERE s.is_won AND d.package IS NOT NULL AND d.contract_end_on IS NOT NULL AND v.package <> d.package;
-- 2: waits, and has no invoice task
SELECT count(*) AS no_invoice_task FROM crm_deals d JOIN crm_deal_stages s ON s.code = d.stage_code
  JOIN crm_companies c ON c.id = d.company_id AND c.venue_id = d.venue_id JOIN venues v ON v.id = d.venue_id
  WHERE s.is_won AND d.package IS NOT NULL AND d.contract_end_on IS NULL
    AND (v.package <> d.package OR v.package_granted)
    AND NOT EXISTS (SELECT 1 FROM crm_tasks t WHERE t.deal_id = d.id AND t.kind = 'invoice');
SQL
```

| Outcome | Meaning |
|---|---|
| `other_package` at 0 | Nothing to do |
| `other_package` above 0 | These deals have a term, so they are not on the list. Where the Eintrag should have the sold package, set it on the CMS card «Paket»; that writes its own task «Rechnung stellen» |
| `no_invoice_task` at 0 | Every deal that waits has its invoice task |
| `no_invoice_task` above 0 | These deals were won before #120. Activating writes no task, so an admin writes their invoice from the deal («Aktionen», «Rechnung erstellen») |

## Renewal notice (#127)

#127 adds the page «Verlängerungen» (a link on «Deals») with «Hinweis senden»: an e-mail that tells a
venue that its term ends, and one task «Rechnung für Verlängerung» for an admin. Nothing is sent by itself. One
migration, `Version20270101150313`, in one transaction: it stops when a template is already named
«Hinweis zur Verlängerung», creates `crm_renewals` and writes that template with the code
`renewal_notice`. No existing row is changed or deleted.

**1. Before the deploy:** nothing. The migration checks the name itself.

**2. What the deploy prints.**

- **All is well:** nothing of its own, and the deploy goes on.
- **The name is taken:** `#127 precondition failed: a template is already named "Hinweis zur Verlängerung". Nothing was changed. See docs/operations.md "Renewal notice (#127)".`,
  then `bin/deploy` says `the migration failed, the app is unchanged`. The old code serves on the old
  schema. Rename the template as an admin under `/admin/crm/vorlagen` and deploy again.

**3. After the deploy.** `/admin/crm/vorlagen` lists «Hinweis zur Verlängerung»; admins can change its
text, but not delete it. `/admin/crm/deals/verlaengerungen` lists the won deals whose term ends within 60
days.

**4. Undo.** Going back to the old code needs no undo: revert and deploy (§Going back). The old code runs
on the new schema, the notices stay stored, and open tasks «Rechnung für Verlängerung» stay on the task
list without their link to the invoice form. `down()` takes the schema back too, and it **deletes the
record of every sent notice**, with the price of the next term, every recorded cancellation (#129), and the
template with the changes admins made to it. A new `up` brings none of them back. The mails stay on the
timeline, and the tasks stay. To see what would be lost, run this first, in the `psql` of §Offers (#119)
step 1:

```sql
SELECT count(notice_sent_at) AS notices, count(notice_sent_at) FILTER (WHERE contract_end_on >= current_date) AS running,
  count(cancelled_at) AS cancellations FROM crm_renewals;
```

Then, in the app directory, before deploying the revert, because the revert takes the migration's file away:

```sh
/usr/local/php85/bin/php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20270101150313' --down --no-interaction
```

Until the revert is live, «Verlängerungen», «Rechnung erstellen» on a deal and the two nightly steps `crm-renewal-tasks` and
`crm-roll-contracts` fail, because the new code reads the table.

## Contracts that roll (#129)

From #129 on a contract that nobody cancelled goes on by itself: the step `crm-roll-contracts` of
`bin/cron-daily` (03:15) moves the term of a won deal on by its length on the day it ends, and as many times
as it takes for the end to be after today. Price and package stay, no mail and no invoice goes out. A back-office
user records a cancellation with «Kündigung erfassen» on «Verlängerungen»; such a contract never rolls. The
action «Verlängern» of a deal is gone. No migration.

**1. Before the deploy: one count (read-only).** It says what the first night will do. In the main checkout, with
`make up` running, as in §Deal phases (#115) step 1. The query writes nothing.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
-- won, with an end of today or earlier
SELECT CASE
    WHEN EXISTS (SELECT 1 FROM crm_deals n JOIN crm_deal_stages ns ON ns.code = n.stage_code
                 LEFT JOIN crm_companies nc ON nc.id = n.company_id AND nc.venue_id = n.venue_id
                 LEFT JOIN venues nv ON nv.id = nc.venue_id AND nv.package = n.package
                 WHERE n.renewed_from_id = d.id OR (ns.is_won AND nv.id = d.venue_id
                 AND (n.contract_end_on, n.id) > (d.contract_end_on, d.id))) THEN 'renewed by a later deal'
    WHEN EXISTS (SELECT 1 FROM crm_renewals r WHERE r.deal_id = d.id
                 AND r.contract_end_on = d.contract_end_on AND r.cancelled_at IS NOT NULL) THEN 'cancelled'
    WHEN c.venue_id = d.venue_id AND v.package = d.package THEN 'rolls'
    ELSE 'no Eintrag with the package' END AS outcome, count(*), string_agg(d.id::text, ' ') AS deals
FROM crm_deals d JOIN crm_deal_stages s ON s.code = d.stage_code JOIN crm_companies c ON c.id = d.company_id
LEFT JOIN venues v ON v.id = d.venue_id
WHERE s.is_won AND d.contract_end_on <= (now() AT TIME ZONE 'Europe/Zurich')::date
GROUP BY 1;
SQL
```

| Outcome | Meaning |
|---|---|
| no row | No won deal has an end of today or earlier. The first night changes nothing |
| `rolls` | These get a new term in the first night. If one of them should have ended, change the package on its Eintrag, or correct its term on the deal («Laufzeit ändern»), before that night |
| `cancelled` | Left alone. Before this deploy it does not appear, because nothing wrote a cancellation yet |
| `renewed by a later deal` | Left alone: a later deal took its place. It names this one as renewed, or it is won, on the same Eintrag, ends later, and the Eintrag has its package. If that deal was lost or is still open, no contract runs: look at the deal ids |
| `no Eintrag with the package` | Left alone: the Eintrag has another package than the deal sold, or the deal has no Eintrag or another one than its Location. If such a contract goes on, set the package on the CMS card «Paket», and the next night rolls it |

Without the database's address there is a second way, after the deploy and before 03:15, in the app directory.
It gives the number of `rolls` and writes nothing:

```sh
/usr/local/php85/bin/php bin/console app:crm:roll-contracts --dry-run
```

**2. Undo.** Deploy the old code; there is no schema to take back. Terms that have rolled stay, and «Laufzeit
ändern» on the deal corrects one. Recorded cancellations and the tasks «Paket zurückstufen» stay as well.

## Selbstanmeldung (#131)

From #131 on a venue orders a package itself while it enters its Location, and «Annehmen» wins the deal and
writes the invoice as a draft. A person transfers and sends it. The prices are in the code
(`Portal\ValueObject\PackagePrice`), no longer in text blocks. Two migrations, both additive:

- `Version20270102122509`: `portal_users.signup_source` and `signup_package`, and
  `portal_submissions.first_submitted_at`, the day that sets the price of the first year. Older rows get the day of
  their latest submission, except those of step 2. An unfinished entry without a package that stands behind the screen
  «Paket» goes back to it, because «Paket» now comes earlier and asks for a choice. The CHECKs on
  `current_screen` of `portal_submissions` and `portal_entry_drafts` list the same screens in the new order.
- `Version20270102124621`: `crm_tasks.assignee_id` may be empty. Such a task is everybody's («Alle»).

**1. Before the deploy: the saved texts of `/fuer-locations` (read-only).** A saved text block wins over the default in
the code, so a saved text can name an old price or an old notice period. In the main checkout, with `make up` running,
as in §Deal phases (#115) step 1. The queries of steps 1 and 2 write nothing.

```sh
read -rs PROD_DATABASE_URL && export PROD_DATABASE_URL
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT key, locale, body_markdown FROM content_blocks
WHERE key IN ('fuer_locations.price_standard', 'fuer_locations.price_premium', 'fuer_locations.offers',
              'fuer_locations.intro', 'fuer_locations.terms', 'fuer_locations.faq')
ORDER BY key, locale;
SQL
```

| Key | No row | A row |
|---|---|---|
| `fuer_locations.price_standard`, `fuer_locations.price_premium` | Nothing to do | Nothing reads it after the deploy; it stays in the table. The page shows CHF 250 and CHF 650. If the saved price is another one, tell the owner before the deploy |
| `fuer_locations.offers` (founding offer) | The page shows the new default: −50 % in the first year for an entry sent in by 30 June 2027. The line goes by itself after that day | The saved text stays, also after 30 June 2027. Edit it under «Textbausteine» so that it names the day, and take the line out afterwards |
| `fuer_locations.intro` | The new default, without prices | The saved text stays. Take a price out that is not CHF 250 or CHF 650 |
| `fuer_locations.terms` | The new default: «Kündigung bis 30 Tage vor Ablauf» | The saved text stays. Change «1 Monat» to «30 Tage» |
| `fuer_locations.faq` | The new default, with the question about the founding offer, 30 days' notice, the trial month by e-mail to hallo@hochzeitslocation.ch and «Wie bezahle ich?» for an invoice that comes once the Eintrag is online | The saved text stays. Change these four answers by hand |

Edit a saved text right after the deploy, not before: until then the old page and its old flow are live.

**2. Before the deploy: old wishes (read-only).** In the same terminal as step 1, where
`PROD_DATABASE_URL` is set:

```sh
docker compose exec -T -e PROD_DATABASE_URL database sh -c 'psql "$PROD_DATABASE_URL"' <<'SQL'
SELECT count(*) FROM portal_submissions WHERE status = 'submitted' AND requested_package IS NOT NULL;
SQL
```

| Outcome | Meaning |
|---|---|
| 0 | No entry with a wish waits for its review. Nothing to do |
| above 0 | That many entries wait with a package the venue only asked for, before there was an order with a price. They are no orders (D-096): the migration gives them no first day, «Neue Einträge» shows them as «nur angefragt», and «Annehmen» puts the Eintrag online without a won deal and without an invoice. Answer these venues as before |

After the deploy the same query counts new orders too. The old wishes are those with `AND first_submitted_at IS NULL`.

**3. What the deploy prints.** Nothing of its own.

**4. Undo.** Revert and deploy (§Going back), but run the `down()` of `Version20270102124621` first: the old code cannot
load a task without an assignee. It gives every such task to the oldest active admin, and which ones were everybody's is
lost. Without an active admin it fails while such a task exists, and changes nothing. Run it in the app directory, right
before deploying the revert, because the revert takes the migration's file away:

```sh
/usr/local/php85/bin/php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20270102124621' --down --no-interaction
```

Until the revert is live, the new code cannot write a task for everybody: winning a deal without a «Zuständig» fails, and
so does the won deal of an accepted sign-up, which is logged while the Eintrag goes online.

The old code runs with the columns of `Version20270102122509`, so its `down()` is not needed. It **deletes the source and
the chosen package of every account and the first day of every submission**. A new `up` brings back only the day of the
latest submission. Won deals, draft invoices and timeline entries stay after either undo; delete a draft nobody wants
under «Rechnungen».
