# #81 curated-list — outcome (2026-12-13)

## Delivered
Staff can now keep a hand-picked, hand-ordered list of venues, each with its own Markdown text, at `/admin/die-schoensten` ("Die schönsten" in the CMS sidebar). The public page `/die-schoensten-hochzeitslocations` shows the published venues of that list in staff order, each as a lean landing card followed by its text, framed by an intro and an outro content block. Search engines see it (no `noindex`, ItemList JSON-LD, sitemap entry, llms.txt line) only once at least `%landing.min_venues%` (3) published venues are on the list. `/agb` is a third legal page beside `/impressum` and `/datenschutz`. Its text is the content block `legal.terms`, which shows a short placeholder until staff fill it in. The footer links to both new pages. `make seed` puts three demo entries on the list.

## Interfaces
- Table `curated_list_entries` (Cms; migration `Version20261213142037`): `id`, `venue_id` (unique, FK venues ON DELETE CASCADE), `position` (unique, > 0), `text` (non-blank, ≤ 2000), timestamps. Entity `Cms\Entity\CuratedListEntry`, `Cms\Repository\CuratedListEntryRepository` (`allInOrder()`).
- Commands on `command.bus` (audited, purge the listings HTTP cache): `AddCuratedListEntry`, `SaveCuratedListEntry`, `RemoveCuratedListEntry`, `ReorderCuratedList`. Exceptions: `CuratedListEntryNotFound`, `CuratedListEntryStale`, `CuratedListStale`, `VenueAlreadyCurated`, `CuratedVenueNotFound`; a text over 2000 characters raises the existing `ContentTooLong`.
- Back office: routes `admin_curated_list` (GET `/admin/die-schoensten`), `_add` (POST `/neu`), `_edit` (`/{id}`), `_up` / `_down` (POST `/{id}/nach-oben`, `/nach-unten`), `_remove` (POST `/{id}/entfernen`). Venue lookup `admin_api_cms_curated_venues` GET `/admin/api/cms/curated-venues?q=` (ROLE_EDITOR, published and unpublished venues). Nav item `Cms\Extension\CuratedListNavigationItem` (priority 125). Read models `Cms\ReadModel\{CuratedListAdminQuery, CuratedVenueLookupQuery}`.
- Public: route `curated_list` `/die-schoensten-hochzeitslocations` (`Search\Controller\CuratedListController`, public day cache), template `templates/search/curated.html.twig`, styles `assets/styles/search/_curated.scss`. Read model `Search\ReadModel\CuratedListQuery`: `entries(): list<CuratedEntry>` (published venues only, by position) and `isIndexable(): bool`.
- Content blocks: `die_schoensten.intro` (1500), `die_schoensten.outro` (8000) in Search; `legal.terms` (30000) in Shared (`Shared\Extension\TermsBlock`).
- `Search\Extension\CuratedListSitemapSource` (priority -20, only when indexable); `LlmsTxtController` passes `curated_indexable`.
- Route `agb` `/agb` (`Shared\Controller\LegalController::agb()`, template `templates/site/legal/agb.html.twig`), `PagesSitemap::LEGAL_ROUTES` += `agb`.
- Demo: `src/Story/CuratedListStory.php` (loaded by `AppStory` after `RegionsStory`).

## How to use it
- To ask "should search engines see the page?", call `CuratedListQuery::isIndexable()`. The page, the sitemap source and llms.txt already use it; any new reader should too.
- To write to the list, dispatch one of the four commands. Never write SQL to the table from another module; Search reads it by SQL only.
- To import Toni's texts for this page, fill the `die_schoensten.intro` / `die_schoensten.outro` blocks (e.g. through `app:cms:import-page-texts`).

