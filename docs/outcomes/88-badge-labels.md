# #88 badge-labels — outcome (2026-12-31)

## Delivered

Venue cards (listing, landing pages, "Ähnliche Locations") show «Profi-Empfehlung» for a venue with a published Erfahrungsbericht, on one line at 390 px (R-54). The profile keeps «Von Profis empfohlen» with its rosette. The award `empfehlung` is shown as «Experten-Tipp» on the profile, in the back office and in the CRM (R-55). R-53 (several regions at once) already held; it was checked and nothing was built.

R-53, run on the lane's stack:

| Statement | Result | Test that pins it |
|---|---|---|
| Several `region[]` list the union | zuerich 6, zuerichsee 8, luzern 3; together 13, equal to the union | `ListingControllerTest::test_several_regions_list_the_union_with_a_chip_and_a_ticked_box_each`, `ListingQueryTest::test_several_regions_match_the_venues_in_any_of_them_once` |
| A single `region=` works | 6 venues, one ticked box, one chip | `ListingControllerTest::test_region_and_capacity_min_show_a_chip_each_and_travel_through_the_dialog`, `SearchCriteriaTest::test_one_region_is_a_string_and_several_are_a_sorted_list` |
| At most 20 count (the first 20 in sorted order) | 19 unknown slugs + zuerich: 6 venues; 20 unknown that sort before it + zuerich: 0 | `SearchCriteriaTest::test_at_most_twenty_regions_are_kept_and_malformed_ones_do_not_count` |
| Checkboxes, one chip each | 3 ticked boxes, 3 chips, each link drops its own region | the first test; `ListingControllerTest::test_the_popular_regions_and_lakes_are_checkboxes_of_existing_regions` |

## Interfaces

- New translation key `badge.expert_recommended_short` (domain `venues`): «Profi-Empfehlung».
- Changed value `award.empfehlung`: «Experten-Tipp». `Award::Empfehlung`, the stored value `empfehlung` and the content format are unchanged.
- `.card__badges .badge` in `assets/styles/search/_card.scss`: side padding 8 px instead of 12 px.
- No route, service, table or migration.

## How to use it

- A new kind of card uses `badge.expert_recommended_short`; only the profile (`templates/venues/detail/_title.html.twig`) uses `badge.expert_recommended`.
- Print an award's name with `Award::trans`, never as a literal.

## Decisions

- Narrower side padding on card badges, «Premium» included: with 12 px the text needs 123 px and a card at 390 px has 121. Undo: one line in `_card.scss`.
- 390 px is the requirement, so two lines stay the fallback below 378 px (375 px lacks 1.5 px). A padding off the spacing scale would close that and was not taken.
- A new key instead of a new text for the shared one, because the profile keeps its text.
- The runbook in `docs/operations.md` for #65 still says "Empfehlung": it describes a past migration.

## Deviations

None.

## Carried forward

- `docs/product.md` may name the new labels: product owner, not scheduled.

## Verification

- `make cs-fix`, `make lint`, `make admin-test`: green.
- PHPUnit, the 7 touched classes: 141 tests, 1759 assertions, green. The full suite and the byte budgets run in the CI of the pull request.
- Badge width in headless Chrome with the built CSS, the badge put on every card of `/locations` (48) and `/zentralschweiz` (16): at 390 px none wraps (badge 115 px, room 121 px); at 375 and 360 px two lines, as decided.
- `make validate-html`: no errors on `/locations`, `/admin/locations`, `/admin/locations/15`.
- `make lighthouse URL=/locations`: performance 96, accessibility 100, best practices 100, SEO 69. The only failed SEO audit is `is-crawlable`, on the dev stack.
- Seen in headless Chrome at 390 and 1440 px (the browser extension was not connected): `/locations`, the profiles of Landgut Erlenhof and Gasthof Kirschgarten.
- Back-office list and record of no. 15, seen by the review in headless Chrome at 1440 px: «Experten-Tipp» in both. At 390 px the first screen of the captured pages holds only the menu, so the pill was not looked at there.
- Review: `make lint`, the 7 classes (141 tests), Vitest (536 tests), the badge widths and the R-53 table run again with the same results.
