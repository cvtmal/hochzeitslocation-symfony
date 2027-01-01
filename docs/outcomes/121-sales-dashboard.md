# #121 sales-dashboard — outcome (2027-01-01)

## Delivered
Three cards on `/admin`, between «Neue Anfragen» and «Zugriffsanfragen», show each back-office user their own sales day. «Heute an deinen Deals»: open tasks on deals, due today or overdue. «Deals ohne nächsten Schritt»: open deals on which nobody has an open task. «Meine Deals»: the five open deals longest in their phase, with the days, and in the card's head the number won this month. Each row links to its deal. No card shows an amount, for any role.

## Interfaces
- `App\Crm\ReadModel\SalesDayQuery`, one statement per method: `dueTasks(viewerId, limit): DealTaskPreview`, `withoutOpenTask(viewerId, limit): OpenDealPreview`, `ownDeals(viewerId, limit): MyDeals`.
- View objects in the same folder: `DealTaskRow`, `DealTaskPreview`, `OpenDealRow`, `OpenDealPreview`, `MyDeals`.
- Widgets in `App\Crm\Extension`: `DealTasksWidget` (490), `DealsWithoutStepWidget` (480), `MyDealsWidget` (470), all `ROLE_EDITOR`, five rows at most.
- Templates `templates/admin/crm/widgets/_deal_tasks.html.twig` and `_open_deals.html.twig`; texts under `deal.widget` in the `crm` catalogue.
- No route, table, index, CSS, JavaScript, command or setting is new.

## How to use it
- A further list of open deals on the dashboard: return `list<OpenDealRow>` and use `_open_deals.html.twig` with `rows`, `head`, `intro` and `empty`.
- The days in a phase, counted on Zurich's calendar, are an SQL expression in `SalesDayQuery::ownDeals()`.

## Decisions
- «Ohne nächsten Schritt» counts anyone's open task on the deal, not only the viewer's. A task on the Location does not count. Undo: one condition in the SQL.
- The won count stands in the head of «Meine Deals», because the cycle allows three statements. Undo: a fourth widget and a raised pin.
- A due task shows whatever the deal's phase, won and lost deals included. Undo: one join.
- A deal without a «Zuständig» is in nobody's cards.
- Two widgets share one row class and one template; only «Meine Deals» shows the days (S42).
- The seed gives the dev Mitarbeiter two deals, and the dev admin and the dev Mitarbeiter one due deal task each, so that both see filled cards.

## Deviations
- The seed creates the two tasks inside the loop over the deals (`CrmStory::DEAL_TASKS`), not after it: PHPStan could not prove the array offsets.
- `module-crm.md` points to the query ceilings of #27, where they stand; the plan said #28.

## Carried forward
- #128 can take the expression for the days in the phase from `SalesDayQuery::ownDeals()`.
- Known: an overdue deal task of the viewer stands in three cards («Heute an deinen Deals», «Meine Aufgaben», «Überfällig»).
- Known and allowed: «Verlängerungen» shows single contract values to a Mitarbeiter; it is unchanged.
- An existing dev database has no such demo rows: `make db-fresh && make seed`.

## Verification
- The dashboard's statement pin went from 14 to 17 in test terms, from 15 to 18 in production, by the three new statements only.
- `cs-check`, `phpstan`, `lint-translations`, `admin-lint`: green. `SalesDayQueryTest`, `SalesWidgetsTest`, `DashboardTest`, `TaskWidgetsTest`, `RenewalsWidgetTest`: 31 tests green. `FinancePageTest`, which loads the seed story: 4 green.
- Headless Chromium, because the Chrome extension did not answer: `/admin` as admin and as Mitarbeiter at 390, 1280 and 1440 px. Order right, no sideways scroll, no head over a title, no script error, no CHF in the three cards; the first row's link opens its deal. The figures match the seed.
- `make validate-html URL=/admin ADMIN=1`: no errors. Lighthouse `/admin`: Accessibility 100.
- The pages were seen on a seed made just before the two tasks moved into the loop; the final version of the story ran only in `FinancePageTest`.
- Left to the pull request's CI: the rest of the suite, with `CrmTranslationKeysTest`, `NewInquiriesWidgetTest`, `StatsControllerTest`, `AccessRequestsNavigationTest`, `SubmissionReviewTest`, `ExtensionPointsTest`, `AdminAssetBudgetTest` and Vitest.
- Pending for a human: a real phone.
