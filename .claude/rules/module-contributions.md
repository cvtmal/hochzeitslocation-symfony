---
paths:
  - "src/Contributions/**"
  - "src/Factory/InvitationFactory.php"
  - "src/Factory/QuestionnaireSubmissionFactory.php"
  - "src/Factory/StoredFileFactory.php"
  - "src/Factory/TopicFactory.php"
  - "src/Story/ContributionsStory.php"
  - "templates/contributions/**"
  - "templates/admin/contributions/**"
  - "assets/js/admin/copy-link.js"
  - "assets/js/questionnaire-photos.js"
  - "assets/styles/contributions/**"
  - "translations/contributions*"
  - "tests/{Unit,Integration,Application}/Contributions/**"
---

### Contributions

Staff invite a person from the trade; the person gets a personal link and no account.

- **State.** `Invitation::open()`, `start()` and `submit()` only move forward and return whether anything changed. Never set the state another way. Locked and expired are not states: `isUsable($now)` answers both, and `InvitationQuery::byToken()` returns the same null for malformed, unknown, locked and expired. Locking is final, extending means 60 days from today.
- **Event.** `ContributionsEvents::invitationStateChanged()` is called by a controller after the bus returned, only when the state changed. Creating an invitation publishes it too, with `Open`. Handlers publish nothing. A failing subscriber is logged and breaks no request.
- **Token.** It opens the page, so it appears in no log line, audit row or statistic; log the invitation's id. `BeaconPayload` drops every page view below `/einladung/`. An audit summary needs at least one entry (a CHECK refuses an empty one) and holds nothing about the person.
- **Public pages** below `/einladung` get `private, no-store`, `X-Robots-Tag: noindex, nofollow` and `Referrer-Policy: strict-origin` from `PersonalPageHeadersListener` (no controller sets them; a referrer would carry the token into the log). They start no session and leave the `hreflang` block empty (it would print the token). The 404 is rendered, never thrown, because the router's message would log the token; it says the same for every reason and names nobody. `robots.txt` stays silent: a crawler that may not fetch the page never sees `noindex`.
- **Previews.** `InvitationPageController::PREVIEW` matches the user agents that fetch a link for a chat preview; they do not set `opened`.
- **Back office.** `admin_invitations*`, `ROLE_EDITOR`. The screen (`show.html.twig`) has one include per panel: a new panel is its own `_<panel>.html.twig` and one line. Every action form carries the token `invitation`.
- **Copy a text.** `assets/js/admin/copy-link.js`: a button with `hidden`, `data-copy-text` and `data-copied-label`, and one `[data-copy-status]` per page.
- **Venue choice.** The form uses the lookup of Cms (`admin_api_cms_curated_venues`). `Geo` is not allowed here: a town name comes by SQL join.
- **Questionnaire.** `Questionnaire\Questionnaires::for($kind)` returns the definition of a kind (`ExpertReportQuestionnaire`; null for a guide until #103). A new kind is one class that implements `Questionnaire`, plus texts under `questionnaire.<kind>.*`; the controller, form and panel read `Step` and `Field` only. `SubmissionMailer` also reads the codes `email`, `full_name`, `profession` and `location`: a questionnaire without `email` and `full_name` sends no proper mail, and a missing `email` leaves only a log line. `Field::$required` is the message key in `validators`, null for an optional field. `Step::$template` replaces `_fields.html.twig` for one step (`_uploads.html.twig` for step 6; it needs a field `photos`).
- **Stored answers** (`contribution_submissions.answers`, JSONB by field code): text as string, checkbox as bool, profession as enum value, links as a list of strings, a venue as `{"text", "venue": id or null}`. `StepAnswers` converts to and from the form. An answer is never deleted: after a change of profession the old ones stay, `Step::missing()` ignores them and the panel names their profession.
- **Files** (`contribution_files`, bytes in `FileStore` under `app.contributions_root`). A step has at most one file field (`FieldType::Photos` or `AuthorPhoto`, found by `Step::fileField()`); it is no answer and never reaches the JSON. The step form gets the buttons `upload` and `remove`, and «Weiter» and «Zurück» store chosen files too. Because Enter presses a form's first submit button, such a step opens with a hidden «Weiter». `StoreFiles` checks the limits (30 photos, 12 GB in all) under the invitation's lock before it writes; the size and type of one file are rules of the form. A new author photo replaces the old one. Bytes are deleted by `RemoveStoredFiles`, dispatched with `DispatchAfterCurrentBusStamp`, so a rollback loses no file; its handler never throws. Serving: `invitation_file` for the holder, `admin_invitation_file` for staff, both through `FileResponder`; there is no other way to the bytes. HEIC is kept as sent and has no preview.
- **Script of the files.** `questionnaire-photos.js` sends the whole step form once per photo, never the file alone: a missing text field would be stored as empty. It reads the list from `[data-uploads]` and the refusal from `#<field id>_error` of the answer, so both stay in the markup of `_macros.html.twig`.
- **Saving.** `SaveStep` and `SubmitQuestionnaire` take `InvitationRepository::lock()` first (two taps would insert two rows) and then read `SubmissionRepository::ofLockedInvitation()`, which refreshes: both commands run in one request, so the submission is already managed and would hide what another request has sent. After `SubmitQuestionnaire` returned true: the two mails of `SubmissionMailer`, then the event in `finally`; a failed mail is logged and undoes nothing.
- **Routes below a link.** `invitation_fallback` (`/einladung/{token}/{rest}`, priority -1) catches every other address, so that no "No route found" line holds the token; `utf8: false` makes it match invalid UTF-8 too. Only dot segments sent as they are (`/.`, `/..`) still pass it; browsers resolve them first, accepted. A new route below `/einladung/{token}/` keeps priority 0 and gets a row in `PublicPagesStartNoSessionTest` and `PublicCacheHeadersTest`.
- **Topics of the guides** (`contribution_topics`, `/admin/themen`, `admin_topics*`, `ROLE_EDITOR`). `questions` is a JSONB list of strings in the order the person sees them; lists sort by `searches_per_month DESC, id`, because the 21 seeded rows share one `created_at`. A guide invitation always has a topic and is created only from the topic (`admin_topics_invite`). A topic with invitations cannot be deleted (`TopicHasInvitations`, and the foreign key restricts).
- **State of a topic.** `Topic::follow()` moves it only forward, through `FollowInvitationListener` on `InvitationStateChanged`; call it nowhere else. `setState()` is staff's choice, in any direction, and has its own form: a state field in the big form would write back an old state when the person has moved on meanwhile.
- **Questions form.** The buttons «nach oben», «nach unten» and «Entfernen» are submit buttons named `move` (`up-3`): they save the whole form without a script. The hidden first submit button has no name, so that Enter in a field saves and moves nothing; keep it first.
- **Demo data.** The tokens of `ContributionsStory` are public on purpose: `TOKEN` (start page), `STARTED_TOKEN` (step 5, photos on steps 1 and 6) and `SUBMITTED_TOKEN` (thank-you page), for `make lighthouse URL=/einladung/<TOKEN>`.
