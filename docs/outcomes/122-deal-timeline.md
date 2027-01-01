# #122 deal-timeline — outcome (2027-01-01)

## Delivered

The timeline of a Location and of a deal has one filter select («Alle Aktivitäten» first) in place of the nine tabs; it sends the same `type` to the same address. The quick-action icons, which repeated the composer's tabs, are gone. After a saved call, meeting or logged e-mail on a deal the composer asks «Nächster Schritt?»: «Morgen», «In 3 Tagen», «Nächste Woche» or an own date creates the task «Bei <Location> nachfassen» for the viewer, «Überspringen» writes nothing. The CRM's empty states and dialogs have warmer texts, and a Location has a «Status», no longer a «Phase».

## Interfaces

- `TimelineProps::of(…, ?string $location = null)`: the Location's name on a deal. Prop `nextStep`: `{types, title}`, or null on a company.
- `admin-ui/src/crm/TimelineNextStep.vue` (props `labels`, `saving`; emits `choose` with a day, `skip`); `addDays(day, count)` in `entries.js`.
- `sessionStorage` key `crm-next-step`: the id of the deal whose question comes after the reload.
- New catalogue keys: `timeline.next_step.*` (9), `list.filter.status`, `list.filter.all_statuses`, `list.chip.status`. Deleted: `record.stage_label`.
- Deleted: `admin/crm/_quick_actions.html.twig`, the block `record_quick_actions`, its styles, the island's `[data-composer-tab]` listener.
- No route, command, migration or statement is new.

## How to use it

- Another type that should ask: add it to `ActivityType::CONTACTS` (it then also moves a new deal to «Kontaktiert»).
- Another text of the question: `timeline.next_step.*` in `crm+intl-icu.de.yaml`, mapped in `TimelineProps::LABELS`.

## Decisions

- The filter sits below the composer, above the list it filters. Undo: move the `<div>` in `TimelineIsland.vue`.
- «Nächste Woche» is 7 days; no weekend rule.
- The question comes in every phase of a deal, not only in a new one.
- When the contact changes the phase, the page reloads first and the question comes after it, so the new phase is on screen.
- «Überspringen» stands beside the days and nothing at the bottom right: the second press of a double click on the save button would hit it.
- Small edits outside the timeline's files (D-080): one argument in `DealRecordController`, one comment each in `TimelineActivityType` and `TimelineTypesPinTest`, `CompanyFilterType`, `company/index.html.twig`, `company/deals.html.twig`.
- The board's dialog «Deal verloren?» changed in the catalogue only.

## Deviations

- The question is kept for after the reload only if the type asks (the plan set it at every changed phase; today the two are the same).
- None from the settled decisions. The page checks ran in headless Chromium on this machine.

## Carried forward

