# #80 guides — outcome (2026-12-13)

## Delivered
Editorial guides ("Ratgeber"). Staff write guides and author profiles in the back office (`/admin/ratgeber`, `/admin/ratgeber/autoren`): Markdown intro and body, an optional venue list stored as a pasted `/locations` filter, FAQ rows, an author with an optional photo, and a publication date (none = draft, future = scheduled). The public side has `/ratgeber` (all published guides, newest first), `/ratgeber/{slug}` (article, up to 12 matching venues with "Alle N passenden Locations ansehen", FAQ, author box), `/ratgeber/autor/{slug}` (author profile and their guides) and `/ueber-uns` (editable text block `ueber_uns.text` and the author cards). The pages carry `Article`, `FAQPage`, `ProfilePage`/`Person`, `AboutPage` and `BreadcrumbList` JSON-LD. They are in the sitemap and in `/llms.txt` ("## Ratgeber"), and the footer has one "Ratgeber" link. Demo data: author `toni` and guide `freie-trauung` (free ceremony venues).

## Interfaces
- Migration `Version20261213121632`: tables `authors`, `guides` (`guides.author_id` → `authors` `RESTRICT`; slug `autor` refused for guides).
- Cms commands `SaveGuide`, `SaveAuthor` (`id` null creates; `?string $loadedAt` = epoch seconds of `updated_at`) and `DeleteGuide(id, slug)`. All dispatch `PurgeListingsCache` after the commit. Exceptions `InvalidGuide`/`InvalidAuthor` (with `$field`), `GuideSlugTaken`, `AuthorSlugTaken`, `GuideStale`, `AuthorStale`, `GuideNotFound`, `AuthorNotFound`.
- `Cms\ValueObject\StoredCriteria::fromInput()`, `checked()`, `toQueryString()`: a pasted listing URL → the criteria JSONB array.
- `Search\ReadModel\ListingQuery::top(SearchCriteria, int $limit, string $locale): ListingPage`. `GuideQuery`, `AuthorQuery` and their views.
- Routes `guides`, `guide`, `guide_author`, `about` (public) and `admin_guides{,_new,_edit,_delete}`, `admin_authors{,_new,_edit}`.
- Seo `GuideMeta`, `ArticleJsonLd`, `PersonJsonLd`, `AboutPageJsonLd`; Twig `guide_seo()`, `guide_jsonld()`, `author_jsonld()`, `about_jsonld()`.
- `Search\Extension\GuideSitemapSource` (priority -30), `Search\Extension\AboutTextBlock`, `Cms\Extension\GuidesNavigationItem` (priority 175).
- `Media\MediaPaths::authorPhotoOriginal()`, `authorPhotoDirectory()`, `authorPhotoUrl()`.
- Details: `.claude/rules/module-{cms,search,seo,media}.md` § "Built in #80".

## How to use it
- New guide: Ratgeber → "Neuer Ratgeber". For the venue list, set the filters on `/locations` and paste the address into "Locations-Liste". The guide goes live on its publication date (Zurich time). "Auf der Website" in the editor header opens the live page.
- `/ueber-uns` text: Textbausteine → "Über uns". The default "seit wann" paragraph names no founding year, so staff should write it into the block.
- Another caller of the guide venue list or a landing-page editor can reuse `StoredCriteria` and `ListingQuery::top()`.

## Decisions
- D1/P1 two tables, lengths aligned with `SaveLandingPageHandler`, body ≤ 50000 — guides are long-form. Undo: change the constants/columns.
- D2 one-segment slugs, `autor` reserved, no slug history — a renamed guide 404s its old URL. Undo: add a redirect table.
- D3/P4 the filter is stored as parsed query (`StoredCriteria`, shape check only) and canonicalised by Search at read time — Cms may not use Search, and `SaveLandingPageHandler` is #76's. Undo: move the parser into the handler.
- D4/P3 at most 12 venues through the new `ListingQuery::top()` — `results()` loads 48 cards × 8 photos. Undo: `LIMIT` in `GuideController`.
- D6/P7 author photo uses the partner-logo pipeline. Replaced files stay on disk, for simplicity. Undo: unlink in `SaveAuthorHandler`.
- D7 `Organization` only in `SiteJsonLd`; the new builders point to `#organization`. Undo: none needed.
- D8 `/ueber-uns` is one content block plus author cards. Undo: more `About*Block` classes.
- D11/P6 admin edit routes by UUID (slugs are editable); no `DeleteAuthor`. Undo: add the command.
- D13 one footer link "Ratgeber" only (D-036). Undo: add "Über uns" in `_footer.html.twig`.
- P2 all four pages use `PublicCache::listing($now)` so that a scheduled guide appears at midnight. Undo: `PAGE_TTL` on index/about.
- P5 cards show `meta_description` as plain text (Search may not use `Seo\MarkdownText`).
- P8 no `stats_page` block on the new pages — out of this cycle's scope.

