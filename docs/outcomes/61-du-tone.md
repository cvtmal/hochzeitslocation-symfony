# #61 du-tone — outcome (2026-12-12)

## Delivered

Every German text the site itself writes for a couple or a location manager now says "du" (lower case, singular) and has no "ß": the public pages, the Merkliste, the inquiry form and its mails, `/konto` and its mails, the error pages and the legal pages. Eleven catalogues were reworded (203 lines), keys and placeholders unchanged. Manager mails greet with "Hallo {name}" / "Hallo". Symfony's own eight formal messages (choice, upload size, CSRF token, login throttling) are overridden. Two guard tests keep it that way, and the rule files say "du". Requirement R-32, Mentor task T-20. No migration, no route, no template change, no package.

## Interfaces

- `tests/Unit/Shared/PublicCopyAddressTest.php` — refuses capitalised `Sie/Ihr/Ihre/Ihrem/Ihren/Ihrer/Ihres/Ihnen` and `ß` in 13 `de` catalogues (`CATALOGUES`; `validators` without `cms.*`/`crm.*`), in `cms` `venue.error.*` and in the mail templates (`MAIL_TEMPLATE_DIRS`). Allow list `THIRD_PERSON` by domain and dotted key; a stale entry fails.
- `tests/Integration/Shared/Translation/VendorCopyAddressTest.php` — the same eight words in the merged `de` catalogue of `validators` and `security` (framework messages included); own `THIRD_PERSON` list of three validator messages that mean "it".
- `translations/validators.de.yaml` (5 ids), `translations/security.de.yaml` (3 ids) — new plain catalogues, keyed by the English vendor sentence. The app's own keys stay in the `+intl-icu` files.
- `translations/{search,portal,shared,validators,inquiries,styleguide,favorites,seo,messages,stats,cms}+intl-icu.de.yaml` — reworded values only.
- Rules: `.claude/rules/i18n.md` (address rule, checks), `module-shared.md` (Built in #61), `module-portal.md` (greeting, tone), `module-search.md` (one quoted sentence).

## How to use it

- A new catalogue for couples or managers: add its domain to `CATALOGUES` in `tests/Unit/Shared/PublicCopyAddressTest.php`; a new folder of mail templates to `MAIL_TEMPLATE_DIRS`.
- A capitalised "Sie/Ihr" that means "she/they/their": add its exact fragment to `THIRD_PERSON` under domain and key.
- A Symfony update that brings a new formal message makes `VendorCopyAddressTest` fail: add the override to `translations/validators.de.yaml` or `security.de.yaml`.

## Decisions

- D1 The old `PublicCopyAddressTest` (it refused "du") was inverted, not kept beside a new test. Undo: `git revert`.
- D2 `inquiries` `form.message_default` has no pronoun: it is the couple's letter to the venue.
- D3 Manager greetings "Guten Tag" → "Hallo" (9 lines in `portal`).
- D4 `cms` `venue.error.*` is in scope (managers see it in `/konto`); `validators` `portal.onboarding.reason_required` was reworded with its catalogue.
- D5 `inquiries` `email.venue.reply_note` is a mail to a manager and says "du".
- D6 Singular "du" for couples, never "ihr/euch".
- D7 Imperatives: "versuche es" and "schreib uns" in every catalogue; `portal` `invite.mail.*.subject` reads "Du bist Location-Manager für {venue}". Each is one catalogue line.
- D8 Three vendor validator messages with a third-person "Sie" ("Diese Zeichenkette ist zu lang. Sie sollte …") stay as Symfony ships them and are allow-listed.
- D9 `VendorCopyAddressTest` does not refuse "ß": the plan lists only the formal messages. Undo: one pattern and 13 override lines (ids in `.rpi-tracking/subagents/phase5-vendor.md`).

## Deviations

- Phase 2 glued two words in `translations/search+intl-icu.de.yaml` (`deineHochzeit` in 37 landing intros, `deinedigitale` once); repaired in Phase 3. Neither guard sees a missing space.
- Seven assertions were reworded although they had not failed (an earlier assertion of the same test stopped it); all quoted removed wording.
- Rule edits beyond the plan's two steps: `module-portal.md` (2 lines), `module-search.md` (1 line), the #40 note in `module-shared.md` (1 line); each sentence was false after the rewording.
- Phases 4 and 5 share one wip commit.
- The page check ran in headless Chrome and curl, not in the Chrome extension; it emptied the lane's Mailpit before reading the four mails and created a test account, an inquiry and a draft location in the lane's dev database.

## Carried forward

- **Owner check:** `content_blocks` and `crm_email_templates` rows that staff edited in production may still say "Sie"; they are not in the repository. A read-only count query belongs to whoever picks it up (no cycle yet).
- **Guard gap:** no test sees a missing space after a reworded word. The review read all 203 reworded line pairs once and found no further glued word; a guard is not scheduled.
- Minor review findings, not scheduled: the guard skips `validators` `cms.*` and all of `cms`/`admin` except `venue.error.*` although `/konto` shows some of those keys (none formal today); it can pass on nothing if the `cms` prefix is renamed, a mail folder is emptied or a catalogue file is empty; the `security.de.yaml` overrides are never shown (the login controllers use an app key) and the docblock of `VendorCopyAddressTest` says otherwise; `module-shared.md` counts 12 vendor "ß" messages, it is 13; `i18n.md` l. 29 and 91 are slightly too broad; `assertEmailHtmlBodyContains($mail, 'Hallo')` pins less than "Guten Tag" did (no mail lost its greeting); two style mixes (`portal:223`, `validators.de.yaml:8`/`9`).
- Twelve vendor validator messages still carry "ß" (D9); not scheduled.
- `validators` `required` "Bitte einen Namen eingeben." stands beside "Bitte gib PLZ und Ort an." on `/konto/locations/neu`: a style mix, no formal address; for #75 (Toni's texts).
- A 6000-character phone number shows "Bitte gib eine gültige Telefonnummer an." twice in the inquiry form; older than this cycle, not scheduled.
- `/konto` at 390 px: the breadcrumb "Meine Locations" wraps beside the two buttons; labels unchanged here, not scheduled.
- For the CTO: `docs/rpi-cycles.md:411` says the back office "keeps its wording"; it is "du" already. Line 413 names four refused words, the test refuses eight and "ß".
- `tests/Application/Seo/LandingOverrideSeoTest.php:33` keeps "Ihre Hochzeit": staff text the test stores itself.

## Verification

- `make cs-fix` exit 0 (0 files); `make lint` exit 0 (PHPStan no errors, translations valid, admin lint); `make test` exit 0 (PHPUnit 5954 tests, 69652 assertions; Vitest 35 files passed); `make perf-check` exit 0 (23 tests, 291 assertions). Logs: `var/phase6-*.log`.
- `grep -c 'ß' translations/*.yaml`: 0 in every file. The remaining capitalised "Sie/Ihr" in `de` catalogues: `crm` 2 and `cms` 1 (staff, third person), `seo` 1 and `shared` 1 (allow-listed), two comment lines in the override files.
- Pages at exactly 390 px and 1440 px (headless Chrome, automated overflow and clipping test on every page, 18 screenshots read by eye; wording with curl): home, listing with its three filter overlays, landing page, nearby page, venue, Merkliste empty and filled, inquiry form with errors and confirmation, both inquiry mails; `/konto`: registration and its mail, password reset and its mail, login with a wrong password, location list, editor (7 sections), photos, statistics, profile, claim search, new location and wizard steps 2–5. No formal address, no broken sentence, no overflow. Detail: `.rpi-tracking/subagents/phase6-pages.md`.
- `make validate-html URL=/` exit 0; `URL=/konto PORTAL=1` exit 2 on Symfony's redirect stub (the seeded manager has no location, `/konto` redirects); `URL=/konto/locations/neu PORTAL=1` exit 0.
- Review (2026-12-12): 0 critical, 0 major, 8 minor. `make lint` and the two guard tests re-run green. The Chrome extension was not connected (Owner inbox O-4), so the review accepted the headless page check above and did not repeat it.
- **Pending human verification:** the photo limit error (needs 31 uploads; only its catalogue text was read), the editor of a published location with the offline section, statistics with data, wizard step 6 and the submit mails, the access request and its mails, the throttling messages, JS-only states (toasts, geolocation error, upload queue), a real phone.
