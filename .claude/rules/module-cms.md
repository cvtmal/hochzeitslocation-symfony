---
paths:
  - "src/Cms/**"
  - "templates/admin/cms/**"
  - "assets/styles/cms/**"
  - "admin-ui/src/cms/**"
  - "admin-ui/tests/cms/**"
  - "admin-ui/src/islands/PhotoManagerIsland.vue"
  - "admin-ui/src/islands/RoomEditorIsland.vue"
  - "translations/cms*"
  - "tests/Support/Cms/**"
  - "tests/{Unit,Integration,Application}/Cms/**"
---

### Cms

History and details: `docs/reference/module-history/cms.md` (grep it, do not read it whole).

Back-office screens for venues, photos, rooms, documents, text blocks, landing pages, regions, guides and their images, Erfahrungsberichte, authors, the curated list and statistics. Venue writes live in `### Venues` (Cms dispatches `Venues` commands), regions in `### Geo`, figures in `### Stats`, the public pages in `### Search`. Portal reuses the venue cards, forms, photo island and upload code on `/konto` (`### Portal`), so check both editors after a change there.

#### Wording and strings

- Staff screens say **Eintrag/Einträge** for a venue, because the CRM's company is the "Location" (#54). Class, route and key names stay. `cms` keys that `/konto` shows too keep "Location": grep `templates/portal` before you reword one.
- Address the reader as "du" (`.claude/rules/i18n.md`); the workbook's "eure" becomes "deine". `package_notice.*` lines use no form of address.
- Flashes go through `Cms\ValueObject\CmsFlash`. Every audited command needs a Verlauf label `history.command.<Command>` in `cms`. Labels of retired commands (`RateVenue`, `AddVenueReview`, `ChangeVenueTier`, `AnswerVenueFaq` …) stay for old audit rows (`CmsTranslationKeysTest`).
- The ICU formatter throws on invalid UTF-8 in any message parameter, so a crafted value turns a 422 into a 500. A rule that passes `{{ value }}` takes `normalizer: 'mb_scrub'`, a field `invalid_message_parameters: ['{{ value }}' => '']`, and every upload is validated as `Form\SafeClientName::of($file)`.
- Back-office text fields get `CleanText` by themselves; hidden fields do not and need a rule of their own, and a JSON body's string properties carry `#[CleanText]`.

#### Routes and access

- Every screen is `ROLE_EDITOR` and `LocalizedRoutes::UNLOCALIZED`; a venue is deleted only while unpublished. Every staff role has `ROLE_EDITOR`, so tests check the anonymous redirect, not a 403.
- `{number}` uses `VenueNumber::REQUIREMENT`, never `\d+` (INTEGER range). `{id}` is `Requirement::UUID`, so `…/neu` never collides. A move is two routes (up, down), never `{direction}`.
- Venue route names start with `admin_locations`: the sidebar marks its item by route prefix.
- HTML POSTs without a Symfony form check their CSRF token in the controller and flash `flash.action_failed`. Never use `#[IsCsrfTokenValid]` on an HTML route: it sends a logged-in editor to the login page. JSON endpoints use it with the `X-CSRF-Token` header.
- Read raw query values through `query->all()` (an array value must not answer 500).
- The editor routes carry the CSP `ContentSecurityPolicy::PIN_MAP` for the address card's map (#85).

#### Venue editor cards

