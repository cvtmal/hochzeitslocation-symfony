---
paths:
  - "src/Portal/**"
  - "src/Shared/Security/PortalActor.php"
  - "templates/portal/**"
  - "templates/admin/portal/**"
  - "templates/site/offer/**"
  - "config/packages/security.yaml"
  - "translations/portal*"
  - "tests/Support/Portal/**"
  - "tests/{Unit,Integration,Application}/Portal/**"
---

### Portal

History and details: `docs/reference/module-history/portal.md` (grep it, do not read it whole).

Location managers' accounts, their access to venues, `/konto`, the staff screens over both, the price page `/fuer-locations` and the partner pages (`/backlink`, `/partner`). S16: super simple, reuse everything, no 2FA.

#### Firewall and routes

- Default deny: the last `access_control` line closes `^/konto(/|$)` to `ROLE_PORTAL_USER`. A new `/konto` route needs no `security.yaml` edit. Only login, logout, register, forgot and `passwort-neu/{token}` are open; another open route needs an `access_control` line and an entry in `OPEN_ROUTES` of `PortalRoutesAreClosedTest`.
- `^/konto/api/` keeps its own line: the firewall must answer an anonymous JSON write before `#[IsCsrfTokenValid]` runs.
- New `/konto` route: attribute route in `src/Portal/Controller`, name `portal_*`, `options: [LocalizedRoutes::UNLOCALIZED => true]`. Session, headers and `CleanText` arrive through `PortalArea`. Staff routes live under `/admin/...`, named `admin_*`, with `#[IsGranted]` on the class (`ROLE_EDITOR`, `/admin/konten` included).
- Every route with `{number}`: `#[IsGranted(PortalVenueVoter::EDIT, subject: 'number')]` and `requirements: ['number' => VenueNumber::REQUIREMENT]` (keeps it inside `INTEGER`). The voter is the one place that decides, and only an `active` row grants. `ManagerAccessQuery::statuses()` is for pills and "already" answers, never for a right.
- Ask `PortalArea::contains()` whether a request is a portal request, never the path: it reads the firewall map, so percent-encoded spellings and 404s are covered.
- JSON lives under `/konto/api/`: anonymous is a JSON 401, refused or bad token a JSON 403 (`PortalEntryPoint`, `PortalAccessDeniedHandler`). Writes carry `#[IsCsrfTokenValid('portal_api', …)]` on header `X-CSRF-Token`; the token is in the meta of `portal/base.html.twig`. It is session-stored, so never put it into `base_auth.html.twig`: that would start anonymous sessions.
- Form tokens (`submit`, `authenticate`, `logout`) are stateless: the check is `Sec-Fetch-Site`, `Origin` or `Referer`. `curl` needs `Origin: http://localhost:<port>` and `_token=csrf-token`.

#### Session and cookie