## Deviations
- Nav priority 175, not P9's 200 (500, 300, 250, 200, 150, 100 and 90 are already used in the sidebar). Undo: change `GuidesNavigationItem`.
- Author photo basename is stored as `basename` inside `authors.photo` JSONB, a fresh id per upload. Phase 1 had no column for it. URLs are built from `photo->>'basename'`. Undo: a column.
- `StoredCriteria::fromInput()` drops empty parameters (`q=`) instead of refusing them, because an empty filter means no filter.
- The guide form also refuses `autor` and an unreadable filter itself, so `toCommand()` never throws after `isValid()`.
- Unchanged detection compares the two commands, not `ChangedFields`, which sorts lists: a FAQ reorder counts as a change.
- "Today" is the date of the instant in Europe/Zurich (`GuideQuery::date()`).
- Author sitemap lastmod = the later of the author's and the newest published guide's `updated_at`, because the page lists the guides (the plan said the author's own).
- No venue section either when every stored value drops at read time, since `top()` would then list every venue.
- History labels read "einen Ratgeber gespeichert" to fit "{actor} hat {action}". `DeleteGuide` audit summary `{guide_id}`, because an empty summary breaks `chk_admin_audit_log_changes`.
- Extra beyond the plan: `GuideStatus` enum, `GuideFaqRowData`, read-model integration tests, delete in a modal, BreadcrumbList on index/author/about, `AuthorPhoto::largestUrl()`/`sourceFormats()`, two `seo` fallback keys for `GuideMeta`, the "Auf der Website" header button (reused key `editor.action.website`).

## Carried forward
- Guide import from «Toni Texte» (no row "fertig" yet; `/ratgeber/*` rows are reported as unknown URL by #75).
- Slug history / 301 for renamed guides.
- Author photos in `app:media:regenerate`.
- Orphaned files of replaced or removed author photos (P7).
- #76 may adopt `StoredCriteria` for landing pages.
- "Über uns" footer link (D-036).
- Guide statistics / `stats_page` block (P8).
- Package feature "Verlinkung aus Ratgebern" (guide links from venue profiles).
- `DeleteAuthor`.
- Draft preview for staff.
- The author screens do not highlight the "Ratgeber" sidebar item (routes `admin_authors*`).
- "User without `ROLE_EDITOR` → 403" cannot be tested: the only staff roles are admin and editor, so the tests check the anonymous redirect.
- The default "seit wann" paragraph of `/ueber-uns` names no founding year. Staff should fill it in through the text block.
- Review (c80-review), not scheduled: minor F-m1 changes log summary left empty; notes: admin status pill uses DB clock vs app clock, author page indexable before a live guide, `/ratgeber` and author lists unpaged, "last edit" line lost after slug change, Article JSON-LD without image.

## Verification
- `make cs-fix` clean; `make lint` exit 0; `make test` exit 0 (PHPUnit OK 7329 tests, 78204 assertions; Vitest 35 files); `make perf-check` exit 0 (24 tests; app.css 15.6 of 25.6 kB gzip).
- Tests added: GuideSchemaTest, Save/Delete handler tests, StoredCriteriaTest, GuideEditorTest, GuideReadModelsTest, GuideQueryTest, ListingQueryTest (`top`), Article/Person/AboutPage JSON-LD unit tests, GuidePagesTest (done-when flow through `/admin/ratgeber`), Sitemap/LlmsTxt/cache-header/no-session walkers.
- `make validate-html`: /ratgeber, /ratgeber/freie-trauung, /ratgeber/autor/toni, /ueber-uns, /admin/ratgeber/neu (admin) — no errors.
- `make lighthouse URL=/ratgeber/freie-trauung` (dev): performance 100, accessibility 100, best practices 100, SEO 69 (/zuerich gives 66 in the same dev run, so the dev setup costs those points).
- Headless Chrome on port 8004 at 390 and 1440 px: guide page next to /zuerich (same hero band, frame, cards), /ratgeber, /ratgeber/autor/toni, /ueber-uns; no sideways scroll at 390. Screenshots in the lane's `.rpi-tracking/notes/shots/`.
- Back-office create/edit was checked through GuideEditorTest and GuidePagesTest, not clicked through in a browser.
- Pending for a human: Google Rich Results test of a live guide URL (Article, FAQPage, ProfilePage) after deploy; a look on a real phone.
