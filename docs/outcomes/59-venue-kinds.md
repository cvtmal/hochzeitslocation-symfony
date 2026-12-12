# #59 venue-kinds — outcome (2026-12-12)

## Delivered

S18's vocabulary replaces the old Gebäude-Art group (39 codes) everywhere. Every venue has one Haupt-Art (`venues.main_kind`, 13 kinds), up to three weitere Arten (term group `kind`), a Stil (term group `style`, 9 codes), the Lage term `forest` and a flag Apéro-Location. Listing, filter overlay, card, home tiles, detail page, the 13 kind landing pages, sitemap, llms.txt, the CMS and `/konto` card "Merkmale", the content format, the import and the owner export all speak it. Migration M2 re-keys every existing venue and deletes the old group. Mentor T-1 (Haupt-Art + weitere Arten) and T-3 (Stil, Apéro-Location) are built; of T-2 only the Lage value "Wald" (the automatic "Am See" is not part of this cycle; See / Gegend is #60's).

## Interfaces

- **Schema:** `venues.main_kind` (`VARCHAR(20) NULL`, `chk_venues_main_kind`), `venues.apero_location` (`BOOLEAN NOT NULL DEFAULT FALSE`); `taxonomy_terms`: groups `kind` (13) and `style` (9), `setting.forest`; 14 groups, 131 rows; `chk_taxonomy_terms_term_group` without the old group. `taxonomy_terms.primary_position` stays, unread.
- **Migrations:** M1 `Version20261212161438` (additive), M2 `Version20261212204830` (guards G1–G3, prints `#59 pre:` counts R1–R5, re-keys, deletes; `down()` rebuilds one old code per kind).
- **Enum:** `App\Venues\ValueObject\VenueKind` (`trans()` → `term.kind.<value>` in the `venues` catalogue). `TermGroup::Kind`, `TermGroup::Style`; `TermGroup::Building` is gone.
- **Write side:** `ChangeVenueTerms` carries `mainKind`, `aperoLocation`; `VenueRuleViolation::tooManyKinds()`, `mainKindAmongKinds()`, `mainKindRequired()`; `VenuePublishGaps` gap `main_kind`; `PublishVenue` refuses without a Haupt-Art.
- **Search:** `SearchCriteria::PARAMS` has `kind`, `style` (`building[]` is ignored); `ListingSql` ORs inside setting, kind, style; kind matches `main_kind` or a `kind` term; `ListingCard::$mainKind`, `$styles`.
- **Landing:** `LandingType::Kind`; `/hochzeitslocations/{kind-slug}`; catalogue keys `landing.kind.<kind>.{slug,heading,intro}` (`search`); content-block keys `landing.kind.<kind>`; `SitemapChanges::$kinds`.
- **Detail:** `VenueDetail::$mainKind`, `$aperoLocation`; keys `detail.facts.apero_location{,_yes}`.
- **CMS / Portal:** card "Merkmale" (`VenueTermsType`, `VenueTermsData`): Haupt-Art select, Weitere Arten, Lage, Stil, Apéro-Location; `VenueEdit::$mainKind`, `$aperoLocation`.
- **Content format** (`docs/content-format.schema.json`, version 1): `main_kind`, `apero_location`, `terms.kind` (max 3), `terms.style`; no `terms.building`, no `main_terms.building`.
- **Tests / data:** `VenueFactory::mainKind(VenueKind $kind = VenueKind::Hall)`; `DemoStory` gives every venue a Haupt-Art; `tests/Integration/Migrations/VenueKindsMigrationTest.php`.
- **Runbook:** `docs/operations.md` § "Venue kinds (#59)".

## How to use it

