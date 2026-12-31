---
paths:
  - "src/Contributions/**"
  - "src/Factory/InvitationFactory.php"
  - "src/Story/ContributionsStory.php"
  - "templates/contributions/**"
  - "templates/admin/contributions/**"
  - "assets/js/admin/copy-link.js"
  - "translations/contributions*"
  - "tests/{Unit,Integration,Application}/Contributions/**"
---

### Contributions

Staff invite a person from the trade; the person gets a personal link and no account.

- **State.** `Invitation::open()`, `start()` and `submit()` only move forward and return whether anything changed. Never set the state another way. Locked and expired are not states: `isUsable($now)` answers both, and `InvitationQuery::byToken()` returns the same null for malformed, unknown, locked and expired. Locking is final, extending means 60 days from today.
- **Event.** `ContributionsEvents::invitationStateChanged()` is called by a controller after the bus returned, only when the state changed. Creating an invitation publishes it too, with `Open`. Handlers publish nothing. A failing subscriber is logged and breaks no request.
- **Token.** It opens the page, so it appears in no log line, audit row or statistic; log the invitation's id. `BeaconPayload` drops every page view below `/einladung/`. An audit summary needs at least one entry (a CHECK refuses an empty one) and holds nothing about the person.
- **Public pages** below `/einladung` answer `private, no-store` and `X-Robots-Tag: noindex, nofollow`, start no session, and leave the `hreflang` block empty (it would print the token). The 404 is rendered, not thrown, so it carries the same headers; it says the same for every reason and names nobody. `robots.txt` stays silent: a crawler that may not fetch the page never sees `noindex`.
- **Previews.** `InvitationPageController::PREVIEW` matches the user agents that fetch a link for a chat preview; they do not set `opened`.
- **Back office.** `admin_invitations*`, `ROLE_EDITOR`. The screen (`show.html.twig`) has one include per panel: a new panel is its own `_<panel>.html.twig` and one line. Every action form carries the token `invitation`.
- **Copy a text.** `assets/js/admin/copy-link.js`: a button with `hidden`, `data-copy-text` and `data-copied-label`, and one `[data-copy-status]` per page.
- **Venue choice.** The form uses the lookup of Cms (`admin_api_cms_curated_venues`). `Geo` is not allowed here: a town name comes by SQL join.
- **Demo data.** `ContributionsStory::TOKEN` is public on purpose and belongs to an opened invitation: `make lighthouse URL=/einladung/<TOKEN>`.