- `DealBoardIsland.test.js` keeps its old fixture texts for the lost dialog (the file is #120's). Not scheduled.
- At 1280 × 900 px the row with the own date is just below the fold after the reload, because the browser scrolls only to the focused question. Not scheduled.
- For `docs/product.md`: one filter, «Nächster Schritt?», «Status» for a Location.

## Verification

- `make cs-fix`, `cs-check`, `phpstan`, `lint-translations`, `admin-lint` and `admin-test` (Vitest): green on the final tree.
- `make test-parallel` with the eleven touched classes: 218 tests, green. The rest of the suite and `make perf-check` did not run locally; the CI of the pull request decides.
- Headless Chromium as Mitarbeiter, a deal and a Location at 390, 1280 and 1440 px: one select (161 px wide), no quick action, no sideways scroll, no console error. Every filter answers 200 and shows its entries.
- A call on a deal in «Neu»: after the reload «Kontaktiert» and the question with the focus; «Morgen» put the task on the card with tomorrow's date; skipping sent nothing and put the focus into the text field; own date by keyboard; Enter in the date field sent nothing; a double click on save logged one call. No sum in the timeline.
- New texts seen on both record pages, both «löschen?» dialogs and both empty lists; the Location list says «Status», the deal list «Phase». The task page's texts were checked by test only («Meine») and in the catalogue.
- Lighthouse on the deal page: Accessibility 100. Nu Html Checker on the deal and the Location page: no errors.
- Pending for a human: a real phone (the native select and the date field).

## Old and new texts

| Key | Old | New |
|---|---|---|
| `timeline.filters` | Aktivitätstypen | Aktivitäten filtern |
| `timeline.all` | Aktivitäten | Alle Aktivitäten |
| `timeline.empty` | Noch keine Aktivitäten. | Hier ist noch nichts passiert. Halte oben den ersten Kontakt oder eine Notiz fest. |
| `timeline.empty_filtered` | Keine Einträge dieser Art. | Davon gibt es hier noch nichts. |
| `timeline.entry.delete_text` | Der Eintrag wird endgültig gelöscht. | Der Eintrag ist danach endgültig weg. |
| `timeline.email.no_address` | Keine E-Mail-Adresse hinterlegt. Die E-Mail lässt sich nur erfassen. | Hier fehlt noch eine E-Mail-Adresse. Du kannst die E-Mail trotzdem festhalten. |
| `timeline.system.deal_stage_changed` | {actor} hat den Deal «{deal}» auf {stage} verschoben | {actor} hat den Deal «{deal}» auf «{stage}» gesetzt |
| `timeline.system.deal_stage_changed_anonymous` | Deal «{deal}» auf {stage} verschoben | Der Deal «{deal}» steht jetzt auf «{stage}» |
| `deal.board.lost.title` | Deal verloren | Deal verloren? |
| `deal.board.lost.text` | {deal} wandert nach Verloren. Warum? | Schade um «{deal}». Woran lag es? |
| `deal.board.lost.confirm` | Verschieben | Als verloren speichern |
| `deal.record.delete.title` | Deal löschen | Deal löschen? |
| `deal.record.delete.text` | «{name}» wird gelöscht, samt Aufgaben und Aktivitäten, die nur auf diesem Deal stehen. Der Verlauf der Location behält die Phasenwechsel. | «{name}» ist danach endgültig weg, mit allen Aufgaben und Aktivitäten, die nur hier stehen. Die Phasenwechsel bleiben bei der Location sichtbar. |
| `deal.record.contacts.empty` | Noch keine Kontakte bei dieser Location. | Bei dieser Location ist noch kein Kontakt erfasst. |
| `deal.record.venue.empty` | Kein Eintrag gewählt. | Dieser Deal hat noch keinen Eintrag. |
| `deal.card.empty` | Noch keine Deals. | Hier gibt es noch keinen Deal. |
| `task.card.empty` | Keine offenen Aufgaben. | Alles erledigt, hier ist nichts offen. |
| `record.venues.empty` | Noch kein Eintrag zugeordnet. | Diese Location hat noch keinen Eintrag. |
| `record.contacts.empty` | Noch keine Kontakte. | Hier ist noch kein Kontakt erfasst. |
| `record.delete.title` | Location löschen | Location löschen? |
| `record.delete.text` | «{name}» wird gelöscht, samt ihren Kontakten. Ihr Eintrag wird frei, ihre Aufgaben werden entfernt. | «{name}» ist danach endgültig weg, mit allen Kontakten und Aufgaben. Der Eintrag bleibt und wird wieder frei. |
| `list.deals.empty.title` | Keine Deals | Keine Deals gefunden |
| `list.deals.empty.text` | Kein Deal passt zu diesen Filtern. | Versuch es mit weniger Filtern. |
| `list.companies.empty.title` | Keine Locations | Keine Locations gefunden |
| `list.companies.empty.text` | Keine Location passt zu diesen Filtern. | Versuch es mit weniger Filtern. |
| `task.list.empty.meine.title` | Keine offenen Aufgaben | Alles erledigt |
| `task.list.empty.meine.text` | Was dir zugewiesen wird, erscheint hier. | Neue Aufgaben für dich erscheinen hier. |
| `task.list.empty.heute.text` | Offene Aufgaben mit dem heutigen Datum erscheinen hier. | Was heute ansteht, erscheint hier. |
| `task.list.empty.ueberfaellig.text` | Offene Aufgaben mit einem vergangenen Datum erscheinen hier. | Gut so. Was liegen bleibt, erscheint hier. |
| `task.list.empty.alle.text` | Erfasse hier oder auf einer Location oder einem Deal die erste Aufgabe. | Leg die erste hier an, oder direkt bei einer Location oder einem Deal. |
| `company.property.stage` | Phase | Status |
| `list.companies.column.stage` | Phase | Status |
| `api.stage_derived` | Die Phase dieser Location ergibt sich aus ihren gewonnenen Deals. | Der Status dieser Location ergibt sich aus ihren gewonnenen Deals. |