- `ValueObject\VenueCard` lists the cards in page order. One card = one form (`venue_<card>`), one POST route (`admin_locations_<card>`), one anchor, one `Venues` command. A new card needs the enum case with its match arms, the route, `_card_<value>.html.twig` and `editor.card.<value>`; `edit.html.twig` and `VenueEditorForms` iterate the cases.
- A data class implements `Form\VenueCardData`. `from()` must be deterministic: `ChangedFields::between()` diffs the submission against a fresh `from()`. An empty diff dispatches nothing, so an idle save writes no audit row and never sets `cms_edited_at` (which would block folder imports). `VenueCardFormsTest` pins the idle round trip of every card.
- Save through `Form\VenueCardSaver`. `isTouched()` also counts an unparseable value and the "Ortsmitte übernehmen" press, so `abc` in a number field fails instead of passing as unchanged.
- Answers: saved = 302 to `…/{number}#<anchor>`; `StaleEdit` = 409 with the input kept and a reload link; invalid input or `VenueRuleViolation` = 422 on that card, the others fresh. A violation whose field the form does not have shows at card level.
- Coordinates and distances are strings (`DecimalTextType`) so they round-trip exactly. A yes/no fact that may be unknown is a `TriState`, never a checkbox. Franc amounts use `FrancsType` (whole francs, digits only, because `IntegerType` took `1,5` silently); the data class converts to Rappen.
- The address card has a nameless hidden default submit before "Ortsmitte übernehmen", or Enter would press it. The town lookup reads Geo's `PlaceLookup`, no external call.
- List cards (wedding packages, partners, FAQ) use fixed row children (stored + 3 blank, up to the maximum), no `CollectionType` and no JS. A blank row is skipped, a partly filled one is a field error.
- **Merkmale:** the card cannot be saved without a Haupt-Art (422), published or not, on `/konto` too. At most three further kinds, without the Haupt-Art. `VenueTermsData::GROUPS` and `VenueWeddingData::GROUPS` must equal their handlers' `GROUPS`.
- **«Alles möglich»** above the Essen chips ticks `VenueWeddingData::DIET_CODES` in the browser and is never stored; without JS it stays hidden.
- `TermChoices::add()` renders a term group; above `COLLAPSE_ABOVE` options it becomes a `<details>`. A single choice has "Keine Angabe" with the value `''`.
- **Instagram:** an old stored value that names no profile stays as it is when sent back unchanged; only a changed value is checked, so an untouched field never blocks the card.
- **Google:** the rating switch shows only with a stored place ID. Google's element never loads in the previews, which keep the back-office CSP. A save does not stamp `cms_edited_at`.
- **Regionen:** a save stamps no `cms_edited_at` and does not move the venue's token (a 409 test must stale it by another write); it purges the listings. The primary loads only when it is locked; an unlocked one shows as "Automatisch (Vorschlag)", or a stated region could never be unticked (#69). The lock needs a primary.
- **Paket:** the package, the award and the tick «Vorläufig zugeteilt» (`granted`, issue #23) are saved together, staff only, with no stale check. A granted package writes no invoice task; the tick taken away does, because the package is then a bought one. The tick with Gratis is a field error. `VenueCardSaver` fires `VenueEvents::paidPackageSet()` when the command answers true, which writes the CRM's "Rechnung stellen". Publishing writes no task (#65).
- **Rechnung** (`Billing`) is internal: never show it on a public page.
- `VenueAddressType` and `VenueRegionsType` take `staff` (default `true`). `/konto` passes `false`: no canton, primary or lock; a crafted one is an extra field, a 422, and a staff-locked primary is kept.
- `_card_shell.html.twig` with `embedded: true` renders no `<form>` and no submit, for `/konto`'s one form. Every `_card_*` forwards `embedded` and `loaded_at`.
- **`ValueObject\FormAreas`** maps every field of the workbook «Ausstattung» to its card, and feeds the index "Felder nach Bereich". `FormAreasTest` holds it to `tests/Fixtures/Cms/ausstattung.csv` in both directions: a new card field needs a `FIELDS` row or an `ALLOWLIST` reason in the test. `StruckFieldsTest` keeps struck fields from coming back.
- **What a package hides:** the back office and `/konto` show and store everything; one line says what the public profile hides (S19). Use `_package_notice.html.twig` with `package` and `subject`, `with_context = false`. Every condition is a `Package` method, never a package name. The gate itself is in `### Venues`; previews show the package view.

#### Venue pages and lists

- A record page extends `templates/admin/cms/venue/_layout.html.twig`, passes `venue` from `VenueHeaderQuery::find()` and fills `record_main`. Its header comment lists the optional blocks and variables. Publish, unpublish and delete forms come from `cms_venue_action_form()`, so a controller passes nothing else.
- Tabs and side panels come from the registries (type `venue`, record id = the venue number). Übersicht stays first (1000).
- "Unvollständig" is SQL of its own in `VenueListQuery`: change it together with `Venues\ReadModel\VenuePublishGaps` and `VenueListRow::MISSING_*`.
- The preview extends the public detail template for published and unpublished venues: `noindex`, no canonical, hreflang, JSON-LD or inquiry form. Keep it so when the public template gains a block. Portal renders the same template.
- `data-unsaved-guard` on a form turns on the leave warning (`assets/js/admin/unsaved-cards.js`); the state is `data-dirty` on the form.

#### Photos, rooms, documents

- Handlers go through `Venues\VenueEditing`: `open()` with a form token, `lock()` without one, then `close()`.
- JSON endpoints answer through `Cms\VenueMediaApi`: errors `{"errors": {field: […]}}`, `''` for 404 and 409, dotted paths for 422 (`names.de`, `seating.banquet.max`). Do not use `ValidationErrors::fromForm()`: its leaf names collide. JSON bodies above `MAX_BODY_BYTES` count as empty.
- Every write answers the full list, and the island replaces its state from it, so tokens and positions never go stale.
- The room body takes no unknown key (422), and a key left out is cleared: send the whole drawer. The apéro seating has a maximum only.
- In an island every write goes through `createWrites()` (`admin-ui/src/cms/writes.js`), uploads included: a write beside an upload waits for its session lock and then fails the set check. Read ids and row tokens when the request leaves, a room form's values at the press.
- `cms/queue.js` uploads one file at a time; a lost session or a 403 halts it for good. `cms/upload.js` follows `adminFetch`'s rules. The host page gives id URLs with `VenueMediaApi::ID_PLACEHOLDER`. A drawer or modal stays `busy` until its save answers.
- **Upload limits:** photos 10 MB, JPEG, PNG or WebP; PDFs 15 MB. nginx's body limit equals PHP's `post_max_size` locally. Production reads `public/.user.ini`: change it together with `docker/php/php.ini`. Without JS nginx's 413 stands.
- **Pixel limits:** `MEDIA_MAX_PIXELS` and `MEDIA_MAX_PORTRAIT_RATIO` (height ÷ width, as stored and as EXIF turns it) keep gd inside `memory_limit`. A php-fpm worker keeps freed memory, so a cap must hold for a run of uploads. Raise one only together with `memory_limit`; there is no memory guard on purpose. A JPEG with more than 100 scans is refused, because a small one could pin a worker (#44).
- Check these limits only through `Cms\VenuePhotoUpload` (`rule()`, `isTooTall()`, `hasTooManyScans()` for a form of your own), never in `PhotoPipeline` or `ImageVariantGenerator`. Never use `BATCH_MAX_PIXELS` or `raiseBatchMemoryLimit()` in a request.
- The hosts' photo has forms of its own beside the cards, no island: `Cms\Form\HostsPhotoForms` holds the upload checks and both dispatches for this editor and for `/konto`. A refused file renders the whole editor with 422.
- `PhotoPipeline::stage()` renders before it stores the original, so a decode failure leaves no file. Keep that order.

#### Text blocks

- `content_blocks` has the natural key `(key, locale)`, a documented exception to `EntityId`. A block without text has no row; clearing the field deletes it. Keys never start with `landing.`.
- `ContentBlockWriter::apply()` is the only write path, inside a `command.bus` transaction. It takes an advisory lock per subject and recomputes `ContentVersion` over all covered rows, so another editor's insert or delete is a 409.
- After the commit the snapshot is refreshed, then the listings are purged, in that order. Refresh, never delete, the snapshot. A failed refresh is logged without the exception's message, and the save stands.
- Rows changed by SQL need `cache:pool:clear cache.content_blocks`, or the old snapshot serves for up to about two days (`### Shared`).
- A block whose page shows paragraphs of its own while the field is empty also implements `Shared\Extension\ContentBlockPageDefault`, and its `fallback()` stays null.
- Length limits count code points of the trimmed text, in PHP and in `char-counter.js`; both run on `admin-ui/tests/fixtures/length-count.json`.

#### Landing pages and regions

- `SaveLandingPage` is the only write path of `landing_pages`. The slug has at most 64 characters (the audit subject id), its first segment is checked against `Shared\Routing\ReservedPaths`, and a second segment must be `hochzeitssaal`.
- A region page has a region and no criteria, a combo page both, kind and modifier pages criteria only. The handler checks only the shape of the criteria (Cms may not use Search), and no CHECK backs that up. Empty criteria are stored as `\stdClass`, because an empty PHP array would store `[]`.
- A rename keeps the old slug in `landing_page_slug_history` for the public 301. A slug in another page's history is taken; a page may take its own back.
- `loadedAt` is `updated_at` in whole seconds; a mismatch is `LandingPageStale` (409). A second token-checked save of one page in the same PHP process needs `$em->clear()` first. Stale tests move `updated_at` by SQL by several seconds.
- The editor shows type, region, parent and criteria read-only and passes them back as loaded. A page lists as noindex when it is marked so or has fewer than `%landing.min_venues%` venues.
- After `SaveRegion` the controller dispatches `RecomputeVenueRegions` as the last command: it clears the EntityManager, so only SQL reads may follow.

#### Page text import (#75)

- `app:cms:import-page-texts <file> [--dry-run]` reads «Toni Texte» as CSV, columns by position, guarded by the header. Runbook: `docs/operations.md` §Page texts (#75).
- A "fertig" row is the page's whole text set: an empty cell clears its field. Only an FAQ cell that cannot be split keeps the page's FAQ, and a half section is skipped; both are listed.
- **The sheet wins:** the next run overwrites what staff edited since; the landing editor says so. An unchanged row dispatches nothing. The dry run does not dispatch, so it cannot list a refusal.
- FAQ cell: entries are separated by a blank line, the question is a first line ending in `?`; a block without one continues the answer above it.

#### Guides, authors, curated list

- A guide without `published_on` is a draft, with a future date it is scheduled. The slug `autor` is reserved for the author pages. Saves carry the same `loadedAt` token as landing pages.
- `InvalidGuide` and `InvalidAuthor` carry `$field`, so the editors put a refusal on its field.
- `ValueObject\StoredCriteria` turns a pasted `/locations` URL into criteria and checks the shape only; Search ignores what it does not know.
- There is no `DeleteAuthor`. An author photo gets a fresh basename per upload; replaced files stay on disk on purpose.
- Article images (#24.6): `/admin/ratgeber/bilder` uploads one (`UploadArticleImage`, limits through `VenuePhotoUpload`) and shows its line `![Beschreibung](bild:<basename>)`. Nothing links an image to a guide and there is no delete, so a text may name any of them. The Markdown preview in the editor does not resolve `bild:`; «Vorschau» does.
- A guide's video is any link `Venues\ValueObject\VideoLink` reads, stored in its canonical form (`chk_guides_video_url`).
- Erfahrungsberichte (#22, `expert_reports`, screens at `/admin/profi-empfehlungen`) follow the guide: draft and scheduled dates, `loadedAt`, `InvalidExpertReport::$field`. Each belongs to exactly one venue, typed by its number, published or not; a deleted venue takes its reports along. A save or delete purges the venue's page beside the listings, on a change of venue both pages.
- A report's cover goes through `ArticleImageStore`, as the article images do, with their limits, and is named only in `expert_reports.cover`. The back office calls the section «Location-Empfehlungen», one post an «Erfahrungsbericht».
- The lists of the guides and of the Erfahrungsberichte (`admin_guides`, `admin_expert_reports`) live in `Contributions` (#92); this module has their menu items and editors and only names the routes. The editors' `aside` shows `admin_record_panels('guide'|'expert_report', id)`.
- «Vorschau» in the guide and report editors links to Search's preview routes and shows the saved state. `admin/cms/guides/preview.html.twig` and `admin/cms/expert_reports/preview.html.twig` extend the public templates as the venue preview does: `noindex`, no canonical, hreflang or JSON-LD. Keep them so when a public template gains a head block.
- Curated list: `ReorderCuratedList` needs exactly the stored ids, else `CuratedListStale`. Removing an entry leaves a gap in the positions, which is harmless. Unpublished venues can be added.
- Every write here and of landing pages dispatches `PurgeListingsCache` with `DispatchAfterCurrentBusStamp`.

#### Statistics

- Cms reads `Stats\ReadModel` and dispatches `IngestStats`; Stats never depends on Cms. Period links and the refresh redirect always carry `zeitraum`.

#### Extension points

- Navigation: the priorities in `Extension\*NavigationItem` set the sidebar order. A new CMS item stays below 300, so Einträge stays first. `ShellTest` and `ExtensionPointsTest` pin the labels.
- A dashboard widget moves the other widgets' indexes in the dashboard tests and counts against `DashboardTest`'s statement ceiling.

#### Tests

- A test that writes text blocks or reads the snapshot uses `Tests\Support\Cms\ResetsContentBlocks`: the pool is on disk and outlives the test's rollback.
- Venue media form tests are Integration tests, because `CleanText` reaches a form only under an `/admin` request.
