# Release report · v2 plan (#58–#87)

Written by CTO-12 on 2026-12-14, when the last cycle (#86 `konto-form`, `a7912e2`) had landed. Every cycle in the overview of `docs/rpi-cycles.md` is `✅ Done`; each one's delivery is in `docs/outcomes/<nn>-<slug>.md`. Decisions: `docs/harness/DECISIONS.md` (log and Owner inbox). Nothing was deployed: deploying is the owner's.

## Before a deploy (owner)

Run the cycles' runbooks in their order; each one has count queries and states what every outcome means.

- **#83 `form-cleanup`:** take a Neon branch `pre-83-<date>` and the runbook's pre-deploy counts first; migration M1 is not additive. The next real content import undoes M1's carried values for folders that are not `cms_edited` (the runbook names the choice).
- **#85 `geo-auto`:** before the deploy save the runbook's UPDATE file (`… SET <pair>, *_manual = TRUE`) for the hand-typed distances you want to keep, and replay it after: the deploy's first `app:venues:compute-distances` replaces every pair that is not manual. Existing venues are not geocoded in bulk (swisstopo terms allow interactive use only).
- **Harness-only head:** `docs/operations.md` § CI on harness-only commits.

## Checks only a person can do

- Real phone: /ratgeber, /ueber-uns, /die-schoensten-hochzeitslocationen, /agb, /anfrage; the pin map (touch) and the `/konto` sticky save bar and leave question.
- Screen reader: the venue editor (#70), the pin map (#85), collapsed chip groups (#86).
- S11 keyboard pass over the #79 editor area index and chip groups and the #83 cards.
- A map with a real Maps key (#73); visual check of /zuerich, /hochzeitssaal, /bodensee (#75); Rich Results test after deploy (#80).

## Known gaps, not scheduled

- swisstopo: no back-off on a 403 and no log of geocoder misses; during an outage address changes fall back to the town centre without a trace (#85).
- Pin map: no live drag, no keyboard way to place a first pin, no wheel zoom (#85). A "Luftlinie" note beside the distances on the detail page (#85 computes straight-line km).
- Content import writes distances as non-manual (#85); teach `app:cms:import-page-texts` the `die_schoensten.*` blocks (#81).
- Redirect-Map row 15 (`/partner` → `/`) contradicts R-51: skip it when importing redirects.
- Every cycle's minor findings: § Carried forward of its outcome file.