- A test venue that must be publishable: `VenueFactory::new()->mainKind()` (`src/Factory/VenueFactory.php`); without it the factory makes a published venue with no Haupt-Art, a state the handlers refuse and most tests run on.
- A new kind or style: a case in `VenueKind` / a seed row, the CHECK, `term.<group>.<code>` in `translations/venues+intl-icu.de.yaml`, and for a kind the three `landing.kind.<kind>.*` lines (`LandingCatalogueTest` pins 13 × 3).
- Redirects for the old landing slugs (#66): the code → kind table is the const `BUILDINGS` in `migrations/Version20261212204830.php`; the old slugs were the `landing.building.<code>.slug` lines removed from `translations/search+intl-icu.de.yaml` (git history).

## Decisions

- **Two migrations** (P1): M1 additive, M2 guarded re-keying. Undo: merge the files before landing.
- **M2 writes `main_kind` only where it is NULL**, so a database that already has kinds migrates; venues without an old term become `special`.
- **Old landing slugs answer 404** (D-008); #66 writes the redirects. Plan step 4.3 was dropped.
- **No `UPDATE content_blocks`** (P6): rows under `landing.building.%` stay, unread; M2 counts them.
- **Kind headings from the S18 label, in "du"** (CTO, after #61): e.g. «Hochzeitssäle & Eventlokale», «Hochzeit auf dem Weingut». Castle is «Hochzeit in Schloss & Burg» (26 characters) so that its title keeps the venue count within 60 characters. Undo: one catalogue line per kind.
- **Owner export:** an empty or unmapped `Typ` gives `main_kind: special` (mirrors M2), so a published folder stays importable; `waldhaus` → restaurant plus the setting `countryside`.
- **Card:** Haupt-Art tag, then at most two Stil tags (P3).
- **`ContentFormat::VERSION` stays 1**, although keys were removed.

## Deviations

- Plan step 7.2 expects 301 for an old slug; the cycle answers 404 (D-008).
- The handler and the form do not refuse `special` as a weitere Art; only M2 and the owner export leave it out.
- Kinds whose heading is longer than 26 characters show `{heading} | Hochzeitslocation` without the count (existing SEO-1 rule).
- The kind pages keep the old path `/hochzeitslocations/{slug}` and take their slugs from «Kategorien-Mapping» column F, not from «Seitenstruktur» (S5): a bridge until #66. `Seo\PagesSitemap` and `LandingPageCatalogue` (hotspot of #66) got the rename `Building` → `Kind` only.
- Phase 3 was committed with four red tests and Phase 5 without a green full run; the gate on the final tree is green.
- A folder written by `app:legacy:export-content` alone no longer imports while published (no `main_kind`); the owner export adds it.
- #60's `RegionsStory` was changed here (it read the removed group): the Kriens venue gets `mainKind(Hall)` and no term.
- `docs/content-format.md` got one sentence beyond the plan's lines (the `special` fallback).

## Carried forward

- **#66:** redirects from the 39 old landing slugs; rows of `content_blocks` under `landing.building.%` (delete or re-key by hand).
- **Deploy (owner):** run the runbook's pre-deploy query on production first; R3 (venues that become `special`) is unknown until then. Between the migrations and the rsync the old code may answer 500 on pages that read terms (deploy-window note in the runbook); M2 is not additive, `docs/operations.md:192` and `:252` still name only #55 and #56 as such exceptions (CTO).
- **Existing generated content folders** that still hold `terms.building` fail the schema on import; regenerate them or remove the keys by hand. No cleanup code was written. Not scheduled.
- **T-2's automatic "Am See"** when a lake is stated: not built; it is #68's (S18).
- **CTO:** S18 says the breadcrumb shows the Haupt-Art; #59 did not build it and #69's section draws Home → region → venue without it. Decide there.
- **Runbook, before the first deploy with M2 (CTO):** M2 cuts a venue's fourth and later kind and drops non-main old terms whose kind is `special` without a count row; the sentence that such codes "come back as `experience_creative`" on `down()` holds for a main term only (review, `venue-kinds-check-data.md` F1, F2).
- Minor review findings, not scheduled: no CHECK "published ⇒ `main_kind`" (handlers and import hold it; the factory default must change first); `special` is accepted as a weitere Art (card shows the Haupt-Art, the venue also matches `kind[]=special`); `ListingCard` carries the Haupt-Art as a string; `cultural_centre` → villa and `brewery_winery` → winery follow column E of the mapping where column H differs; a venue whose main old term has no kind becomes `special` although another term has one (it is in the R3 list); the changes log's top "Deviations" stayed empty. Review: `.rpi-tracking/reviews/2026-12-12/venue-kinds-review.md`.
- Minor findings of the page checks, not scheduled: the home tiles and the home select say «Burg & Schloss» and «Eventhalle & Saal», not the S18 labels (`home.categories.*` in the `search` catalogue); a listing filtered by kind plus another filter carries the kind page's title with its count (noindex, canonical on the kind page; `Seo\ListingMeta`); the Haupt-Art's own chip stays selectable under "Weitere Arten" (the hint and the 422 stop it); older than #59: at 390 px the x of the active chip "weitere Filter (n)" needs a horizontal scroll.

## Verification

- `make cs-fix` 0, `make lint` 0, `make test` 0 on the tree rebased onto #60: `OK (6217 tests, 70975 assertions)`, Vitest 35 files / 478 tests; `make perf-check` `OK (23 tests, 369 assertions)`.
- Sweep `grep -rnI building src templates translations .claude/rules | grep -vE "building-2|building_types|buildings|building blocks|building (its|the|a) command|VenueGeocoder"`: empty.
- `make db-migrate` on the dev database printed the eight `#59 pre:` lines and left no row of the old group; the re-keying with old data is proven by `VenueKindsMigrationTest` (10 tests). Runbook labels compared with M2's by script: identical.
- Pages in headless Chrome at 390 and 1440 px on `localhost:8003` (fresh `make db-fresh && make seed`): `/`, `/hochzeitslocations` (plain, overlay open, filtered by kind and two styles), `/hochzeitslocations/schloss` and `/hochzeitssaal`, three detail pages (one at 1440 only), the card "Merkmale" in `/admin` and `/konto`, logged in. No overflow, no console error; filter counts equal SQL; all 13 kind slugs 200, old slugs 404. By HTTP in admin and konto: four weitere Arten 422, Haupt-Art among them 422, publishing without Haupt-Art refused with the gap shown. Log: `.rpi-tracking/logs/p7-pages.md`.
- `make validate-html`: no errors on home, listing, filtered listing, kind page, detail, admin editor, konto editor. `make lighthouse` (listing, kind page, detail): 100 / 100 / 100 / 69; SEO 69 only because the dev stack sends `X-Robots-Tag: noindex` (`is-crawlable` is the one failing audit).
- Review (2026-12-12): 0 critical, 0 major, 17 minor. Both migration orders run (M1, #60's, M2 on a fresh database; #60's before M1), `down()` and `up()` again; M2 on 11 hand-made venues re-keyed as designed, an unknown code aborts; the runbook's count query run before M1 equals M2's log lines; pages again at exact 390 and 1440 px.
- Pending human verification: Lighthouse SEO ≥ 95 on the prod-mode stack (`make perf-lighthouse`); a keyboard-only walk through the overlay and the editor card; the look on a real phone with real photos; the production pre-counts of the runbook.
