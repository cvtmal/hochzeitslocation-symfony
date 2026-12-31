# #95 invitations — outcome (2026-12-31)

## Delivered

Staff can invite a person from the trade (R-87 to R-90, R-99). «Einladungen» in the back office lists the invitations and creates new ones; each has a personal link that is valid for 60 days and can be copied, sent by e-mail, extended, locked and deleted. The link opens `/einladung/{token}`, which greets the person by first name and says what is asked. A malformed, unknown, locked or expired link answers 404 with one short page that names nobody. The questionnaire itself comes with #98. The new module is `Contributions`.

## Interfaces

- **Table** `contribution_invitations` (`Version20261231131844`, additive): `kind`, `token` (unique, in clear so that staff can copy it again), `name`, `email`, `profession`, `venue_id` (`ON DELETE SET NULL`), `note`, `state`, `expires_at`, `locked_at`, `last_activity_at`, `created_at`, `updated_at`.
- **Entity** `Contributions\Entity\Invitation`: `open()`, `start()`, `submit()` move forward only and return whether anything changed; `isUsable($now)`. Enums `InvitationKind` (`expert_report`, `guide`), `InvitationState` (`open`, `opened`, `started`, `submitted`), `Profession`.
- **Commands**: `CreateInvitation`, `ExtendInvitation`, `LockInvitation`, `DeleteInvitation`, `SendInvitation`, `OpenInvitation`.
- **Event** `Contributions\Event\InvitationStateChanged(invitationId, state)`, published by controllers through `ContributionsEvents::invitationStateChanged()`.
- **Read models**: `InvitationQuery` (`byId`, `byToken`, `venueName`), `InvitationListQuery::page()`.
- **Mail**: `InvitationMailer::send(Invitation): bool`, `templates/contributions/email/invitation.html.twig`.
- **Routes**: `invitation` (`/einladung/{token}`); `admin_invitations`, `_new`, `_show`, `_extend`, `_lock`, `_delete`, `_send` below `/admin/einladungen`, `ROLE_EDITOR`.
- **Templates**: `templates/contributions/`, `templates/admin/contributions/invitation/`. Catalogue `contributions`. Script `assets/js/admin/copy-link.js` (`data-copy-text`).
- **Demo data**: `ContributionsStory` (six invitations), `ContributionsStory::TOKEN`, `InvitationFactory`. No env variable, no package.

## How to use it

- A public step (#98): get the invitation with `InvitationQuery::byToken($token, $now)`; null means the short 404 page. Give the response the headers of `InvitationPageController::personal()`. After a command that changed the state, publish `InvitationStateChanged` from the controller.
- A new panel on the invitation's screen (#98, #102, #106): one partial `_<panel>.html.twig` and one include line in `show.html.twig`.
- A listener on the state (#99): subscribe to `InvitationStateChanged`; it also fires on creation, with `Open`. A failing subscriber is logged and breaks no request.
- Rules: `.claude/rules/module-contributions.md`.

## Decisions

- **Sidebar item below «Location-Empfehlungen»**, no sub-item: the sidebar has no levels.
- **Locking is final**, and a locked invitation cannot be extended: R-87 names no unlocking, and the dialog says so. Undo: one entity method and one button.
- **No editing**: a wrong address means delete and create again. No requirement names it.
- **The event also fires on creation**, because #99 needs it.
- **The audit log holds no name and no address**, only the action.
- **`show.html.twig` has only this cycle's include**, no empty slots.
- **After «Sperren» and «Löschen» staff land on the list**, also from the invitation's screen. A second «Sperren» shows the success message and changes nothing.
- **A link preview does not set `opened`**: user agents that match `^WhatsApp/`, `facebookexternalhit` or a word ending in `bot`. A real phone whose agent ends in "bot" stays «offen» until #98 saves a step.
- **The greeting takes the name up to the first space.**
- **The public pages reuse the styles of the legal and the error page**, no new public SCSS: #98 rebuilds the first one.
- **`.btn[hidden]` is fixed in the admin button style**, no wrapper element.

## Deviations

- `src/Stats/BeaconPayload.php` drops page views below `/einladung/`: the path holds the secret and `stats_events` is kept for good (accepted by the CTO).
- No `#[CleanText]` on `InvitationData`: `AdminTextConstraintExtension` already adds it to every back-office text field.
- Two small admin styles that the plan did not list: `.card__actions` and `overflow-wrap` on `.property__value` (the link has no break point at 390 px).
- `Profession::Officiant` is labelled «Freie Trauung», as in the click-through preview.
- Mail texts that no document words (`mail.preheader`, `mail.next`, `mail.validity`, `mail.personal`) and `public.title` were written in this cycle.

## Carried forward

- Questionnaire, `contribution_submissions` and the sentence in `/datenschutz`: #98. Topics and invitations of kind `guide`: #99. Files: #102, #105. Draft: #106. Retention: #107.
- «Der Fragebogen folgt hier in Kürze.» (`public.soon`) is a placeholder; #98 removes it. Send no real invitation before #98 is live.
- Minor review finding, not scheduled: a request below a valid link that matches no route (`/einladung/<token>/schritt/1`, or a POST) makes the framework log the address with the token. No link leads there today; #98 can answer a wrong step number in its controller.
- The demo invitations expire 60 days after `make seed`, and a second `make seed` does not renew them: `make db-fresh && make seed`.

## Verification

- `make cs-fix` (no change), `make lint`, `make test` (8391 PHPUnit tests, then Vitest), `make perf-check`, `make admin-lint`, `make admin-test`: green. The full suite ran on the last commit that changes code; only documentation came after it.
- `make db-fresh && make seed`: `/health` is ok, six invitations; a second `make seed` adds none.
- F-3 in headless Chrome on the lane's stack: create with a seeded venue (an empty name answers 422), copy (the clipboard holds the link), «offen»; a request with WhatsApp's user agent leaves «offen»; the visit sets «geöffnet»; send, extend, lock (404, the person's name is not in the page), delete. The seeded expired link answers 404.
- Mail in Mailpit at 390 and 700 px, dark and light, and its text part.
- Public page and 404 page at 390 and 1440 px: no horizontal scroll, same sizes and positions as `/datenschutz` and `/_error/404`, no cookie, `no-store, private`. The Tab key reaches the skip link, header, content and footer in order.
- List, form and invitation screen at 390 and 1440 px: no horizontal scroll of the page; the list scrolls inside its table.
- Lighthouse, dev stack, one run while the test suite was running: public page 96 / 100 / 100, SEO 58 (`noindex` by design); `/admin/einladungen` 89 / 100 / 100, SEO 54.
- `make validate-html`: no errors on the public page, the list and the form; the same checker on the saved 404 page: no errors.
- **Pending for a person:** paste a link into WhatsApp on a real phone after the next deploy, without opening it; the state must stay «offen».