## Decisions
- Nav priority 125 and icon `file-text`, because #80 took 175 (P1). To undo: change `CuratedListNavigationItem::priority()`.
- `Venues\Positions` is not reused, because its signatures are typed to other entities. The reorder handler copies its two-step renumber and moves only misplaced rows; when nothing moves, nothing is flushed or purged (P3).
- Removing an entry leaves a gap in the positions; the next move renumbers the whole list (P10).
- Reordering uses up/down buttons (one POST each), not drag and drop.
- `isIndexable()` runs its own count query, so one rule serves three readers (P4).
- The page has no breadcrumb, no pick bar, one photo per card and no FAQPage JSON-LD (P5, P6).
- The curated markup is `div.listing.landing.curated` around `ol.curated__list`, so the landing card styles apply.
- The `/agb` placeholder points to the Impressum for contact details and shows no e-mail address. The block sits in `div.legal__section`, because vnu warns about a heading-less `section`.
- The stale-reorder flash uses its own key, `curated.error.list_stale`. All back-office redirects are 303.
- The demo story adds the first three published venues by number, with generic "du" texts, and only when the table is empty.

## Deviations
- A blank text is refused only by the form's NotBlank and the DB check; there is no handler exception. The DB check `btrim(text) <> ''` trims spaces only, as the project's other tables do, while the handlers trim all whitespace first.
- The lookup returns `CuratedVenueOption` view objects; the controller maps them to `{value,label,detail}` (read-model rule).
- `TextBlockEditorTest` pins the block list, so its expected rows were extended (`die_schoensten.*` first, "AGB" after `home.text`). `LlmsTxtTest`'s link count went 22 → 23, and `PagesSitemapTest`'s fixed-page count 5 → 6.
- Refusal test: only Admin ⊇ Editor roles exist, so it checks that an anonymous visitor is sent to `/admin/login`.

## Carried forward
- Import Toni's `/die-schoensten-hochzeitslocations` row (title, meta, intro, outro, FAQ) into the `die_schoensten.*` blocks via `app:cms:import-page-texts`. It is not part of #81; the CTO decides which cycle does it.
- FAQPage JSON-LD for the page's FAQ: later SEO cycle, if Toni's text keeps a FAQ.
- Redirect of the old `/magazin/categories/locations` URL: domain-move work (`docs/scope.md`).
- Toni's AGB text: staff enter it in `/admin/textbausteine` ("AGB") when it arrives.
- `Search\LegacyTownLookupTest` fails when run alone (order-dependent). This was already so before #81 and is not scheduled.
- Minor review findings, not scheduled: `CuratedListQuery` counts published venues by status only, while cards also need a German row (not reachable today); two simultaneous adds give a 500 instead of a field error (unique constraint at the flush).

## Verification
- `make cs-fix` clean; `make lint` passes (cs-check, PHPStan level 8 + phpat, translations, admin-lint).
- `make test` (background): PHPUnit OK, 7341 tests, 79534 assertions; Vitest 36 files passed. `make perf-check`: OK, 24 tests.
- `make validate-html`: `/die-schoensten-hochzeitslocations`, `/agb` and `/admin/die-schoensten` (ADMIN=1) report no errors.
- `make lighthouse URL=/die-schoensten-hochzeitslocations`: performance, accessibility and best practices 100, SEO 69. The SEO score is only the dev `X-Robots-Tag: noindex` header (`/zuerich` scores 66 the same way).
- Fresh `make db-fresh && make seed`: the page shows 3 cards with their texts in order, ItemList JSON-LD, no noindex. A second seed still leaves 3 rows.
- Browser (Chrome, localhost:8001): the public page at 1440 px looks like the landing list. At phone width (headless Chrome at 390 px) it stacks exactly like `/zuerich`. `/agb` shows the placeholder, with the footer links (curated link in "Plattform", AGB after Datenschutz). `/admin/die-schoensten`: moved entry 3 up, added a venue through the lookup with Markdown text, edited it, removed it through the confirm modal (each with its flash); the public page followed the new order.
- Pending for a human: a look on a real phone (headless Chrome cuts the right edge on every page, `/zuerich` included).
