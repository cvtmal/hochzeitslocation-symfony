# #94 home-tile-photos — outcome (2026-12-31)

## Delivered

Each of the 13 kind tiles of the home page ("Kategorien durchsuchen") can show a venue photo instead of its illustration (R-59, GH-24 point 8). Which photo is one configuration line per kind, by the hash of the original file, under the hero's rule: a venue-level photo of a published venue. The configuration ships empty, so the page looks as before. A kind without an entry, or whose photo is gone, keeps its illustration.

## Interfaces

- Parameter `home.tile_photos` in `config/services.yaml`: kind => SHA-256 of the original file; ships as `{}`.
- `App\Search\ReadModel\HomeTilePhotosQuery::photos(): array<string, CardPhoto>`, by kind; a kind whose photo is gone is left out. One query, none without an entry.
- `HomeController` passes `tile_photos` to `templates/search/home.html.twig`; the macro `tile` takes an optional fifth argument `photo`.
- No route, migration, style, script, translation key or package.

## How to use it

- Set or change a photo: `docs/operations.md`, "Home tile photos (#94)". It needs a commit and a deploy.
- In a test, replace the `HomeTilePhotosQuery` service before the first request; see `configureTilePhotos()` in `tests/Application/Search/HomePageTest.php`.
- Issue comment for GH-24: `docs/outcomes/comments/94-gh-24.md`. It lists all 13 kinds as open and asks Junus for the photos.

## Decisions

- Hash in configuration, no picker in the back office: the hero works the same way. Undo: revert the cycle; there is no data to clean up.
- One query for all tiles, matched to the kinds in PHP, so two kinds may share a photo.
- 360 px only (AVIF, WebP, JPEG): a tile is at most 180 px wide (just below 1024 px; 130 px at 1440 px), so this covers 2x screens.
- The venue's kind is not compared with the tile's: whoever sets the entry decides.
- The six setting tiles are unchanged; the cycle names only the kinds.
- The query-count test (22 cold, 18 warm) sets an empty map itself, so that a first real entry, which adds one query, does not turn it red.

## Deviations

None from the plan.

## Carried forward

- No photo is configured (G18, O-14): the owner or Junus names venue and photo per kind.
- `docs/product.md` could name the option (product owner).
- The review left no finding open.
- #91 changes the same template (the link to the map): on a rebase conflict keep both.

## Verification

- `HomeTilePhotosQueryTest` and `HomePageTest`: 32 tests, green. `HomeHtmlBudgetTest`: 8,791 B gzip with 13 photos, budget 61,440 B.
- Page at 390 and 1440 px, headless Chrome (the review added 1023 px: photo 180×180 px). Without an entry: 13 illustrations, same look as before the cycle. With a demo photo for `castle` (removed again): photo 81×81 and 130×130 px, `object-fit: cover`, AVIF loaded, the other 12 unchanged. No sideways scroll and no console error in any run.
- With the demo photo: `make validate-html URL=/` no errors; `make lighthouse URL=/` (mobile) performance 100, accessibility 100, best practices 100, SEO 69. The one failing SEO audit is `is-crawlable`, from the `noindex` of the dev environment.
- Keyboard: no new focusable element; the photo sits in the existing link with `tabindex="-1"`.
- `make cs-fix`, `make lint`, `make test` (8,396 tests), `make admin-test` and `make perf-check`: green.
- Pending for a human: nothing.
