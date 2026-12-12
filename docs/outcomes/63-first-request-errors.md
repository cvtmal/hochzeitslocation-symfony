# #63 first-request-errors — outcome (2026-12-12)

## Delivered

**Cause.** `doctrine.dbal.persistent: true` kept one database connection per php-fpm worker. Neon closes idle connections when the compute suspends after 5 idle minutes, so the worker's next query ran on a dead handle and failed with `Doctrine\DBAL\Exception\ConnectionLost`, "server closed the connection unexpectedly": one error page per worker, then fine. Only `/merkliste` with saved venues and a logged-in `/konto` query the database without the HTTP cache in front, which is where the error showed on 2026-11-08. A slow wake alone gives a slow 200, not an error.

**Evidence.** Reproduced locally 7 of 7 times (research, results table): with `persistent: true`, terminating the backends or restarting the database gave a 500 on the first `/merkliste` with a cookie and on the first logged-in `/konto`; with persistence off both answered. Production's logs of 2026-11-08 are not in the repository, so the production side is inferred from the same config and Neon's documented behaviour; the owner's check below decides.

**Fix.** No environment keeps a persistent connection any more, and a failed driver `connect()` is repeated once after 0.2 s. Queries are never repeated. The login page and the empty Merkliste need no connection at all; a test pins that.

## Interfaces

- `App\Shared\Doctrine\Middleware\ConnectRetryMiddleware` (`final readonly`, autoconfigured `doctrine.middleware`, priority 0) and `ConnectRetryDriver` (`connect()` only; catches `Doctrine\DBAL\Driver\Exception`, `ClockInterface::sleep(0.2)`, one more `connect()`).
- `config/packages/doctrine.yaml`: no `persistent` key in any block.
- Test double `App\Tests\Support\Doctrine\FailingConnectMiddleware` (`failNext(int $times = 1)`, `attempts()`, `reset()`), with `FailingConnectDriver` and the exception `FailedConnect` (SQLSTATE 08006); wired in `config/services.yaml` `when@test`, tag priority 5 (closer to the real driver than the retry).
- No route, table, env variable, package or template changed.

## How to use it

- A test that needs a refused connection: `FailingConnectMiddleware::failNext()` before the request, `reset()` in `setUp()` and `tearDown()`, and no `beginTransaction()` in `setUp()` so the request makes the first connect (`tests/Application/Shared/FirstConnectionFailureTest.php`).
- Never put `persistent: true` back (`tests/Unit/Shared/ProductionConfigTest.php::test_no_environment_asks_for_a_persistent_connection`); never wrap a query in a retry.
- Runbook and the owner's checks: `docs/operations.md` § First-request errors (#63).

## Decisions

- **Persistent connections off in every environment**, not only production: one behaviour to test. Undo: `persistent: true` in `doctrine.yaml` and delete the pin.
- **One retry after 0.2 s for any driver exception at connect**, no loop. Undo: delete the two middleware classes.
- **The pin is a unit test on the YAML**, not an integration assertion on the connection params, which sees the test env only and would miss a `when@prod` entry. Undo: move the assertion.
- **Test-only exception `FailedConnect`**, because DBAL's concrete driver exceptions are `@internal`. Undo: `Driver\PDO\Exception::new()`.
- **The first failed attempt is not logged**: production has no Monolog; a second failure reaches Sentry as before. Undo: an `error_log()` line in `ConnectRetryDriver`.
- **No application test for "fails twice → error page"** (the unit test pins it) **and none for a logged-in `/konto`** (checked by hand, see Verification).
- **`docs/operations.md`'s "Channel binding has two gaps" sentence corrected in place** to one gap (CTO's instruction).

## Deviations

