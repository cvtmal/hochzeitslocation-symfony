# #77 profile-prices-content — outcome (2026-12-13)

## Delivered
Mentor tasks T-0, T-51 (S25).
The public venue profile now shows #70's data, cut by the package (S19, R-8) in one place: the three answers ("Drei Fragen an die Location", every package), a click-to-load YouTube/Vimeo video (Premium), prices (Saalmiete, Menü, Mindestumsatz) and the Preisniveau (Standard, Premium), wedding packages (Standard 1, Premium all, highlighted) and partner service providers (Standard 3, Premium all). A Gratis profile's HTML, JSON-LD and Markdown twin hold no prices, packages, partners, video or Preisniveau. Nothing is requested from a video host before the click. JSON-LD gains `priceRange` and `makesOffer` on paid LocalBusiness nodes, the twin mirrors the new sections, the Datenschutz page names the video hosts, and the three `paketprobe-*` demo venues carry the full set.

## Interfaces
- `Venues\ReadModel\VenueDetail`: new `?DetailPrices $prices`, `list<DetailWeddingPackage> $weddingPackages`, `bool $highlightsWeddingPackages`, `list<DetailPartner> $partners`, `?VideoLink $video`, `DetailStory $story`. New `final readonly` objects `DetailPrices` (`roomRentFrom`, `roomRentTo`, `menuFrom`, `minimumSpend` in francs, `hasAny()`), `DetailWeddingPackage` (`title`, `price`, `unit`, `content`, `minGuests`), `DetailPartner` (`category`, `name`, `website`), `DetailStory` (`unique`, `photoSpot`, `tip`, `hasAny()`).
- `VenueDetailQuery::detail()`: two JSON sub-selects in the main row (query count unchanged: 3 for detail, 4 on a full page) and the gate via `Package::showsPrices()`, `weddingPackageLimit()`, `partnerLimit()`, `showsVideo()`, `highlightsWeddingPackages()`.
- `Venues\ValueObject\VideoLink::embedUrl()`: `https://www.youtube-nocookie.com/embed/<id>?autoplay=1` or `https://player.vimeo.com/video/<id>?dnt=1&autoplay=1` (the frame exists only after the click, so one click plays).
- Templates `templates/venues/detail/_{story,video,prices,wedding_packages,partners}.html.twig`; `assets/js/venue-video.js` (≈0.5 KB gzip, loaded only with a video); `assets/styles/venues/detail/_offer.scss`.
- CSP: `frame-src` of the site policy and `google_places` adds `https://www.youtube-nocookie.com https://player.vimeo.com`.
- `Seo\ValueObject\VenueFacts`: `?DetailPrices $prices = null`, `list<DetailWeddingPackage> $weddingPackages = []`; `Seo\VenueJsonLd` emits `priceRange`/`makesOffer` (LocalBusiness only).
- Strings: `venues` `detail.{story,video,prices,wedding_packages,partners}.*`; `seo` `venue.price_range.{menu,room_rent,room_rent_from}`; `shared` `legal.privacy.videos.{title,text}`.
- No route, no migration, no table change.

## How to use it
- Any new package rule: add a method to `src/Venues/ValueObject/Package.php` and apply it in `VenueDetailQuery::detail()`; templates only test for empty/null.
- The video facade pattern (`<template>` + `venue-video.js`) is reusable for any third-party frame; add the host to `frame-src` in `SecurityHeadersListener::POLICY` and `ContentSecurityPolicy::GOOGLE_PLACES_POLICY`.
- Showcase: `make db-fresh && make seed`, then `/location/paketprobe-{gratis,standard,premium}`.

