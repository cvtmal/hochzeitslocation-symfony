# #89 meta-description — outcome (2026-12-31)

## Delivered

A venue without a stored meta description gets one sentence built from its facts by the fixed pattern of R-62, 120 to 155 characters long where its facts and short text allow it. Meta description, `og:description`, `twitter:description` and the venue's JSON-LD carry the same text; a stored text wins everywhere. `/konto` no longer shows the field, neither in the editor nor in the wizard's step `texte`, and a save there keeps the stored value. The back office keeps the field, with a new help sentence. No migration, no new package.

## Interfaces

- `Venues\ReadModel\VenueSnippetFactsQuery::for(string $venueId): VenueSnippetFacts`: `freeCeremony`, `outdoors`, `overnight`, `garden`, and one region (`regionSlug`, `regionName`, `regionIsLake`).
- `Seo\VenueDescription::build(VenueDescriptionFacts): string`; `Seo\ValueObject\VenueDescriptionFacts::fromDetail(VenueDetail, VenueSnippetFacts)`.
- `Seo\MetaDescription::fit(string $text, int $minSentence = 70)`.
- `Seo\ValueObject\VenueFacts::fromDetail(VenueDetail, string $url, string $description, array $imageUrls)`: `description` is the finished text.
- Form option `staff` (default true) on `Cms\Form\VenueTextsType` and `VenueLocaleTextsType`.
- Catalogue keys: `term.kind_singular.*` (13), `term.setting_locative.*` (6) in `venues`; `venue.description.*` in `seo`.

## How to use it

- A new stated region that is no lake needs a phrase `venue.description.region.<slug>`; without one the sentence uses the main Lage. A lake needs nothing.
- A new kind or Lage needs its key in `term.kind_singular` or `term.setting_locative`; `TaxonomyTermsTest` fails without it.
- A flow screen that reuses the texts card (#97, #100) passes `staff: false`, as `Portal\Form\LocationForms` does.

## Decisions

- **The Lage is the main Lage, never the tick «Am See» (CTO, W-1).** The canton rule ticks «Am See» for mountain venues too, and S14 forbids inferred facts. A named lake still wins over the main Lage, because the region comes first. Undo: read `setting.lake` in the query and prefer it over `mountains`.
- **A region counts only when stated or when its own list names the town.** A match by canton or circle would claim «am Vierwaldstättersee» for the town of Zug. Undo: the region join of the query.
- **The query runs only without a stored text**, once per page (`SeoExtension` keeps the facts in a `WeakMap`).
- **Fill-up:** the short text follows the Abschluss; when both do not fit, the Abschluss goes and the short text is cut at a sentence or word.

## Deviations

- The plan's flag `lake` in the read model and its test row are gone with W-1: nothing would read it.
- `TaxonomyTermsTest` treats the two new key groups as forms of `kind` and `setting`, because they have no rows of their own.
- `VenueDetailControllerTest` changed too; the plan did not list it.

## Carried forward

- No region «Thunersee» exists, so the example of R-62 is a unit test only. Staff can add it as a lake that can be stated (not scheduled).
- A venue with few facts and a very short short text stays under 120 characters: there is nothing left to add (not scheduled).
- `docs/product.md` (product owner): `/konto` has no meta description any more.

## Verification

- `make cs-fix`, `make lint`, `make perf-check`, `make admin-test`: pass. `make test`: one full PHPUnit run, 8374 tests, 1 failure: `VenueDetailControllerTest` still expected the short text as description. Corrected, and that file passes (41 tests); the full suite was not run again after it, `harness land` does.
- `curl` on :8004: 25 demo venues with the stored text cleared by SQL in the lane's database show 120 to 155 characters, the same in meta, `og:description` and JSON-LD; two with a stored text show that text.
- Looked at in headless Chrome at 390 and 1440 px: the texts card in the back office has the field with the new help sentence; the editor under `/konto` and the wizard's step `texte` do not have it; no overflow. That a save keeps the value: application tests.
- `make validate-html`: detail page and `/konto/locations/1` (`PORTAL=1`) pass. The seed gives the dev manager no location: add a row to `portal_venue_access` first.
- `make lighthouse`: detail page performance 91 on the dev server, accessibility 100, best practices 100, SEO 69 (only `is-crawlable`, the dev server's `noindex`); `/konto/locations/1` accessibility 97.
- Pending for a human: nothing.
