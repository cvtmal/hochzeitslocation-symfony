# #115 deal-phases — outcome (2027-01-01)

## Delivered

The pipeline has five phases: «Neu», «Kontaktiert», «Angebot gesendet», «Gewonnen», «Verloren». Deals in «Verhandlung» move to «Angebot gesendet». A deal knows since when it is in its phase. Staff can move it by hand from any phase to any other. The first logged call, meeting or e-mail moves a new deal to «Kontaktiert», and the deal page then reloads by itself; a note moves nothing.

## Interfaces

- Migration `Version20270101124750`: prints `#115 pre: <phase> = <n>`, stops on a phase it does not know, moves the deals, deletes `negotiation`, sets the positions 1 to 5, adds and fills `crm_deals.stage_entered_at` (`timestamptz`, not null, default now). It has a `down()`. Runbook: `docs/operations.md` § Deal phases (#115).
- `App\Crm\DealStageMove::move(Deal $deal, DealStage $target, ?LostReason $reason, string $actingUserId, \DateTimeImmutable $at): void`.
- `Deal::stageEnteredAt()`; set in the constructor (= `createdAt`) and in `moveTo()`.
- `DealStage::CONTACTED`; `ActivityType::CONTACTS` (`call`, `meeting`, `email_logged`).
- `POST` of a new timeline entry answers 201 `{"entry": …, "stageChanged": bool}` (`TimelineApi::logged()`); always false on a Location. The answers to an edit and to a sent mail are unchanged.
- The payload of `deal_stage_changed` has `lost_reason` when the deal is lost; otherwise the key is absent. No screen shows it.
- `TimelineProps::FORMER_DEAL_STAGES` (`negotiation`): labels for old entries only.

Texts, old → new. No text on a screen assumed a call; the only one that did was a demo task.

| Where | Old | New |
|---|---|---|
| Phase `offer` (`crm`: `deal.stage.offer`) | Angebot | Angebot gesendet |
| Title of the demo task (`TaskFactory`) | Rückruf | Antwort abwarten |
| Sample column in the styleguide (`admin`) | Verhandlung | Angebot gesendet |

The entry type «Anruf» and the field «Telefon» stay, because they name a thing.

## How to use it

- **A move by the system (#119 sent offer, #120 `WinDeal`):** call `DealStageMove::move()` in `src/Crm/DealStageMove.php`; never `Deal::moveTo()` alone, which writes no timeline entry. The caller locks the company, then the deal, checks that the move is allowed (S36: only forward, never from won or lost), and flushes or leaves that to the bus's `doctrine_transaction`. It does not run `CompanyStageSync`: a caller that reaches or leaves `won` does, as `MoveDealStageHandler` shows. `LogActivityHandler::dealLinks()` is the short example.
- **The actor is required today.** #124 (a confirmation without a logged-in user) has to make `$actingUserId` nullable.
- **Since when a deal is in its phase (#121, #128):** read `crm_deals.stage_entered_at`; no need to search the timeline.
- **What counts as a contact (#122):** `ActivityType::CONTACTS`.
- **The reason in an old entry (#116):** payload key `lost_reason`, only in entries written since this cycle.

## Decisions

- D1 One shared service for a move, not a command inside a command. Undo: move its body back into the two handlers.
- D2 The answer says `stageChanged`, and the island reloads the whole page. Undo: `TimelineApi::logged()` and the `if` in `TimelineComposer.vue`.
- D3 «Verhandlung» stays readable in old entries and is offered nowhere.
- D4 Moved deals keep the day they entered «Verhandlung» as `stage_entered_at`, and get no timeline entry.
- D5 `down()` restores the row, not which deals stood in it; the runbook has the query to note them first.
- D6 `probability` stays; no requirement removes it.
- D7 The system's move carries the time of saving, not the date typed for the contact.

## Deviations

- `DealBoardTest::test_a_mitarbeiter_gets_counts_and_single_amounts_but_no_sum` was not in the plan's list and needed the new number of columns.
- The Chrome extension could not reach the lane (connection refused, while `curl` on this computer got 200), so a script in headless Chromium checked the pages.
- The stack stays up for the review, as the CTO asked; the plan said `make down`.
- After the merge of #116 `DealBoardTest::test_no_screen_offers_the_former_phase` looks for the buttons of the phase bar instead of the options of the phase select.

## Carried forward

- #122: the sentence «… auf Angebot gesendet verschoben» is correct but stiff.
- #128: at 1280 px three of the five columns are in full view; the board scrolls sideways inside its own area, as before.

## Verification

- `make lint`, `make admin-test` (554 tests): green.
- `DealPhasesMigrationTest`, `SchemaInSyncTest`, `DealCommandsTest`, `ActivityCommandsTest`, `TimelineApiTest`, `DealBoardTest`: 141 tests, one failure (the one under Deviations); fixed, then `DealBoardTest` alone: green.
- **Not run locally, the CI decides:** `DealStageApiTest`, `VenueCrmPanelTest`, `CompanyRecordTest`, `DealRecordTest`, `ApplyDealPackageTest`, `CompanyStageSyncTest`, `CreateRenewalTaskTest`, `CrmSchemaMigrationTest`, `DealBoardQueryTest`, `DealFiguresQueryTest`, `DealPackageOfferTest`, `CrmTranslationKeysTest`, `FinancePageTest`, `VenuePackagesMigrationTest`, and the rest of the suite.
- `make db-fresh && make seed`: 14 deals, none in `negotiation`, 12 invoices.
- Board, list and deal page at 390, 1280 and 1440 px, as admin and as Mitarbeiter: five phases, «Angebot gesendet» on one line, no «Verhandlung», no sideways scroll of the page, no script error; the Mitarbeiter's board shows no sum.
- On a new deal as admin: a note left «Neu» with no reload; a call reloaded the page once and showed «Kontaktiert» with both entries.
- `make lighthouse` on a deal page: accessibility 100, best practices 100, performance 83 (dev server), SEO 54 (`noindex`).
- Pending: production's counts per phase, which the CTO reads in the deploy's `#115 pre:` lines.
- Review: no finding. The migration ran down and up with the real runner on the seeded database, with two deals in `negotiation`: an unknown phase stopped it and nothing changed; without it every deal, activity and task was kept and `offer` grew by the two. After the merge of #116: `make lint`, `DealRecordTest`, `DealCommandsTest` and `DealBoardTest` (87 tests) green.