## Decisions
- D1 Preisniveau follows `showsPrices()` (Gratis loses it on profile and twin). Undo: drop the `$showsPrices` argument of `wedding()`.
- D-035 (CTO) carries D1 to both cards: `search/_card` and `search/landing/_card` set `price_level = card.package.showsPrices() ? card.priceLevel : null`, so a Gratis card shows no Preisniveau tag (`CardPartialTest::test_a_gratis_card_hides_the_price_level`, `test_a_gratis_landing_card_hides_the_price_level`). Undo: print `card.priceLevel` again in both.
- D2 Video = click-to-load facade plus an always-present watch link; youtube-nocookie and Vimeo `dnt=1`; no remote poster. Play mark in CSS (the sprite has none). Undo: render only the link, drop the script and CSP hosts.
- D3 Order: story, video after the description; prices, packages after Hochzeit; partners after rooms. `_nav` unchanged.
- D4 Partner links `rel="nofollow noopener" target="_blank"`; no website = plain text.
- D5 `priceRange` (menu, room rent; never the minimum spend; >100 chars dropped) and `makesOffer` only on LocalBusiness.
- D6 CSP hosts added statically (framing only; nothing loads before the iframe exists).
- D7 Showcase data in `ProfilePackagesStory` (Big Buck Bunny `aqz-KE-bpKQ`; 3 packages, 5 partners, 3 with a website), not DemoStory/VenueFactory.
- Twin: the video line is `[Auf YouTube ansehen](<watch url>)`; price rows reuse the Hochzeit `- **Label:** value` form.
- `detail.wedding_packages.min_guests` is an ICU plural with raw `n` and formatted `count`; extra keys `detail.video.new_tab`, `detail.partners.new_tab`.

## Deviations
- D-035 tests: `WeddingFilterTest`, `NearbyHtmlBudgetTest` and `LandingHtmlBudgetTest` fixtures moved from Gratis to Standard so their Preisniveau tag still shows and the budgets keep measuring the worst case.
- The Gratis "no CHF" test removes the inquiry form's budget select first (it always lists "unter CHF 120", the couple's choice, not the venue's price).
- The video notice sits inside the loader next to the button (hidden without JS); the watch link sits below the facade and stays after the click.

## Carried forward
- The price-level filter (`price[]`) still matches Gratis venues, whose Preisniveau is now hidden everywhere (hotspot `SearchCriteria`/`ListingSql`) → #78 (filter set).
- `/konto` wizard step for prices/packages/partners → #86; vendor terms vs partner categories → #83.
- #70 minor "`VideoLink` accepts `/embed/videoseries`": `embedUrl()` would embed a playlist; harmless, not scheduled.
- Review 1 minors not fixed, not scheduled: m3 no twin test of Standard's 1/3 cut (read-model tests cover it); m4 `VenueJsonLdTest` Gratis case passes empty prices by hand (gate proven by the full-page test); m5 without JS the facade's play mark does nothing (the watch link works); m6 demo package copy "für euch" kept (venue's voice to the couple, not site wording); m7 JSON-LD offer description keeps line breaks (valid).

## Verification
- Session 1 (c77-impl-2): cs-fix, lint, perf-check 0; phpunit folders green (see `.rpi-tracking/reports/c77-impl-2.md`).
- Session 2: `make cs-fix` 0, `make lint` 0, `make test` 0 (PHPUnit OK, 7202 tests, 76451 assertions; Vitest 490 passed), `make perf-check` 0 (24 tests).
- `make db-fresh && make seed` 0; curl counts: Gratis 0 packages / 0 partners / no video; Standard 1 / 3 / none; Premium 3 highlighted / 5 / video.
- Headless Chrome over CDP, exact 390×844 and 1440×900, all three profiles: no horizontal overflow; 0 requests to youtube/ytimg/googlevideo/vimeo on load; click loads one youtube-nocookie request and focuses the iframe; keyboard Tab ×18 → Enter loads it; JS off keeps the watch link. Screenshots `.rpi-tracking/impl/ui/`, notes `.rpi-tracking/impl/phase-10.md`. Screenshot review (`.rpi-tracking/impl/phase-10-screens.md`): no blocker or major; minors: the no-JS shot shows only the page top (the no-JS state was checked on the HTML), the Premium highlighted cards are the loudest block on the page (as designed; owner taste), the dev toolbar covers part of the captures.
- Lighthouse `/location/paketprobe-premium`: Performance 98, Accessibility 100, Best Practices 100, SEO 69 (dev noindex). `make validate-html` 0 errors on `-premium` and `-gratis`.
- Session 4 (rework of review 1, c77-impl-4): new landing-card test fails on the old template and passes on the new; `make cs-fix` 0, `make lint` 0, `make test` 0 (PHPUnit OK, 7203 tests, 76468 assertions; Vitest 490 passed), `make perf-check` 0 (24 tests).
- Pending for a human: real playback on a phone, a screen-reader pass, the owner's check of the Datenschutz video text (`# TODO owner:`).
