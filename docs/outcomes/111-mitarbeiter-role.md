# #111 mitarbeiter-role — outcome (2027-01-01)

## Delivered

The staff role stored as `editor` is called «Mitarbeiter» everywhere a person reads it. A Mitarbeiter does sales: everything in «CMS» and «CRM», now with «Konten» (moved out of «Einstellungen», same address `/admin/konten`) and with the three deletes that were for admins only. The deal board no longer sends a Mitarbeiter any sum of money.

| | Mitarbeiter | Admin |
|---|---|---|
| CMS and CRM screens | yes | yes |
| «Konten»: list, deactivate, reactivate | yes | yes |
| Delete an unpublished venue, a Location without deals, a deal | yes | yes |
| Delete a published venue or a Location with deals | no | no |
| Amount of a single deal (card, list, record), package prices, counts | yes | yes |
| Board: open sum in the head, sum of each of the six columns (won and lost included) | no | yes |
| CSV exports of Locations, contacts and deals | no (403) | yes |
| «Einstellungen»: Benutzer, Audit-Log, E-Mail-Vorlagen | no (403) | yes |

Good to know, for the owner:

- `app:stats:sales-board` publishes turnover to a page that anyone with its link can read, outside the back office. Do not give a Mitarbeiter that link.
- A deal has no condition on its delete, so a Mitarbeiter can delete a Location's deals and then the Location. Both are in the audit log.
- Single amounts stay visible, so someone can add them up by hand.

## Interfaces

- `AccountsController` and `PortalAccountsNavigationItem`: `ROLE_EDITOR`, section `Crm`, priority 400 (Locations, Konten, Deals, Anfragen, Aufgaben).
- `DealBoardProps::of($board, $filter, bool $withSums)`; without sums, `sumRappen` is `null` in every column and `openOne`/`openOther` carry the count only. `DealBoardProps::openFigure(?int $sumRappen, int $count)`: `null` gives «Offen: 9 Deals». New key `deal.board.open_count` (domain `crm`).
- `AdminStory::EDITOR_EMAIL`: `make seed` also creates `mitarbeiter@hochzeitslocation.test`, same password and secret as the dev admin.
- No migration, no environment variable, no runbook section. Nobody has to log in again.

## How to use it

- The rule for later money screens (#110, #112 to #114) is in `.claude/rules/module-admin.md`, bullet "Roles (S33)": `#[IsGranted('ROLE_ADMIN')]` on the controller plus `requiredRole()` on the navigation item.
- A figure on a page both roles open: leave it out in the controller, as `src/Crm/Controller/DealListController.php` does. Island props are page source.
- To open dev pages as a Mitarbeiter with `ADMIN=1`, set `ADMIN_DEV_AUTOLOGIN_EMAIL=mitarbeiter@hochzeitslocation.test` in `.env.local`.

## Decisions

- Code names stay (`AdminRole::Editor`, `ROLE_EDITOR`, stored value `editor`); only the label changed. Undo: one line in `translations/admin+intl-icu.de.yaml`.
- One `bool $withSums` instead of a second props class or query. Undo: pass `true`.
- The tests "an editor may not" for «Konten» and the deletes are gone; the admin's tests now run as both roles.
- The CSV exports stay admin only, because a file of all deals is a sum one click away.

## Deviations

- `CompanyRecordTest` also asserted that an editor has no «Aktionen» menu; that assertion is removed. A comment in `VenueEditorTest` was corrected.
- The Chrome extension was not connected, so the pages were checked in a local headless Chrome.

## Carried forward

No open work. Minor review findings, not scheduled: the rule "every screen of invoices is `ROLE_ADMIN`" in `.claude/rules/module-admin.md` does not say that the venue card «Rechnung» (billing address, no figure) stays open to a Mitarbeiter; the 422 case of `DealBoardTest` does not assert that the sums are missing (checked by hand in the review); `VenueEditorTest` still has a method named `an_admin_sees_delete…`.

## Verification

- `make cs-fix`, `make lint`: green. `make admin-test`: green.
- `make test-parallel` with eight of the nine changed PHPUnit classes (`VenueEditorTest` changed only in a comment): 159 of 160 passed; the one failure was the outdated assertion above, and that test passed after the fix. The whole suite is green in the pull request's CI (#82, 11 checks at `719020b8`).
- `make validate-html`: no error or warning on `/admin/konten`, the board, a deal, a Location and an unpublished venue as admin, and on the board and a deal as Mitarbeiter.
- Headless Chrome, both roles, 1440 px and 390 px: navigation, «Konten», board, deal and Location pages, no sideways scrolling. As Mitarbeiter also: a card moved and moved back (no sum appears), an account deactivated and reactivated, a deal deleted, a venue taken offline (only then the delete button shows, 1440 px and 390 px), 403 on Benutzer, Audit-Log and the deal CSV.
- `make seed` twice leaves one user of each role; `make db-fresh`, `make seed` and `/health` are fine.
- Review, over HTTP on the seeded app: a Mitarbeiter gets 403 on all 11 addresses of «Einstellungen» probed (GET and POST) and on the four CSV exports, and no sum on the board, also with invalid filters (422); an admin still opens every one of those pages and sees the sums.
- Pending for a human: nothing.
