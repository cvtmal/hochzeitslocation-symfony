# #87 logo — outcome (2026-12-12)

## Delivered

The owner's new logo replaces the placeholder `logo-hzl.png` everywhere the site shows it: the public header and footer use `logo-pos.svg`, every mail uses `logo-pos.png` on its white plate, and the `/konto` auth pages (login, register, forgot, reset, notice) show `logo-neg.svg` on the dark panel in place of the text wordmark. The favicon is the logo's pink heart. The old file is deleted and no code names it. The back-office login and both sidebars keep the text wordmark (D-012). Requirement R-52; Mentor task: none (R-52 has no `T-n`).

## Interfaces

- `assets/images/logo-pos.svg`, `assets/images/logo-neg.svg`, `assets/images/logo-pos.png` (842 × 223, 9.1 KB): byte copies of `docs/reference/logo/HochzeitsLocation_{pos.svg,neg.svg,pos.png}`.
- `templates/layout/_header.html.twig`: `<img>` 113 × 30 (26 px high below `md`, by the unchanged CSS). `templates/layout/_footer.html.twig`: 106 × 28. `alt` stays `layout.logo_alt`.
- `templates/emails/layout.html.twig`: `email.image('@images/logo-pos.png', 'image/png')`, 106 × 28.
- `templates/portal/base_auth.html.twig`: `<img class="auth__logo">`, `logo-neg.svg`, 181 × 48, `alt` from `shell.wordmark` (`portal`).
- `assets/styles/admin/_login.scss`: new rule `.auth__logo` (`height: 48px`, `width: auto`, `margin-bottom: 6px`). `.auth__wordmark` is unchanged.
- `assets/icons/favicon.svg`: one path, `fill="#ff0096"`, `viewBox="182.71 -0.87 29.06 29.06"`.
- `bin/build-release`: `verify()` names `assets/images/logo-pos.png`.
- No route, service, table, key, package or env variable.

## How to use it

- A new logo: replace all three files in `assets/images/` together, then adjust the `width`/`height` attributes to the new ratio (four templates) and measure the favicon's `viewBox` again. The note is the "Logo and favicon" line and "Built in #87" in `.claude/rules/module-shared.md`.
- The logo on another dark surface: `<img class="auth__logo" src="{{ asset('images/logo-neg.svg') }}">` works inside `.auth__brand`; a sidebar needs its own size rule.
- Guards: `BaseLayoutTest` (header and footer sizes and `src`), `InquiryMailerTest` (106 × 28), `PortalLoginTest::test_the_login_page_shows_the_logo_for_dark_ground_with_its_size`.

## Decisions

- **The owner's files are copied unchanged** (plan D-2): no resampling, no SVG minifying (4.4 KB each). Undo: export smaller files.
- **The favicon is the logo's heart** (plan D-3): it reads at 16 px, and the old pin is no longer in the brand. Undo: `git checkout main -- assets/icons/favicon.svg`.
- **`width` attributes are rounded** (113, 106, 181) while CSS keeps `width: auto` (plan D-4): the drawn width follows the SVG's 3.781 ratio (113.4, 98.3 on a phone, 181.5 px).
- **Own class `auth__logo`** in place of a restyled `.auth__wordmark`: the back-office login shares `_login.scss` and keeps its text. Undo: delete the rule and restore the `<span>` in `base_auth.html.twig`.
- **`margin-bottom: 6px` on `.auth__logo`** (session 2, Step 5.5): the SVG has no space under its letters, so "Konto" sat 2 px under them; the text wordmark has its line's leading. Undo: delete the declaration.

## Deviations

- **Plan D-1 reduced by the CTO (D-012):** only the `/konto` auth pages get the logo. Steps 3.2 and the sidebar halves of 3.3/3.4 were not built.
- **Lighthouse SEO is 69 on `/` and 58 on `/konto/anmelden`, not ≥ 95.** The only failing audit on `/` is `is-crawlable`: the dev stack sends `X-Robots-Tag: noindex` (Symfony in debug mode); `/konto` is `noindex, nofollow` on purpose. Neither comes from this cycle. No prod-mode run (`make perf-lighthouse`) was made.
- **The full `make test` ran before the 6 px margin.** After it: `make sass`, `make perf-check`, `make cs-fix`, release-check, `make lint` again, and a filtered PHPUnit run (600 tests: Portal, the layout and mail tests, the tests that read CSS). The full suite was not rerun on the final tree.
- The header shift was compared against the old logo emulated in the same page (old PNG, 135 × 30), not against a second stack on `main`; the header stylesheet is unchanged.

