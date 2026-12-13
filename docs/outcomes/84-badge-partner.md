# #84 badge-partner — outcome (2026-12-13)

## Delivered
A public badge page `/backlink` with four badge files (light/dark, SVG/PNG), copyable embed codes and a session-free partner form (logo through the S9 image pipeline, SVG refused, honeypot, rate limit, signed confirmation). Submissions land in `partner_submissions` with status "eingereicht" and in a back-office queue `/admin/partner` where staff approve or reject them. Approved partners appear on the public, cached `/partner` page, grouped by category (Locations first); the footer links it and the pages sitemap lists `/backlink` and, once a partner is approved, `/partner`. A manager finds the same embed codes, pointing at their venue page, on the Angaben tab of `/konto/locations/{number}`. A nightly step of `bin/cron-daily` checks each partner website for a link to us and records "gefunden"/"nicht gefunden" with the time, shown in the queue.

## Interfaces
- Routes: `portal_backlink` GET `/backlink`, `portal_backlink_submit` POST `/backlink/einreichen`, `portal_partners` GET `/partner` (all public, `#[Cache]`, no session; POST answers `private, no-store` + noindex); `admin_portal_partners` GET `/admin/partner?status=&page=`, POST `admin_portal_partner_{approve,reject}` `/admin/partner/{id}/{freigeben,ablehnen}` (`ROLE_EDITOR`).
- Table `partner_submissions` (migration `Version20261213030137`): name, website, email, category, venue_kind, region_id (FK `SET NULL`), logo (jsonb `GeneratedImage`), logo_extension, status, submitted_at, decided_at, link_state, link_checked_at, created_at, updated_at; CHECKs on category, venue_kind (+ pair with `location`), logo_extension, status, link_state.
- Entity `Portal\Entity\PartnerSubmission`, repository `PartnerSubmissionRepository` (`get()`, `save()`); enums `PartnerCategory`, `PartnerStatus`, `PartnerLinkState`; exception `PartnerSubmissionNotFound::forId()`.
- Commands: `SubmitPartner`, `ApprovePartnerSubmission`, `RejectPartnerSubmission` (audited, subject `partner_submission`), `RecordPartnerLinkCheck` (not audited).
- Read models: `PartnerSubmissionQueue` (`byStatus()`, `count()`, `status()`, `dueForLinkCheck()`), `PartnerList` (`approvedByCategory()`, `lastChange()`), views `PartnerSubmissionRow`, `PartnerGroup`, `PartnerCard`.
- Service `Portal\PartnerLinkChecker::check(string $website): PartnerLinkState` on service `app.partner_link_client` (`NoPrivateNetworkHttpClient` around `@http_client`, `config/services.yaml`).
- Console `app:portal:check-partner-links [--dry-run]`; cron step `partner-links` in `bin/cron-daily`.
- Twig: `badge_embed_codes(?string $target = null)` (`BadgeExtension`, keys `hell`, `dunkel`, `text`, host from `DEFAULT_URI`), `backlink_sent()` (`BacklinkExtension`); partial `templates/portal/_badge_embed.html.twig` (`id_prefix`, `admin`).
- Extensions: `PartnerSubmissionsNavigationItem` (Cms section, badge = submitted count), `PartnerPagesSitemapSource` (priority -20).
- Rate limiter `portal_partner_submit` (5/h per `ClientIpKey`). Files `public/badge/hochzeitslocation-{hell,dunkel}.{svg,png}`. Logos: `MEDIA_ROOT/partners/<id>.<ext>`, `public/media/partners/<id>-<width>.<format>`.
- Copy: `portal` `backlink.*`, `partners.*`, `partner.category.*`, `admin.partners.*`; `validators` `partner_submission.*`; `shared` `legal.privacy.partner`.

## How to use it
- Embed codes anywhere: `{{ include('portal/_badge_embed.html.twig', {target: path(...), id_prefix: 'x'}) }}` or `badge_embed_codes()` (`src/Portal/Twig/BadgeExtension.php`).
- Another public partner list: read `PartnerList` (`src/Portal/ReadModel/PartnerList.php`); approved rows only.
- New badge design (T-47): replace the four files in `public/badge/` under the same names; no code change.

