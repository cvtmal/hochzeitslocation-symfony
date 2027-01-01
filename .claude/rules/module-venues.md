---
paths:
  - "src/Venues/**"
  - "src/Factory/**"
  - "src/Story/**"
  - "templates/venues/**"
  - "assets/styles/venues/**"
  - "assets/js/venue-map.js"
  - "assets/js/phone-reveal.js"
  - "assets/js/share.js"
  - "assets/js/print.js"
  - "docs/content-format*"
  - "translations/venues*"
  - "tests/Support/Venues/**"
  - "tests/Support/Content/**"
  - "tests/{Unit,Integration,Application}/Venues/**"
---

### Venues

History and details: `docs/reference/module-history/venues.md` (grep it, do not read it whole).

The venue aggregate (translations, terms, rooms, photos, documents, regions, prices, partners, FAQ), the detail page, the content import and every venue write. Cms, Portal and Crm write venues only through the commands here; the cards are in `### Cms`, `/konto` in `### Portal`.

**Data**

- `venues.number` (identity) is the public number and the Merkliste id, not the PK. The slug is per locale in `venue_translations`; there is no `venues.slug`. Read localised texts with `TranslationJoin::localized()`.
- Most real venues have only a canton, some only a region text. `zip`, `town_id`, `canton_code`, `lat`, `lng` are nullable: always `LEFT JOIN towns`, never assume a town. A town wins over a passed canton (the entity sets the canton, the database does not check that they agree). Show a place with `{{ place|trans }}` (`ValueObject\VenuePlace`); `li` reads "Liechtenstein", without "Kanton".
- "Published" for public reads means `status = 'published'` and a translation in the default locale. The predicate is repeated as a const in the read models; keep the copies equal. `VenuePlaceGaps` uses the status alone on purpose.
- `coordinates_from_town` true means the pin is only the town centre: no map, no `geo` in JSON-LD, no `og:type place`.
- Decimals go into the entity as strings and come back as floats. Money is Rappen in `BIGINT` columns, francs in the content format and in `DetailPrices`.
- `Venue` has no setters: use its named mutators. List rows (`VenueTerm`, `VenueRegion`, `VenuePartner`, `VenueWeddingPackage`, `VenueFaqEntry`) have none either; they are replaced as a set.
- Enums stored in CHECK columns have the same values in the same order as the CHECK (`VocabularyChecksTest`). Labels are in the `venues` catalogue, `<context>.<value>` and `term.<group>.<code>`. A new term or enum value needs a migration, the label and `docs/content-format.schema.json` (`ContentSchemaVocabularyTest`).
- The Haupt-Art is `venues.main_kind`, not a term. Group `kind` holds at most three further kinds, never the main one. A published venue needs a Haupt-Art; no CHECK enforces it. Only `setting` has a main term. `usage` is one choice (partial unique index).
- `settlePriceLevel()` is the one Preisniveau rule: with a menu price the level is computed, without one the hand-set value stays. Do not write `price_level` past it.
- `curfew_at` and `curfew_extendable` need `has_curfew` true (NULL = unknown). `curfew_at` is `HH:MM` at every boundary; midnight is `00:00`.
- `legal_name`, `billing_address`, `team_note` and `contact_salutation` are internal, never public. The note to the team is written only in `/konto` (`ChangeVenueTeamNote`); staff read it, and no content folder has it.
- `venue_translations.custom_kind` is allowed only with the Haupt-Art `special`: `ChangeVenueTerms` and the import folder refuse it otherwise, and leaving `special` clears it. Head, facts and the `.md` twin show it in place of «Besondere Location»; cards, filters and the meta description keep the fixed kind.
- The hosts' photo is `venues.hosts_photo` (JSON: id, size, variants) and `hosts_photo_original`, no `VenuePhoto`: gallery, photo limit and `app:media:regenerate` do not know it. Read it with `Picture::fromStored()`, write it with `ReplaceVenueHostsPhoto` and `RemoveVenueHostsPhoto`.
- Position uniques are not deferrable. Reorder with `Positions::renumber()` (two flushes); its `next…()` methods read the database, so flush pending moves first.
- Our own rating and reviews are retired (#53): no reader, no writer. `rating_score`, `rating_count`, `VenueRatingHighlight`, `VenueReview`, `RatingHighlight`, `ReviewerRole` and their factories stay mapped only until the branch `google-rating-drop` lands. It waits for the owner's production SQL (`docs/operations.md` §Google rating (#53) step 3): never merge it or drop the tables before that, and do not use these classes in new code. The `history.command.*` labels of the removed rating and review commands stay in `cms` for old audit rows.

**Package gate (S19)**

- What a venue shows depends on `Package` (Gratis, Standard, Premium). Every rule is a method on the enum (`photoLimit()`, `showsContact()`, `showsFaq()`, …; a NULL limit means all). No template and no SQL compares a package value.
- The cut is made once, in `VenueDetailQuery::detail()`; templates render what they get. Only the FAQ block and "Ähnliche Locations" (Gratis only) ask the package in `show.html.twig`. «Von Profis empfohlen» and «Das sagen Hochzeitsprofis» (#22, `### Search`) do not depend on the package. JSON-LD and the `.md` twin read the same cut object. Also gated: `phone()` (Gratis → 404) and the photos in `VenueSitemapQuery`.
- Limits hide, never delete or block: the write side stores everything for every package, editors show a notice, and a hidden PDF stays reachable by its direct URL. The CMS and Portal previews show the package view.
- A public "Standard" field from «Ausstattung» goes into `STANDARD_FIELD_GROUPS` or `STANDARD_FIELD_TERMS` of `VenueDetailQuery`; a value tied to such a tick (corkage, external caterer fee) is gated with `showsStandardFields()`.
- The hosts' photo shows for every package, so «Kontakt» appears on Gratis when there is one (`VenueDetail::showsContactSection()`); `hasContact()` still decides the contact buttons.
- `acceptsInquiries` (an inquiry address exists) is independent of the package: the inquiry form shows for all. `VenueDetail::$email` is the contact link and is null on Gratis.
- `ChangeVenuePackage` always takes package, award and `granted` together: pass the present value of what you keep, and do not dispatch unchanged values (it still writes an audit row). When it answers true (the venue now has a bought package it did not have), the dispatcher must call `Event\VenueEvents::paidPackageSet()` after the commit, because a handler cannot run code after its own commit. The Crm's invoice task hangs on that event. One exception: `ActivateDealPackageHandler` fires nothing, because its deal has its invoice task from the win. The import and the demo data fire nothing. The award `empfehlung` is shown as «Experten-Tipp».
- A paid package is bought or granted (`venues.package_granted`, issue #23). A granted one shows and ranks exactly like a bought one: never add a second rule to `Package` or a query for it. Only four places tell them apart: the answer of `ChangeVenuePackage` (granted = no invoice), `Stats\PublishedVenuesQuery`, the waiting rule of a won deal (`Crm\ReadModel\DealActivationQuery` and its handler), and the grant itself. Gratis is never granted (`chk_venues_package_granted`); `Venue::changePackage()` drops the flag unless the caller passes it, so a caller that keeps a granted package passes `packageGranted()`.
- `GrantVenuePackage` and `RevokeGrantedPackage` never touch a bought package, fire no `PaidPackageSet` and close with `markCmsEdited: false`, so the folder import stays open; the import keeps the flag unless the folder names another package. `app:venues:grant-premium [--dry-run] [--revoke]` runs them over `ReadModel\CompleteVenuesQuery` (published, a content folder that is no eventlokale listing, a gallery photo), by hand, never in a deploy. Against production: `bin/prod-import grant-dry | grant | grant-revoke` (`docs/operations.md` §Granted Premium (#23)).

**Routes and cache**

- `venue_show` `/location/{slug}`: current slug 200, a `venue_slug_history` slug 301, unpublished 410, else 404. 200 and 301 use `PublicCache::page()`, 404 and 410 `MISSING_TTL`. No session, the same HTML for every visitor.
- `venue_phone` `/location/{slug}/telefon` is the only place that gives out the number: `private, no-store`, noindex, limiter `phone_reveal` consumed before anything else (it also stops slug enumeration). The page HTML and `VenueDetail` carry only `hasPhone`; never put the number into the page, JSON-LD or print.
- `LegacyVenuePathController` answers the old `/hochzeitslocation/…` paths with one 301 to the current slug. Never write an old path anywhere else, build URLs from route names (`NoOldPathLiteralTest`). No path rule in `public/.htaccess`: it cannot follow the slug history.
- Every purge clears the whole HTTP cache store (`StoreClearingHttpCachePurger`). Still choose `purgeListings` correctly, for a later precise purger. A console run empties only its own store: purge the server afterwards (`bin/prod-import purge`).

**Reads**

- `VenueDetailQuery::resolveSlug()`, then `detail(number, locale)`. New lists join the main statement as `jsonb_agg` sub-selects, so the query count (pinned by tests) does not grow. The previews pass `includeUnpublished: true`; the detail partials read only `venue`, never `app.request`, because they also render outside `venue_show`.
- Seo may not name a Media type: `VenueDetail::imageUrls()` gives it strings. `VenueSitemapQuery` serves the sitemap and `/llms.txt` on one `PUBLISHED`, so the two lists cannot drift apart.
- Contact data for the Crm comes from `VenueContactFactsQuery`, inquiry recipients from `InquiryTargetQuery`.
- Instagram is always read through `InstagramProfile::fromInput()`: old rows hold broken shapes, and the page links the profile or nothing.

**Writes: `Venues\VenueEditing`**

- Every staff or manager handler opens and closes a venue with it. `open($number, $loadedAt)` for a form (locks, throws `StaleEdit`), `lock($number)` for writes without a venue token, `close()` last. A handler that changed nothing returns before `close()`: no token move, no stamp, no purge.
- `close()` stamps `cms_edited_at`, which stops folder imports for that venue. `markCmsEdited: false` only for data outside the content format (Google place ID, regions). The import never calls `close()`.
- Tokens come from the database, never from an entity: `updated_at` is `TIMESTAMP(0)`. A test calls `$em->clear()` before a token-checked command.
- Photos, rooms and documents use `lock()` plus a row token (`RowTokens::assertFresh()`), because every write moves the venue's token. A translation mutator does not move the row token: also call `touch()` or `reshape()` on the parent. Reorders compare the whole id list.
- `ChangeVenueRegions` does not move the venue's token either.
- Check every rule before the first persist: `doctrine_transaction` rolls back but does not clear the unit of work. Business errors are `VenueRuleViolation` (with `field` and a `cms` key). An unknown code, unit or locale is `\InvalidArgumentException`, so forms and DTOs must restrict them.
- After-commit work (`PurgeVenueCache`, `PurgeListingsCache`, `RemoveVenueFiles`) is dispatched with `DispatchAfterCurrentBusStamp`.
- Audit summaries name the changed fields, never contact values or a place ID. The audit middleware writes a row for every dispatched auditable command, a no-op too.
- Reuse, never duplicate: `VenueSlugs` (slug and history; old slugs stay reserved), `TownResolver`, `TownText`, `RoomSummary`, `RoomFields`, `DocumentTitles`, `VenueRows` (a foreign or malformed id is `VenueRowNotFound`), `PhotoPipeline`, `DocumentPipeline`, `PublishedMedia`, `WeddingPackageSet`, `PartnerSet`, `FaqEntrySet`.
- `VenueTermSet::replace()` changes only the listed groups, so cards do not wipe each other. Each group belongs to one card: `ChangeVenueTermsHandler::GROUPS` or `ChangeVenueWeddingFactsHandler::GROUPS`; a new group joins one of them. `ensure()` adds one term.
- `ChangeVenueWeddingFacts`: a number given (0 included) for corkage, overnight rooms or parking spaces adds its `amenity` tick. The import does not; there the folder fails.
- `PublishVenue` rules are `VenuePublishGaps::missing()` (default-locale summary, Haupt-Art, a gallery photo), shared with the Übersicht of Portal's entry flow; an inquiry address is not one of them. `DeleteVenue` only takes an unpublished venue and leaves a tombstone, so the import does not recreate its folder.

**Photos and files**

- CMS originals go to `MEDIA_ROOT/cms/<number>/`, the import's to `content/<key>/`, both content-addressed. Never mix them.
- An original goes to `RemoveVenueFiles` only when no row of any venue uses it, as a gallery photo or as a hosts' photo (`VenueRows::isOriginalUsed()`; `VenueRepository::originalsUsedOnlyBy()` for a deleted venue): the demo venues share originals.
- `raiseBatchMemoryLimit()` is for console batches only, never in a request. Uploads are limited by `MEDIA_MAX_PIXELS` in the form or upload rule; never add a pixel check to `PhotoPipeline` or `ImageVariantGenerator`.
- `/media` URLs change with each upload, so nothing purges them.

**Regions and distances**

- `VenueRegionSet` is the one writer of `venue_regions` and never flushes. It keeps stated regions and a locked primary, the rest follows the rules of `### Geo`. A venue with a region has exactly one primary. An unchanged set is not written.
- Relocate, create and import dispatch `AssignVenueRegions` nested in their transaction. A new write that moves a venue must do the same, with `purgeListings: false` when it purges itself.
- Lake rule: a venue in a lake region gets `setting.lake` at every assignment. Add-only: leaving the region keeps it, and a CMS untick comes back at the next assignment.
- `RecomputeVenueRegions` clears the entity manager per venue: dispatch it last and read results by SQL.
- `VenueDistances::recompute()` never touches a pair flagged manual (`distance_*_manual`) and does nothing without coordinates. On the address card a changed pair becomes manual, an emptied pair is computed again. The import writes pairs without a flag, so the next computation replaces them.
- Address save: street, ZIP or town changed, a street given and the pin untouched → `SwisstopoGeocoder`; a miss takes the town centre and flags it. Without a street nothing is asked, and a pin on the town centre follows a changed town. A moved pin and "Ortsmitte übernehmen" win and ask nothing.
- `bin/deploy` runs `app:geo:import-transport-points`, `app:venues:compute-distances`, `app:venues:recompute-regions` in this order. Neither recompute stamps `cms_edited_at` or audits. `app:venues:report-place-gaps --fill` is an ordinary CMS write (it stamps); run it by hand only.
- Every route that renders the address card needs the CSP policy `pinmap`, all routes of both editor controllers included, because a failed card re-renders the whole editor.

**Content import (`app:venues:import`)**

- It reads `<CONTENT_ROOT>/venues/<key>/`. `content/` is git-ignored: never commit or quote it. Format: `docs/content-format.md` and its schema. A new field needs the schema, `ContentReader`, the handler and the docs. Omitted = cleared, except `package`, `award`, the ideal range (`capacity.ideal_min`/`ideal_max`, null for both clears it) and the keys `contact.salutation`, `contact.hosts_photo`, `translations.<locale>.custom_kind` and `.languages_other` (null clears), which keep the stored value.
- `CapacityRange::check()` is the one rule for minimum ≤ ideal range ≤ maximum: `ChangeVenueBasics`, `ChangeVenueCapacity` and the import call it, and two CHECKs repeat it in the database. The ideal range is two numbers or none.
- Raising `ContentFormat::VERSION` changes every hash, so the next import applies every folder again.
- One transaction per folder; `ContentReader` validates everything before any write; an unchanged hash skips the venue.
- Import guard (S8): a venue with `cms_edited_at` is skipped whole, also under `--force` and `--prune`, and a tombstoned key is not recreated. `--overwrite-cms-edits` replaces staff work: never put it in a deploy script.
- `content_key` is immutable and the venue number stays. Rooms match by key, photos by room and original, documents by path; every other child set is replaced.
- Load real data with `--no-debug`: with debug on, Doctrine's data holder takes the run to the memory limit.
- A second content root, `content/eventlokale-listings/`, holds the Gratis listings made from the eventlokale crawl (`### Crm`, eventlokale listings). It is imported by passing it as the argument, never with `--prune`: that would unpublish every unedited venue of the other root.
- The folders come from the owner's Wix CSV: `app:legacy:export-content`, then `app:owner:export-content`, then the import. Each exporter writes only the paths it owns and never the database; running both again in either order must leave `venue.yaml` byte-identical (write through `ContentYamlFile`). They never write `package` or `award`. Unmatched wording goes to a note or the report, never into a code.
- Console output holds counts, keys and reasons, never a contact value. Details go to `content/owner/export-report.md`.
- The Wix photo cache `content/owner/photos/` is in the main checkout and must survive a reset. Back to demo data: `rm -rf content/venues var/media/content public/media && make db-fresh && make seed`.
- `app:venues:import-classification` («Location-Zuordnung») writes only through `ChangeVenueTerms`, so it stamps `cms_edited_at`. `docs/harness/workbook/Location-Zuordnung.csv` is import input, never a fixture.

**Google**

- The place ID is the only Google value the application stores by itself (Maps Platform terms). The one exception is the owner's decision of 2026-12-25: one downloaded Google photo per eventlokale listing, an ordinary venue photo once imported (`### Crm`). Never store, log or print a rating, name or address; the owner's report CSV under `content/owner/` is the exception. No Google rating in JSON-LD or the `.md` twin. The ID is outside the content format.
- `venue_google_rating()` sets the main request's `_csp` to `GOOGLE_PLACES` only when it renders the live box. Without `GOOGLE_MAPS_JS_KEY` only a link shows. The server never sends a `gmp-` tag. The reserved `min-block-size: 7rem` is provisional until measured with the real key.
- `venue_map()` renders only with the venue's own coordinates; never guess a pin. Without `GOOGLE_MAPS_EMBED_KEY` only the link shows. Keys are set in the host env, `GOOGLE_PLACES_API_KEY` in the shell only.
- Map and video are click-to-load: the iframe sits inert in a `<template>` and nothing reaches Google, YouTube or Vimeo before the click. No video poster. Video links go through `VideoLink`.
- Place lookup: `app:venues:find-google-places` → `app:venues:apply-google-places --dry-run` → apply (`bin/prod-import places-*`). Only confident rows are `apply=yes`; the owner accepted that a rare one may be wrong and does not check them. When one is, fix it in the CMS card and add the word to `GENERIC` or `WEAK` in `GooglePlaceMatcher` with a test. The column has no unique constraint; the finder reports `same_place`.
- `app:venues:geocode` was a one-off for the content folders (done 2026-11-04). A rerun replaces its report, so copy it first.

**Detail page templates and styles**

- `show.html.twig` keeps the blocks `google_rating`, `map` and `inquiry` in the file itself: a block inside an included partial cannot be overridden (the previews override `google_rating`). `{% block inquiry %}` has no whitespace around it, so `:empty` can hide the section.
- "Ähnliche Locations" is a sub-request to Search, so response and CSP listeners must act on the main request only.
- `venue_faq()` is the one source for the page, `FAQPage` and the `.md` twin: 8 generated questions, only those with an answer (a missing term is never "nein"), then the venue's own. The daylight row is not in it and stays last on the page. Its `trans()` calls name key and domain literally, for `TranslationCompletenessTest`.
- Links: website `noopener` on a paid package, else `nofollow noopener`; Instagram and partners always `nofollow noopener`.
- `venues/detail/_shared.scss` holds mixins only (`frame`, `card`, `carousel-pill`); inquiries, portal and preview styles use it too. These pages do not use `.container`.
- `.merken--detail` is styled in `detail/_actions.scss` with the `.venue-actions` prefix, because `favorites/_merken.scss` loads later. The filled heart stays in `_merken.scss`.
- `phone-reveal.js` copies the link's `className`, so the revealed number keeps the pill look.
- Date and guests in the actions card (#92): shown from lg by `share.js`, copied by the button into the field ids in `data-prefill` (`inquiry_eventDate`, `inquiry_guests`). The code is in `share.js` because the page has about 20 bytes left of its 15 KB JS budget: a new script there needs savings first.
- Print (`_print.scss`): do not hide `.btn`, contact links are pills. A new `.btn` in a printed section is hidden by its container or turned back into text. The phone item stays hidden before and after the reveal, so no number reaches paper.

**Tests and demo data**

- `VenueFactory` defaults to Gratis and no Haupt-Art. A test that expects contact data, rooms, documents, FAQ, prices or languages sets Standard or Premium. Fixtures: `DetailVenues` (`full()` is Premium, `minimal()` Gratis).
- A new constraint needs a rejection case in `VenueSchemaMigrationTest`; it fails otherwise.
- Import tests build fictional folders with `ContentFolder` and the trait `RunsContentImport`, Wix rows with `WixCsv`. CMS media tests use the trait `HandlesVenueMedia`, which clears `MEDIA_ROOT/cms`.
- The `http_client` mock (`WixImageResponses`) throws on an unknown URL: no test reaches the network. The purger is `RecordingHttpCachePurger`, which records and then runs the real purge.
- For a pixel-limit refusal use `TestImages::pngHeaderOnly()` or `jpegHeader()`; `pngHeader()` makes gd allocate the whole bitmap.
- Clear the pool `cache.phone_reveal` in `setUp()` of a test that calls the reveal.
- Set an env key in `$_SERVER` and `$_ENV` before `createClient()`.
- `DemoStory` is seeded: give a new feature its own randomizer or a later step, so the existing draws do not move. The other stories skip slugs that exist, so reseed with `make db-fresh && make seed`. `ProfilePackagesStory` (`paketprobe-gratis|standard|premium`) shows the three profiles, `festsaal-sonnenberg` the full FAQ.
