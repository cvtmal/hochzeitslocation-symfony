# #112 bexio-settings — outcome (2027-01-01)

**For Junus and the owner.** Create a token on developer.bexio.com/pat. In the back office open «Einstellungen» → «Bexio», paste it, press «Speichern», then «Verbindung prüfen». The page now offers the entries of your Bexio account: choose seven values, save, and check again until it says «Alles ist eingerichtet.» The token is valid for 60 days; then paste a new one, save and check.

## Delivered

An admin enters the Bexio token and seven account ids in the back office, reads the token back in full, and checks the connection without a shell. Both are stored in one row of the database, the token in clear text on the owner's word (S34). The Bexio adapter and `app:billing:check` read that row; the `BEXIO_*` env variables are gone, the base URL parameter stays. A Mitarbeiter sees no link and gets 403. The audit log names the changed settings, never their values. Without a token every billing call says "not configured" as before, and nothing is sent.

## Interfaces

- Routes: `admin_billing_settings` (GET, POST `/admin/bexio`), `admin_billing_settings_check` (GET `/admin/bexio/pruefen`, changes nothing), both `ROLE_ADMIN`.
- Table `billing_settings` (key `system`, only `bexio` allowed): `api_token`, `api_token_stored_at`, `user_id`, `language_id`, `bank_account_id`, `currency_id`, `payment_type_id`, `account_id`, `tax_id`. No row is seeded.
- Command `SaveBillingSettings`; read model `BillingSettingsQuery::current()`; value object `AccountIds` (the one place that maps a setting's name to its property).
- `ConnectionSetting::$name` (was `$variable`) and `isChosen()`.
- Catalogue `billing`; navigation entry «Bexio» after «E-Mail-Vorlagen».
- `Billing` may depend on `Admin`.

## How to use it (for #113)

- `BillingNotConfigured::$translationKey` is a German sentence for an admin, in the catalogue `billing`. Show that, not the English message.
- `Tests\Support\Billing\FakeBexio::connect(self::getContainer())` puts the real adapter in the test container and answers its check. Call it before the first request.
- `BexioConfig` reads the row at each use, never in a constructor, so the container builds without the table.

## Decisions

- The seven ids are one value object, `AccountIds`, instead of seven properties in five classes. Undo: inline it.
- The check is a GET with its own address and shows its result directly. Undo: a POST with a redirect, but then the choices need storing.
- An unavailable or refusing Bexio shows its English message as a small line below the German sentence, because S34 asks for what Bexio answers.
- The form refuses everything a table constraint would refuse: Postgres prints the refused row, token included, and that text reaches the error log.

## Deviations

- The entity has three getters that only keep PHPStan from reporting unread properties.

## Carried forward

- No reminder before the token expires, no second system, no OAuth (S34).
- Minor, not scheduled: at 390 px the closed bank account select cuts off the id; a very long unbroken word in Bexio's English message would widen the page.
- In `dev` the real adapter is wired: saving a token there and pressing the check calls the real Bexio.

## Verification

- `make test-parallel` over the Unit, Integration and Application tests of `Billing` and `ModuleBoundariesProbeTest`: 103 tests green. Migration up, down and up again.
- `make lint` green.
- Pages at 390 and 1440 px in headless Chrome (the browser extension was not connected), beside «E-Mail-Vorlagen»: form, check without a token, and the page with selects (from a test's response). `make validate-html`: no errors on all three. The result cards for a refused token and an unavailable Bexio are covered by tests only. After this check the two buttons got a gap and the hint about the choices was hidden once they are shown; the gap was looked at again at 1440 px, the hint was not.
- Left to the CI of the pull request: `ShellTest`, `ExtensionPointsTest`, `AdminRoutesAreProtectedTest`, `tests/Integration/Shared/Translation`, `PublicCopyAddressTest`, `CheckProductionEnvCommandTest`, `make release-check`, the deploy tests, and the rest of the suite.
- Pending for a human: the connection with a real token, on the live page only.