- The plan left the comment above `db-fresh` in `Makefile` and the wording "`persistent: true`" in `.claude/rules/module-inquiries.md:19` under Carried forward. The CTO's spawn prompt asked for both to be corrected, so they are: the Makefile comment only (no recipe change; the `restart php` stays and is now only a clean start), and one clause of the advisory-lock rule.
- `PAUSE_SECONDS` is a typed constant (`private const float`); `connect()` has no phpdoc, like `ChannelBindingDriver`.
- **The middleware has a clock of its own** (`config/services.yaml`: `$clock` is an inline `NativeClock`), where the plan wanted autoconfiguration alone. With the shared `clock` service injected, building the connection initialised it, and `ChangeVenueTierTest`, which replaces the clock after `RollsBackDatabase` has begun its transaction, failed in `TestContainer::set()` (1 error in the first full run). Undo: delete the entry; then no test may replace the clock after its first query.
- `FailedConnect::getSQLState()` returns `string` (PHPStan refused the unused `?string`); the YAML pin also asserts that the top-level `doctrine.dbal` block is an array, so it cannot pass by skipping it.

## Carried forward

- **Pending human verification, the production check** (owner, after the next deploy): leave the site alone for 6 minutes, then open `/merkliste` with one saved venue and `/konto` while logged in. Both load: the fix holds. An error page: take the exception class from Sentry and reopen #63.
- **Evidence for 2026-11-08** (owner, optional): Sentry search that day for `ConnectionLost` or "server closed the connection unexpectedly" on `/merkliste` and `/konto`. A hit confirms the cause; no hit leaves it at the local reproduction.
- Connection setup time Hostpoint → Neon per uncached request is not measured (only measurable in production). If pages are slow after the deploy, Neon's pooled endpoint (`-pooler` host) is next. No cycle scheduled.
- `/health` and uncached pages still answer an error while the database is away longer than the retry, after up to 2 × 10 s. Out of R-35. No cycle scheduled.
- The performance baseline (`docs/performance-baseline.md`) was not re-measured: the local connect has no TLS and says nothing about Neon.
- `make db-fresh` still restarts php; harmless, could go in a later Makefile cycle (#58 owns the file).
- Review, minor, not scheduled: the docblocks of `ConnectRetryMiddleware`, `ConnectRetryDriver` and `FirstConnectionFailureTest` speak of a refused connect on 2026-11-08; the cause is the dead kept connection named above, and a really refused connect was never reproduced (the retry is proven by tests only).

## Verification

- `make cs-fix`, `make lint`: exit 0. `make test`: exit 0, PHPUnit 6147 tests / 69712 assertions, Vitest 478 tests. (The first full run had 1 error, `ChangeVenueTierTest`, fixed by the middleware's own clock, see Deviations.)
- The Done-when: `tests/Application/Shared/FirstConnectionFailureTest.php`, 3 tests. `/merkliste` with a cookie answers 200 after one refused connect, with exactly 2 connect attempts; `/konto/anmelden` and the empty `/merkliste` answer 200 with 0 attempts. Proof that it tests the fix: with the `try`/`catch` taken out of `ConnectRetryDriver`, test 1 failed with a 500 and the other two stayed green; restored, 3 of 3 green.
- `tests/Unit/Shared/Doctrine/ConnectRetryMiddlewareTest.php` (4 tests: one repeat after 0.2 s, no second repeat, none after success, none for another error), `ProductionConfigTest` (11 tests; the new pin was red with `persistent: true` put back at the top level, a `when@` block was not tried), `tests/Integration/Shared/Doctrine/ConnectRetryMiddlewareTest.php` (1 test).
- By hand with `curl` on port 8002 (dev env, demo data, a cookie with two saved venues, the dev manager logged in), workers warmed with 6 requests each time: after terminating the backends on `app`, `/merkliste` 10 of 10 × 200 and logged-in `/konto` 3 of 3 × 302 to `/konto/locations/neu` (its usual redirect); after `docker compose restart database`, the same 10 × 200 and 3 × 302, `/konto/anmelden` 200, no `[critical]` line in the php log. Before the fix the first request of each kind was a 500 (research).
- `/health` answered `{"status":"ok"}` before the stack was stopped. No page's HTML, CSS or copy changed, so no width check and no browser run.
- Review (2026-12-12): the four test files green; with the retry removed, or the test double's priority below 0, test 1 of `FirstConnectionFailureTest` answers 500; the pin is red for `persistent: true` under `when@prod` too; without the inline `NativeClock` `ChangeVenueTierTest` errors; the `curl` run above repeated with the same results.
- Pending for a human: the production check and the optional Sentry search (Carried forward, first two items).