## Decisions
- Badge = the site logo until the designed badge (T-47) arrives; undo by replacing the four files.
- Category is one select: `location:<VenueKind>` or `service:<PartnerCategory>`; region = a hub region or "Ganze Schweiz" (null).
- Logo minimum width 360 px (P1): the generator never upscales, and `/partner` shows the 360 variant.
- Real website field is `site`; the honeypot keeps `website` (#67's convention) (P2).
- No scoped HTTP client: `NoPrivateNetworkHttpClient` as a plain service (P3), because targets are arbitrary hosts.
- Partner links on `/partner` are plain links, no `nofollow` (P4): staff-approved and reciprocal.
- Footer links `/partner` only; `/backlink` is reached from `/partner` and `/konto` (P5).
- Approve after reject and reject after approve are allowed (P6); the cache is purged only when `/partner` changes.
- No mail to sender or staff; no uniqueness on website/e-mail; rejected rows are kept (owner: keep it simple).
- Signed confirmation URL (`UriSigner`) instead of a session flash, so `/backlink` stays cacheable.
- Link check: 200 partners a night, least recently checked first; any failure (DNS, timeout, non-2xx, > 3 redirects, private address) is "nicht gefunden", not a job failure; only a failed database write fails the cron step.
- The "Partner" nav badge is a third subquery of `PortalAccessRequestBadge` (own COUNT would have broken 11 `/admin` query pins).

## Deviations
- `created_at`/`updated_at` and a `venue_kind` CHECK added to the table (database.md), not in the plan.
- `site` is a `TextType` with `inputmode=url`, not `UrlType` (browser would refuse `example.ch`).
- `PartnerCard` carries computed logo URLs (Twig cannot call the static `MediaPaths::partnerLogoUrl()`).
- "A non-editor gets 403" is untestable (every staff account has `ROLE_EDITOR`); the test covers anonymous → login.
- The redirect-to-private-address case is proved only as "a redirect left at the end is not found and the private target is never requested": `MockResponse` never reports a `redirect_url`, so the per-hop check of `NoPrivateNetworkHttpClient` cannot be driven by a mock; it is Symfony's own code, and the test pins that the wired client is that class.

## Carried forward
- T-47: designed badge replaces the four files; linking a location submission to its venue record (manual today).
- T-56 "Partnertool" (dealer sign-up) — separate cycle, not R-50/R-51.
- Redirect-Map row 15 (`/partner → /`) contradicts R-51: whoever implements the redirects must skip it (CTO).
- Rejected rows are kept forever; no edit or delete in the back office.
- The link check runs sequentially; at 20 s worst case per site, 200 sites is about an hour of the nightly chain at worst.
- Minor, not scheduled: on `/admin/partner` the stacked website/mail links of a row are 17 px high (Lighthouse target-size, a11y still 96).
- Minor review findings, not scheduled: an undecodable logo that passes `Assert\Image` (truncated file, animated WebP) answers 500 instead of a field error (`BacklinkSubmitController`, map `UnreadableImage` like `WizardController::photoFailure()`); `PartnerList::lastChange()` ignores revocations, so the `/partner` sitemap lastmod can lag; the `/partner` purge relies on `purgeListings()` clearing the whole store; `docs/operations.md` cron overview/failure table and `module-shared.md` cron list do not name `partner-links`.

## Verification
- Segment 1-2: see `.rpi-tracking/changes/2026-12-13/badge-partner-changes.md` (validate-html 0 on `/partner`, `/admin/partner`, `/konto/locations/1`; Lighthouse 96-100/100/100; 390 px via headless iframe, 1440 px in Chrome).
- Segment 3: `PartnerLinkCheckerTest` (15 cases), `CheckPartnerLinksCommandTest` (wired client, found/not found/rejected skipped, quiet night silent, dry run, order); ShellCheck and `dash -n` on `bin/cron-daily` and `tests/Deploy/run.sh` 0.
- `make cs-fix` 0, `make lint` 0, `make db-fresh` + `make test` 0 (PHPUnit OK 6797 tests, Vitest 472); `make perf-check` 0 (24 tests); `make release-check` 0; `make deploy-test` 0 (261 ok, incl. "cron-daily runs its eight commands in order").
- 11.2 manual: `make seed`, one submission through `/backlink` (example.com, 400 px PNG) → 303 to the confirmation; `app:portal:check-partner-links --dry-run` printed `https://example.com/: nicht gefunden`, `1 geprüft, 0 gefunden, 1 nicht gefunden.` (that it writes nothing is `CheckPartnerLinksCommandTest`); the real run stored `link_state = not_found` and `link_checked_at`; `/admin/partner` (curl as dev admin, then headless Chrome via `make lighthouse ADMIN=1`) shows the row with "Link nicht gefunden · geprüft am 13.12.2026". Lighthouse there 98/96/100/58 (SEO = admin noindex).
- Pending human: the embed code pasted on a real foreign page shows the badge from production; `/backlink` and `/partner` on a real phone.