- `framework.session.cookie_path` stays `/admin`; public pages stay free of a session (S10). `PortalSessionStorageFactory` names the cookie `KONTOSESSID` before the session starts; `PortalResponseHeadersListener` (-1010, after the session listener's -1000) moves its path to `/konto`, for a set and a delete, and sends `no-store, private` and `noindex, nofollow` on every `/konto` answer.
- `KONTOSESSID` is a browser-session cookie with a 2-hour idle timeout in `PortalIdleTimeoutListener`. The shared store keeps files 30 days for the back office, so `gc_maxlifetime` does not limit `/konto`. The listener times only a session that holds the portal token.
- Logout leaves a new, logged-out `KONTOSESSID` (the CSRF check writes into the fresh session). Assert that old and new id redirect to the login, not "the cookie is cleared".
- `PortalIdentity` (`#[CurrentUser]`) is a session snapshot without the hash; read anything else through a `ReadModel`. `isEqualTo()` compares id, e-mail and password fingerprint: a changed password ends every session, the manager's own included; a changed name ends none.
- Deactivating ends a running session on its next request (`refreshUser()` refuses). `loadUserByIdentifier()` must not refuse, or the "disabled" message cannot show.
- `RefusePortalLoginListener` runs after the password check (-1), so only someone with the right password learns that an account is deactivated. An account with no password gets the ordinary invalid answer. Login throttling: 5 per 15 minutes.

#### Accounts and signed links

- No form asks for a password before the mail's link: registering and inviting create the account with a null hash, so only the mailbox owner sets one. `PortalUser::setPasswordFromMail()` sets hash and `email_verified_at` together. A GET of the link changes nothing (mail gateways pre-fetch).
- `PortalLinkSigner`, no token table: registration 48 h, reset 1 h, invitation 7 days. The signature covers e-mail and password hash, so a link dies when a password is set. Deactivation kills it too. `invitationToken()` is null for an account that has a password, so it can never be a long reset link.
- Keep the signer's token pattern strict on the UUID: a malformed one would be a 500 from Postgres. Build the identity from the entity, never from the session (no hash there).
- A dead link answers in place with 410 (`portal/security/notice.html.twig`), no redirect and no flash: the click from webmail is cross-site and the cookie is `SameSite=Strict`.
- Saving the link's password logs in (`PortalLinkLogin`, POST only), then 303 to `/konto`. The session id must migrate (`ManagerInviteTest`).
- Known and unknown addresses get the same answer on register and forgot, a lost race (`PortalEmailTaken`) and a filled honeypot included. Register sends a mail only for a new address or an active account with no password; forgot for any active account.
- Password length belongs to the forms (`PortalPasswordHasher::MIN_LENGTH`); hash only through `PortalPasswordHasher`. `portal_users.phone` has the CRM's width, so copying it never fails.

#### Limiters

- `portal_register` (register and forgot, 5/h), `portal_package_request` and `portal_partner_submit` (5/h each) are keyed by `ClientIpKey`, never the raw IP; the Paket screen of the entry flow uses `portal_package_request` with the manager id. They count only valid forms; honeypot hits cost nothing. Over the limit: 429 with `Retry-After` (the Paket screen without the header).
- `portal_upload`: 60/h per manager id, every attempt counts, consumed before the file is checked, in the API, in the `<noscript>` form of the entry flow and for the hosts' photo on its contact screen. It answers 422 on `file`, not 429, because the island shows a text only for a 422. Staff are not limited.
- A new limiter gets its own pool and a row in `RateLimiterLockTest`; a public one is also cleared in `PublicRouteFixtures`. By hand: `make sf c="cache:pool:clear cache.portal_register"`.

#### Access: claims, invitations, staff decisions

- `portal_venue_access`: `active` if and only if `confirmed_at` is set. A rejected request and a removed manager both delete the row (`RevokeVenueAccess`), so asking again is possible.
- Controllers read before they dispatch: a no-op command would still write an audit row. Order after a decision: command (commits), then mail, then event. A failed mail never undoes a decision; staff get an `error` flash, because the person has to be told by hand.
- `RequestVenueAccessHandler` returns the venue's name only when it wrote the row, so parallel clicks send staff one notice.
- Staff add managers on the venue page's `VenueManagersPanel` (`VenueManagersController`): an unknown address needs both names and gets `InviteLocationManager`; a deactivated account is refused, there and on "Annehmen" in the queue; an open invitation is sent again without a command.
- Removing a manager before the invitation is accepted leaves the account and its link alive; deactivate the account to kill the link.
- `/konto` sends a manager with no entry draft and no access row at all, pending included, to `portal_entry_start`.
- Accepted, no fix wanted: photo `alt` and `remove` take a room photo's id of the manager's own location; a venue deleted in mid-request is a 500.

#### Mail and events

- `PortalMailer`: registration and reset mails quote nothing the visitor typed (the address is unproved, it would send strangers any text from our domain). Access, location and invitation mails greet by first name.
- Every send catches `TransportExceptionInterface`, `RfcComplianceException` and `HandlerFailedException`, and logs class and place, never the message, address or token. New methods do the same and return whether the mail went.
- Publish through `PortalEvents` after the commit: `LocationManagerConfirmed`, `LocationSubmitted`, `LocationAccepted`, `PackageRequested`, `PackageWithdrawn`. It catches everything, so a CRM failure never fails the request. Events carry plain values (and the `Package` enum); the subscribers are in `### Crm`. Only Crm may depend on Portal. Portal alone computes an amount, and the events carry it (Rappen, before VAT).
- The CRM copies a manager's data once; a later profile change does not update the contact (Q8).

#### Location editor (`/konto/locations/{number}`)

- One form, one save (`portal_location_save`, `LocationFormSaver`): only touched cards are judged and saved. One invalid touched card stops everything. Otherwise cards save in `LocationCard` case order up to the first refusal; saved ones stay saved (no outer transaction, D3).
- A failed save re-renders with 422 (409 when stale). The bound cards get the fresh stale token only when this request already saved a card, so a real conflict stays one.
- `LocationCard` deliberately has no `basics`, `google` or `package`: name, slug, Google place ID, package and award stay with staff; the entry flow can change the name while the location is not online. The capacity card asks all four numbers (minimum, ideal from and to, maximum). `allow_extra_fields` stays off, so a crafted field is a 422. Address, Regions and Texts get `staff: false`; a staff-locked primary region and the stored meta description (no field here since #89) survive.
- All other cards reuse Cms's form, data class and template: a change there changes `/konto` (`### Cms`). Saves go through `Cms\Form\VenueCardSaver`, uploads through `Cms\VenuePhotoUpload` with `roomsAllowed: false`, towns through `Cms\TownOptions`.
- «Hinweis ans Team» (`LocationCard`, `team_note`) exists only here: the back office shows the text on the venue and in `/admin/pruefung`, without a field.
- The hosts' photo is saved by its own two routes (`…/gastgeber-foto`, `…/entfernen`), not by the form's one save.
- Rooms stay with staff. The order route takes the gallery's photos only; a location holds `AddVenuePhoto::MAX_PHOTOS`, checked under the row lock.
- `LocationEditController`'s routes carry the CSP `ContentSecurityPolicy::PIN_MAP` (address map). The preview loads nothing from Google.
- No card may use a Markdown field yet: the form theme's preview calls the staff route `admin_api_markdown_preview`. `/konto` needs its own first.
- No `/konto` route publishes. "Offline nehmen" unpublishes; the way back is the Übersicht of the entry flow and staff's review.
- `LocationChangesWidget` shows only published venues and subject `venue`: an unpublish shows in the audit log only.

#### Entry flow (`/konto/eintragen`, `/konto/locations/{number}/eintragen`)

- "Neue Location" and an account without a location or draft start here. `OldEntryUrlController` redirects the addresses of the old wizard (`/konto/locations/neu`, `…/einrichten`), which stand in mails already sent.
- Chapter 1 has no location yet: the answers are JSON in `portal_entry_drafts`, read by draft id **and** manager. «Weiter» on `gaeste` makes the location with `CreateOwnLocation` and deletes the draft. From then on every screen saves into the venue through the CMS commands. `EntrySaver` does both (`intoDraft`, `intoVenue`).
- `EntryScreen` lists all 13 screens, 4, 7 and 2 to a chapter; Paket is the first one after the location exists (#131). A new screen is a case there, an `Entry<Name>Data` and `Entry<Name>Type`, a line in `EntryForms::forVenue()` and a template named after the enum value. `cards()` returns whole CMS cards, so a screen cannot clear fields it does not show.
- Trauung, Ausstattung, Essen and Stil share `EntryTermsData` and `EntryTermsType`; which term groups a screen shows stands in `EntryForms::TERM_GROUPS`. The limit of three Stil words is the screen's, not the handler's: the editor and the back office take more.
- A tick taken away clears its stored number too (corkage, overnight rooms, parking), or the handler would tick it again.
- `EntryTextProposal` fills the Text screen while the stored short text is blank, and «Weiter» stores what stands there, untouched or not. An emptied field stays empty in the database, and the next visit proposes again.
- `portal_entry` is the only resume link. A new location starts with the screen Paket stored, so the package is never skipped (#131). With `portal_submissions.current_screen` NULL a draft goes to its first screen without a value, any other location to the Übersicht; a published one leaves the flow.
- `EntrySummary` answers both what the Übersicht lists and where a draft resumes. A new `VenueEdit::MISSING_*` code needs a row there (`EntrySummaryTest`).
- Contact screen: fields and hosts' photo are one form. The fields are saved first, because saving the photo changes the stale token they carry.
- Paket never changes the location's package and orders nothing. A paid choice publishes `PackageRequested` once, without a mail, and is remembered in `portal_submissions.requested_package` until staff accept the location; going back to Gratis publishes `PackageWithdrawn`. A claimed location has no row and gets none, so its wish never becomes an order, and only the limiter stops a repeat. Nothing is ticked before the first answer unless the sign-up link named a package (`PackageWish::selected()`). In review the package is fixed, because accepting takes the wish for the order.
- The Übersicht orders a paid wish (#131). `PackageOrder::of(wish, first_submitted_at, now)` quotes the price before the submit, `PackageOrder::placed(wish, first_submitted_at)` says what was ordered: the day of the **first** submission sets the price. A submitted row without that day only asked for its package, before the order screen existed: it is no order, and the queue says «nur angefragt». The hidden field `amount` carries the price the page showed; another one now is a 422 with the new order, never a silent order. The invoice address is required and goes into the venue's card «Rechnung» through `EntrySaver`. `BillingAddress` has to read that text as `Crm\ValueObject\PostalAddress` does (`BillingAddressTest`), hence no comma in street or town.
- The buttons stand outside the form with `form="entry-form"`, and the first one in the document is hidden and nameless: Enter presses a form's first submit button, so without it Enter would mean «Speichern & beenden». Keep it first.
- Fotos is an empty form plus the photo island in `after_form`, which saves each photo at once. Only the upload without JavaScript branches in `EntryController::screen()`, before the screen's own form: Symfony puts the error for a body above `post_max_size` on the first form asked.
- Everything works without a script; tiles are radios. The layout is a document of its own (`templates/portal/entry/_layout.html.twig`, `assets/styles/admin/_entry.scss`), not `portal/base.html.twig`.
- The chapter pictures are SVGs with their own animation and reduced-motion rule, shown in an `<img>`: never inline them, the CSP refuses their style.

#### Review of new locations

- `portal_submissions.status` says where the review stands, `venues.status` whether the location is online. A claimed location has no row until its first submit.
- `VenuePublishGaps` is the publish rule for submit and accept. The missing `inquiry_email` is the Übersicht's own rule and stops drafts only; do not add it to the gaps. `LocationSubmission` submits: command, both mails with the order, event.
- At most 10 unfinished entries per account (`CreateOwnLocation::MAX_UNFINISHED`): the locations, counted through `portal_venue_access` because a draft submission has no `submitted_by`, plus the rows of `portal_entry_drafts`, an empty one included. A new location is Gratis without an award.
- The queue shows `submitted` and `unpublished`, so a publish in the CMS empties it without code. A row whose account was deleted mails nobody.
- Accepting answers with the `PackageOrder`, read before the wish is cleared, and publishes `LocationAccepted` before the mail. Portal writes no task and no invoice.
- The `<noscript>` upload of the entry flow goes through `PhotoUploadSaver`, which dispatches `AddVenuePhoto` itself: a new check in `VenuePhotoUpload::add()` has to be repeated there.

#### Price page and partner pages

- `/fuer-locations`, `/backlink` and `/partner` are public, outside the firewall: shared `#[Cache]`, no session, the same HTML for everyone. Their POSTs answer `no-store, private` and `noindex, nofollow`.
- Both POSTs end in a 303 to a `UriSigner`-signed confirmation on the cached page. Append the fragment after signing, or the signature never verifies. The honeypot is `website`; the partner's website field is `site`.
- `Portal\ValueObject\PackagePrice` is the one place with a price (#131): Standard and Premium a year in Rappen, half in the first year for an entry first submitted up to 30 June 2027 in Zurich. Templates ask `package_price()`, `founding_price()`, `founding_is_open()` and `founding_last_day()`. On the last day the page's shared cache ends at midnight.
- The package buttons lead to `/konto/registrieren?paket=…`; `quelle` in the page's own URL is handed on. `SignupSource` reads both and drops every value that is not ours; the account keeps them (`portal_users.signup_source`, `signup_package`).
- Package request (the form, for a location that is listed already): mail first, `PackageRequested` only after it went out (else 503), so the CRM never shows a request nobody was told about. Nothing is sent to the address the visitor typed. Keep the field caps at the CRM's column widths: Crm truncates nothing.
- Rules that put the value into a message (`Email`, `Url`) run after `CleanText` in `Assert\Sequentially`: the ICU formatter throws on invalid UTF-8.
- Text blocks `Offer*Block`: only Gratis has a price block, with a `fallback()`; the others return null and implement `ContentBlockPageDefault`. The request card's promises and the terms are plain text in the catalogue: change them together with the blocks.
- The form opens with Standard chosen (owner, 2026-12-15); a POST without a package still fails. `OfferPageTest` pins the number of "zzgl. MWST", so no partial may add one.
- Partner logos: JPG, PNG or WebP, never SVG, at least 360 px wide (the generator never upscales); the MIME type is the server's. An `InvalidPartnerLogo` is a 422 on the field.
- Badge file names under `public/badge/` are stable and embed codes build on `DEFAULT_URI`, never the request host: they live on other people's sites. `_badge_embed.html.twig` needs its own `id_prefix` per use on a page.
- `/partner` shows approved partners only; approve and reject purge the cache only when that page changes. It enters the sitemap with the first approved partner.
- `PartnerLinkChecker` fetches strangers' URLs: only through `app.partner_link_client` (`NoPrivateNetworkHttpClient`), http(s) only, with time, redirect and size caps. Every failure is "not found". It runs nightly as `partner-links` in `bin/cron-daily`; `HostingFilesTest` and `tests/Deploy/run.sh` list the step.

#### Templates, strings, audit

- `portal/base.html.twig` is a copy of the back-office shell. Use `templates/admin/components/*` and the admin form theme; not Admin's `_sidebar`, `_search_trigger`, `admin_navigation` or `app.user.role`.
- Flashes: `PortalFlash::message('key')`; a plain key would be looked up in domain `admin` and show untranslated.
- Catalogue `portal`: "du" for managers, neutral for staff. Staff screens call a venue "Eintrag", `/konto` says "Location"; the role is "Location-Manager".
- A command that implements `AuditableCommand` is logged with the manager as actor through `Shared\Security\PortalActor` (Admin may not name Portal). Logged-out commands are not audited. The audit screen's actor filter knows staff only.
- `/admin/konten` shows every sign-up with source, state and last activity (#131): `PortalAccountListQuery` has one line per Location or draft in an account's row, `PortalAccountState` names the states. The package of an accepted order comes from `Extension\OrderedPackages`, which Crm implements, until it is active («Premium bestellt»). The number of statements does not grow with the page. Its rows write their `<form>`s by hand: `form_start()` in a list repeats an id.
- The claim search is a plain `.table`, not `.table--list`: its `nowrap` pushes the action off a 390 px screen.
- The statistics tab passes `own_traffic_note: true`: a manager's own visits count.

#### Tests and checks

- Use the `PortalSession` trait. `loginUser()` does not work: its session is `MOCKSESSID`, not `KONTOSESSID`. The logged-in manager comes from `createManager()` or `logInAsManager()`; a plain `PortalUserFactory` account has an unusable hash.
- With `AdminSession` in one class, let `AdminSession::setUp` and `tearDown` win and call `forgetPortalThrottling()` before a post to register or forgot. To test the areas' separation, send the id under the cookie name the other area reads (`PortalAdminSeparationTest`).
- `PortalRoutesAreClosedTest` and `LocationRoutesAccessTest` walk new routes by themselves. A new strict requirement must be taught to both, or its 404 fails the walk. Gap: a `PUBLIC_ACCESS` line for a page with `#[CurrentUser]` is not caught, since the attribute gives the same redirect.
- `LocationRoutesAccessTest` sends a real `portal_api` token, or the 403 would be the CSRF listener's and not the voter's.
- A new public POST route needs its body in the `posted()` match of `PublicCacheHeadersTest` and `PublicPagesStartNoSessionTest`.
- After a login the created `PortalUser` is no longer managed: re-read it with `find()` before changing it. A login after a GET of a closed page lands on that page. `assertEmailCount()` sees the last request only: assert before `followRedirect()`. After a link login, clear the cookie jar before logging in again.
- A test that uploads calls `removeVenueMedia()` (`SendsVenueMediaRequests`) in `tearDown`.
- `make lighthouse` and `make validate-html` with `PORTAL=1` log in as `manager@hochzeitslocation.test` (dev only, after `make seed`), who has no location: give the account an `active` row for a location page. The low SEO score is `noindex`.