## Carried forward

- **The rest of plan D-1** (logo in the back-office login and in both sidebars): a small later cycle, if the owner wants it. Not scheduled.
- **Letter height in the header:** the two-line logo at 30 px (26 px on a phone) has letters about 12 px (10 px) high. §87 says "keep the displayed height", so it stays. Question for the owner and W1 #67 (owner of the header): a taller header logo? Screenshots: `.rpi-tracking/pagecheck/shots/home-{390,1440}-header-logo.png` (lane only, not committed).
- **No `logo` in the Organization JSON-LD** (`src/Seo/SiteJsonLd.php:11`): Seo module, a later Seo cycle.
- `/favicon.ico` answers 404, as on `main` (there is only the SVG icon). Not scheduled.
- `docs/reference/public/*.dc.html` still show the old logo (drawn boards, out of scope).
- Review (c87-review): no critical, no major finding; one minor (the Mentor line was missing here), fixed in this file. Nothing left to schedule.

## Verification

- `make cs-fix` (0 files changed), `make lint`: pass, both again on the final tree.
- `make test`: pass, PHPUnit 5997 tests / 68673 assertions, Vitest 35 files (before the 6 px margin, see Deviations). After it: `make perf-check` pass (23 tests), filtered PHPUnit pass (600 tests, 5549 assertions).
- `RELEASE_REF=WORKTREE make release-check`: all checks passed. `shellcheck bin/build-release` and `dash -n bin/build-release`: exit 0.
- `grep -rn "logo-hzl" templates assets src tests bin config translations admin-ui/src .claude/rules`: prints nothing.
- Page check, headless Chrome at exactly 390 and 1440 px, scale 2 (`.rpi-tracking/pagecheck/findings.md`): `/`, `/location/alpstube-buchenrain`, `/_styleguide`, `/konto/anmelden`, `/admin/login`. No horizontal overflow, logos loaded and sharp, no console error or failed request. Header 68 px (390) and 92 px (1440) with the new and the old logo; `.site-header__actions`, the heart and the menu button moved 0 px. Header logo 98.3 × 26 and 113.4 × 30, footer 106 × 28, `/konto` 181.5 × 48. `/admin/login` shows the text wordmark and no image. Favicon: a centred, unclipped heart at 16 and 32 px. The `/konto` logo block was looked at again after the margin (500 px wide window).
- Mail: one inquiry sent on the lane; the guest's mail in Mailpit carries `logo-pos.png` inline (9113 bytes), `width="106" height="28"`, and shows it on the white plate (dark variant, 700 px wide, read by eye; the narrow screenshot is a 500 px layout cut to 390 px, so it proves the logo only).
- `make lighthouse URL=/`: 100 / 100 / 100 / 69 (SEO: see Deviations), CLS 0. `make lighthouse URL=/konto/anmelden`: 100 / 100 / 100 / 58. `make validate-html` on both: no errors.
- Not checked: the `/konto` shell and the admin shell (unchanged by D-012), Safari and Firefox.
- Review, on the final tree: `make lint` pass, the logo tests pass (47 tests), ShellCheck exit 0; headless Chrome at 390 and 1440 px on `/`, `/konto/anmelden`, `/konto/registrieren`, `/konto/passwort-vergessen`, `/admin/login`: same rects as above, "Konto" 8 px under the logo, no overflow, no console error. Lighthouse report read: `is-crawlable` is the only failing SEO audit on `/`.
- Pending human verification: a real mail client in dark mode (Gmail or Outlook app), a real phone, Safari and Firefox (the SVGs carry their colours in an inline `<style>`; Apple's Quick Look draws them right, and the files are served without a CSP header).
