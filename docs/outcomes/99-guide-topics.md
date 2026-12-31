# #99 guide-topics — outcome (2026-12-31)

## Delivered

The back office has an area «Themen» (`/admin/themen`) with the 21 topics of the guides from the issue, the most searched first. Staff create, edit and delete topics, and add, reorder and remove their questions. «Einladung erstellen» on a topic invites a person to write that guide. The topic's state follows its invitations, only forward, and staff can set it by hand in any direction. The list and the screen of an invitation name the topic.

## Interfaces

- Routes: `admin_topics`, `admin_topics_new`, `admin_topics_edit` (`/admin/themen/{id}`), `admin_topics_invite` (`…/einladung`), `admin_topics_state` (`…/status`), `admin_topics_delete` (`…/loeschen`); all `ROLE_EDITOR`.
- Table `contribution_topics`: `topic`, `search_term`, `searches_per_month`, `wanted_profession`, `working_title`, `questions` (JSONB list of strings), `state`. Column `contribution_invitations.topic_id` (indexed, `ON DELETE RESTRICT`). Migration `Version20261231203520` also inserts the 21 topics, so production gets them with the deploy.
- `Entity\Topic`: `edit()`, `setState()`, `follow(InvitationState, $at)`. `ValueObject\TopicState`: `open`, `requested`, `in_progress`, `submitted`, `published`, with `isAfter()`.
- Commands `CreateTopic`, `EditTopic`, `SetTopicState`, `DeleteTopic`, `FollowInvitation`; `CreateInvitation` has `topicId`.
- `EventListener\FollowInvitationListener` on `InvitationStateChanged`: `Open` → requested, `Started` → in progress, `Submitted` → submitted; `Opened` changes nothing.
- Read models `TopicQuery::all()` and `find()` returning `TopicRow`; `InvitationRow::$topic`, `InvitationDetail::$topicId` and `$topic`.
- Templates `admin/contributions/topic/{index,edit,_state}.html.twig`; texts `topic.*` in `contributions`, `contributions.topic.*` in `validators`.
- `TopicFactory`; `ContributionsStory` has a guide invitation, «Gina Muster» for «Brautstrauss».

## How to use it

- The guide questionnaire (#103): add the topic to `InvitationQuery::byToken()` and read the questions through `TopicQuery::find()`. Publish `InvitationStateChanged` as the expert report does; the topic then follows by itself.
- Publishing a guide (#108): dispatch `SetTopicState($topicId, TopicState::Published)`.

## Decisions

- Questions are a JSONB list, not a table: they are always read and saved together. Undo: a table and a migration of the list.
- Moving a question is a submit button that saves the whole form, so nothing typed is lost and no script is needed. Undo: a sortable list in `admin-ui`.
- The state has its own form, so that saving a text never writes back an old state.
- A topic with invitations cannot be deleted; the message says to delete the invitations first. Undo: `DeleteTopicHandler` and the foreign key.
- At most 20 questions of 200 characters; the seed has at most 8 of 78. Undo: the constants of `TopicData`.
- A guide invitation is created only from its topic. The form of `/admin/einladungen/neu` stays for the Location-Empfehlung.

## Deviations

- `TopicData::filledQuestions()` instead of the plan's `questions()`: the form would have read that method and lost the free rows.
- `Topic` has a getter for each field: PHPStan refuses properties that are only written.
- «Themen» is an entry of its own in the menu, directly below «Hochzeitstipps» (the menu has no levels); the topic list is not linked from the page «Hochzeitstipps» itself.
- The browser extension was not connected, so the pages were checked in a headless Chrome driven by a script.

## Carried forward

- #103: a guide link has no questionnaire yet. Send no guide invitation before #103 is live.
- #108: sets `published`; until then only staff set it by hand.

## Verification

- `make lint`: green (its four parts, each on its own).
- phpunit, the touched classes and all of `Contributions`: green, 281 tests. The full suite runs in the CI of the pull request.
- Migration up, down and up again: green. The seeded rows equal the issue's list: 21 topics, 158 questions.
- Headless Chrome at 390 and 1440 px: list, new, edit, invite, list and screen of the invitation. No sideways scroll and no script error. Create, add, move with an unsaved text, remove, Enter in a field, state forward and back, invite without a name, refused and accepted deletion: all as planned at both widths.
- Review: «Speichern» pressed 14 times in headless Chrome at both widths, the first time after the dev cache was deleted: each press saved. One early run of the implementation had seen no page within 8 seconds; the first page after an emptied dev cache takes about 35 seconds, which is the likely reason.
- `make validate-html` on six pages (the list and the screen of an invitation included): no errors.
- `make lighthouse`: accessibility 100 and best practices 100 on the list and the edit screen; performance 84 and 98 on the dev server; SEO 54 because the back office is `noindex`.
- Pending for a human: nothing that blocks; a look on a real phone.
