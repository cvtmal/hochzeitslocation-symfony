# #96 venue-contact-extras — outcome (2026-12-31)

## Delivered

A venue has five more facts (GH-43, S27): a note to our team, a salutation for the contact person, a free name for its kind, further languages, and one photo of the hosts. Staff and managers edit them on the cards where they belong; the note is written only in `/konto` and read by staff on the venue and in `/admin/pruefung`. The profile and its Markdown twin show the free kind in place of «Besondere Location» and the further languages after the fixed ones; the profile shows the hosts' photo beside the contact for every package. The content folder, the import and the demo data know the fields.

## Interfaces

- **Columns** (`Version20261231183330`, additive): `venues.contact_salutation` (`ms`, `mr`), `venues.team_note`, `venues.hosts_photo` (JSON: id, size, variants), `venues.hosts_photo_original`; `venue_translations.custom_kind` (60), `.languages_other` (120).
- **Commands**: new `ChangeVenueTeamNote`, `ReplaceVenueHostsPhoto`, `RemoveVenueHostsPhoto`; new optional arguments on `ChangeVenueContact` (salutation), `ChangeVenueTerms` (`customKinds`), `ChangeVenueWeddingFacts` (`languagesOther`).
- **Read models**: `VenueDetail::$customKind`, `$hostsPhoto`, `showsContactSection()`; `DetailWedding::$languagesOther`; `VenueEdit` has all five; `PendingSubmissionRow::$teamNote`. `Picture::fromStored()` reads the JSON column.
- **Routes**: `admin_locations_hosts_photo` and `portal_location_hosts_photo` (`…/gastgeber-foto`), each with `_remove` (`…/entfernen`).
- **Forms**: `Cms\Form\HostsPhotoForms`, `HostsPhotoType`, `VenueLocaleTermsType`; `Portal\Form\VenueTeamNoteType`; `LocationCard::TeamNote`.
- **Templates**: `templates/admin/cms/venue/_hosts_photo.html.twig`, `templates/portal/location/_card_team_note.html.twig`.
- **Content folder**: `contact.salutation`, `contact.hosts_photo` (a file in `hosts/`), `translations.<locale>.custom_kind`, `.languages_other`. `VERSION` stays 1; hashes of existing folders do not change.
- **Demo data**: `DemoStory::createContactExtras()`, `DemoMedia::hosts()`. Venue 35 (`alpstube-buchenrain`) has all five; venue 5 (`waldhaus-buchenrain`) is Gratis with a photo and no contact person. No env variable, no package.

## How to use it

- The hosts screen of the entry flow (#104): `HostsPhotoForms::upload()`, `removal()`, `save()`, `remove()`, `refuse()`; the controller renders its own page with 422 when a file is refused.
- The two commands #97 also uses (`ChangeVenueTerms`, `ChangeVenueWeddingFacts`) can be called as before; an argument left out keeps the stored value.
- Rules: `.claude/rules/module-venues.md` (Data, Package gate, Photos and files, Content import), `module-cms.md`, `module-portal.md`.

## Decisions

- **A key that is absent from a content folder keeps the stored value, null clears it**: the existing folders do not know the fields, and an import must not wipe what a manager wrote.
- **The hosts' photo is a column, no `VenuePhoto`**: gallery, photo limit and order stay as they are.
- **A free kind with another Haupt-Art is refused** in the form, the handler and the folder; changing the Haupt-Art without a free kind clears a stored one.
- **Further languages follow the languages' package gate**: hidden on Gratis, stored for every package.
- **The salutation is never public.** No mail uses it yet.
- **On Gratis «Kontakt» shows the photo with «Deine Gastgeber»**, without name and contact buttons.
- **«Entfernen» asks no question**: one photo, uploaded again in seconds.
- **The same file uploaded again writes nothing.**

## Deviations

- `VenueFactory` has no new state: neither the story nor a test would call it (S25). Tests use `DetailVenues::withContactExtras()` and `withHostsPhoto()`.
- `Picture::fromStored()` and `HostsPhotoForms` are not in the plan; they keep one copy of what both editors and both read models need.
- Found in the browser and fixed: a long note stretched the review table to 6,800 px, because list cells do not wrap. It now wraps (`.table__note`, `assets/styles/admin/_table.scss`).
- After the rebase onto #97: the entry flow's screen «Art» was refused for a location with a free kind; `EntryKindData::cards()` now drops the free kind when the new Haupt-Art is not «Besondere Location» (`EntrySaverTest`).
- The import's line "Photos: +n -n" does not count the hosts' photo.

## Carried forward

- `app:media:regenerate` does not cover the hosts' photo, as with author photos: not scheduled.
- `docs/product.md` does not name the five fields yet: product owner.
- The entry flow asks for these fields with #97 and #104.

## Verification

- `make lint` and `make admin-test`: green. PHPUnit locally by touched class only (L-11): 1372 tests after `main` was merged in, green. The full suite was green in the pull request's CI at 5fc55522; the run on the merged branch decides.
- The migration's `down()` and `up()` ran on a copy of the seeded database: the schema is the same afterwards.
- `make db-fresh && make seed`: twelve venues with a hosts' photo, all three packages.
- Headless Chrome at 390 and 1440 px: the profiles of venues 35 and 5, `/admin/locations/35`, `/konto/locations/35`, `/admin/pruefung?tab=neu` with a submitted location. No horizontal scroll of the page; the review table scrolls inside its card at 390 px.
- Actions, back office at 1440 px (venue 55), `/konto` at 390 px (venue 35): each text saved and still there after a reload; a free kind with Haupt-Art «Villa» answers 422 with its sentence; photo replaced, removed, uploaded again; a file that is no picture answers 422 at the card. The note was in neither the profile nor the twin.
- The review did the same actions at the other width (back office 390 px, `/konto` 1440 px) and the entry flow's screen «Art» at 390 px: «Besondere Location» keeps the free kind, «Villa» saves and clears it.
- `make validate-html`: no errors on the profile and both editors. Lighthouse on the profile, dev stack: 98 / 100 / 100, SEO 69.
- **Pending for a person:** a look on a real phone, with a real photo of people in the round crop.
