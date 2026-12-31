# #103 questionnaire-guide — outcome (2026-12-31)

## Delivered

A guide invitation opens a questionnaire of four steps: Über dich, Dein Beitrag, Bilder und Videos, Rechte und Absenden. Step 2 shows the topic and its working title and offers two ways to write, «Entlang der Fragen» (one field per question of the topic) and «Frei schreiben» (one large field with the questions as prompts). A switch keeps both texts. A title proposal, five tips and five questions of couples are optional. Sending it sets the invitation and its topic to `submitted`, and sends the two mails with texts for a guide. The page «folgt in Kürze» is gone.

## Interfaces

- `Contributions\Questionnaire\GuideQuestionnaire`; trait `BuildsFields` (`step()`, `field()`, `text()`) shared with `ExpertReportQuestionnaire`; `Questionnaires::for()` never returns null.
- `ValueObject\WritingMode` (`questions`, `free`) and `FieldType::WritingMode`.
- `UsableInvitation`: new `topic`, `workingTitle`, `questions`, filled by `InvitationQuery::byToken()`.
- Template `contributions/questionnaire/_guide_post.html.twig`; styles `.questionnaire__topic`, `__writing`, `__way`, `__prompts`. Deleted: `contributions/invitation.html.twig`.
- Texts `questionnaire.guide.*`, `writing_mode.*`, `submission.mail.*` per kind, `contributions.questionnaire.persons_agree` (validators).
- `ContributionsStory::GUIDE_TOKEN`: «Hanna Beispiel», at step 2. No route, table, package, script or setting is new.

## How to use it

For #108, the stored answers (`contribution_submissions.answers`) by code:

| Code | Content | Limit in the form |
|---|---|---|
| `questions` | list of strings, the copy of the topic's questions | none |
| `question_1` … `question_n` | answer to `questions[i-1]` | 10,000 |
| `writing` | `questions` or `free` | |
| `free_text` | the own text | 10,000 |
| `title_proposal`, `tip_1..5` | text | 200 |
| `couple_question_1..5` / `couple_answer_1..5` | pairs | 200 / 10,000 |

- `SaveGuideHandler` takes less: 120 characters of title and H1, 5,000 of an FAQ answer. #108 shortens or refuses.
- Both texts can be filled; `writing` says which one the person chose last. A topic without questions stores no `questions` and no `writing`. Read a missing `writing` as «Entlang der Fragen» only when `free_text` is empty.

## Decisions

1. The switch is a pair of radio tiles, and CSS hides the other way. Every save holds both texts, so nothing is lost without JavaScript. Undo: two submit buttons that save, in `_guide_post.html.twig`.
2. The questions are copied with the first save of step 1, so no GET writes. Undo: write them in `QuestionnaireController` when step 2 opens.
3. «Entlang der Fragen» is preselected. Undo: `prefill()`.
4. Five tips are five one-line fields. The five pairs are folded away, and open when one is filled. Undo: the template and `GuideQuestionnaire::EXTRAS`.
5. `Questionnaires::for()` throws instead of returning null, and the placeholder page is deleted. Undo: git history.
6. 600 to 900 words is a help text; nothing counts or refuses. Undo: a rule on `free_text`.
7. The prompts stand above the text on a phone and left of it from `md` on. Undo: `.questionnaire__way--free`.
8. Hanna is a demo invitation of her own. The demo topic stays «Angefragt» until she sends, because the story sets states without events.

## Deviations

- From the cycle section: the switch is no pair of links that save first (decision 1), and the copy is made one step earlier (decision 2). Both keep what the section asks for.
- `InvitationPageController` lost its unused `Questionnaires` argument. `SubmitQuestionnaireHandler` looks the questionnaire up after the check for a missing submission.

## Carried forward

- #105 (video upload): if `_uploads.html.twig` reads a new field, step 3 of `GuideQuestionnaire` needs it too, with its texts under `questionnaire.guide.field.*`.
- #108: take-over as a draft, see the limits above.

## Verification

- `make lint`: passes (its four parts, side by side).
- `make test-parallel ARGS="--filter Contributions"`: 249 tests pass. `AssetBudgetTest`: 18 tests pass, the CSS budget included. The full suite is left to the CI of the pull request (L-11).
- Pages at 390 and 1440 px, in headless Chromium because the Chrome extension did not answer: start page, steps 1 to 4, thank-you page, and steps 1, 2 and 5 of an expert report. No horizontal scroll. The switch works with the arrow keys and shows one way at a time. The error state of step 4, both mails, the staff panel and both states were checked too.
- `make validate-html`: no errors on step 2 of both kinds. `make lighthouse`: accessibility 100 on both. Performance of the guide's step 2 was 81 and 93, of the expert's 99; layout shift and blocking time are 0. The machine was busy, and the figures are from the dev server.
- Pending for a human: the pages on a real phone.
