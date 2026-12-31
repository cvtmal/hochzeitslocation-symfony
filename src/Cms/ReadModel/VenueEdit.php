<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Media\ValueObject\Picture;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\VenueKind;

/**
 * Every card's values of the venue editor, read in one statement with `loadedAt`, so the stale token and
 * the values a form starts from belong together.
 *
 * - `loadedAt` is `EXTRACT(EPOCH FROM updated_at)::bigint` as a string, read from the database because
 *   `updated_at` is `TIMESTAMP(0)` and rounds what PHP set (Probe 7); `VenueEditing::open()` compares it.
 * - Decimals and coordinates are strings as Postgres prints them (`'0.9'`, `'47.3769'`), so an idle save
 *   sends back exactly what was loaded (P5). `curfewAt` is `H:i`.
 * - `town` is "8706 Meilen" (`TownText::format()`), null without a town. `cantonCode` is the stored one,
 *   which is the town's when there is a town.
 * - `coordinatesFromTown` (L1): the coordinates are the town centre ("Ortsmitte übernehmen"), so the public
 *   page shows no map; `townCentreHint()` names the town for the editor's hint.
 * - `stationManual`, `highwayManual`, `airportManual` (#85): the distance pair was set by hand, so the
 *   computation from the coordinates leaves it alone.
 * - `terms` has a key for every `TermGroup` (codes in `position` order, `[]` when none); `mainTerms` holds
 *   the main code of a group that has one (setting). `mainKind` is the
 *   Haupt-Art (`venues.main_kind`, #59), null while a draft has none; `aperoLocation` is `venues.apero_location`.
 * - `translations` is keyed by locale and holds only the rows that exist.
 * - `googlePlaceId` and `googleRatingHidden` (#53) are the card "Google-Bewertung"; the switch is only true with an ID.
 * - `regions` (#60) are the venue's `venue_regions` rows by region name, the card "Regionen"; `[]` when none.
 * - `curfewExtendable` and `hotelNearbyKm` (#79, a decimal string like the distances) belong to the card
 *   "Hochzeit", `externalCatererFeeRappen` (#79) to "Preise", `legalName` and `billingAddress` (#79, internal)
 *   to "Rechnung", `offerFrom` and `offerUntil` (#79, `Y-m-d`) with each translation's `offerText` to "Angebot".
 * - #83: `catering`, `corkageRappen`, `overnightRooms`, `parkingSpaces` and `parkingFree` belong to "Hochzeit";
 *   the seated capacity, the FAQ card's `ownCatering` and the venue's `daylight` (now per room) are gone.
 * - Prices (#70) are Rappen, null when not set; `videoUrl` is the canonical link `VideoLink::url()` stored.
 *   `weddingPackages` and `partners` are the venue's rows in `position` order, `[]` when none.
 * - `faqEntries` (#83) are the venue's «Häufige Fragen» in `position` order, `[]` when none.
 */
final readonly class VenueEdit
{
    public const string MISSING_SUMMARY = 'summary';
    public const string MISSING_MAIN_KIND = 'main_kind';
    public const string MISSING_PHOTO = 'photo';

    /**
     * @param array<string, VenueEditTranslation> $translations
     * @param array<string, list<string>>         $terms
     * @param array<string, string>               $mainTerms
     * @param list<VenueEditRegion>               $regions
     * @param list<VenueEditWeddingPackage>       $weddingPackages
     * @param list<VenueEditPartner>              $partners
     * @param list<VenueEditFaqEntry>             $faqEntries
     */
    public function __construct(
        public VenueHeader $header,
        public string $loadedAt,
        public ?int $capacityMin,
        public ?int $capacityIdealMin,
        public ?int $capacityIdealMax,
        public int $capacityMax,
        public ?string $town,
        public ?string $cantonCode,
        public ?string $lat,
        public ?string $lng,
        public bool $coordinatesFromTown,
        public ?string $stationKm,
        public ?string $stationName,
        public ?string $highwayKm,
        public ?string $highwayName,
        public ?string $airportKm,
        public ?string $airportName,
        public bool $stationManual,
        public bool $highwayManual,
        public bool $airportManual,
        public ?string $phone,
        public ?string $inquiryEmail,
        public ?string $website,
        public ?string $contactPerson,
        public ?string $instagram,
        public ?ContactSalutation $contactSalutation,
        public ?PriceLevel $priceLevel,
        public ?int $capacityStanding,
        public ?PartyAllowed $party,
        public ?bool $hasCurfew,
        public ?string $curfewAt,
        public ?bool $curfewExtendable,
        public ?string $hotelNearbyKm,
        public ?Catering $catering,
        public ?int $corkageRappen,
        public ?int $overnightRooms,
        public ?int $parkingSpaces,
        public ?bool $parkingFree,
        public array $translations,
        public array $terms,
        public array $mainTerms,
        public ?VenueKind $mainKind,
        public bool $aperoLocation,
        public int $galleryPhotoCount,
        public ?string $googlePlaceId,
        public bool $googleRatingHidden,
        public array $regions,
        public ?int $roomRentFromRappen,
        public ?int $roomRentToRappen,
        public ?int $menuFromRappen,
        public ?int $minimumSpendRappen,
        public ?int $externalCatererFeeRappen,
        public ?string $legalName,
        public ?string $billingAddress,
        /** The manager's note to our team (#96): internal, written in /konto only. */
        public ?string $teamNote,
        /** The one photo of the hosts (#96); its alt is empty, the card's title names it. */
        public ?Picture $hostsPhoto,
        public ?string $offerFrom,
        public ?string $offerUntil,
        public ?string $videoUrl,
        public array $weddingPackages,
        public array $partners,
        public array $faqEntries,
    ) {
    }

    public function number(): int
    {
        return $this->header->number;
    }

    public function translation(string $locale): ?VenueEditTranslation
    {
        return $this->translations[$locale] ?? null;
    }

    /**
     * The town of the editor's hint under the coordinates, null when they were typed.
     */
    public function townCentreHint(): ?string
    {
        return $this->coordinatesFromTown ? $this->header->place->townName : null;
    }

    /**
     * What `PublishVenue` would refuse, as its codes and in its order: a summary in the default locale
     * (`btrim` strips spaces only, so does this), a Haupt-Art, a gallery photo (a room's does not count).
     *
     * @return list<string>
     */
    public function missingForPublish(string $defaultLocale): array
    {
        $missing = [];
        if ('' === trim($this->translation($defaultLocale)->summary ?? '', ' ')) {
            $missing[] = self::MISSING_SUMMARY;
        }
        if (null === $this->mainKind) {
            $missing[] = self::MISSING_MAIN_KIND;
        }
        if (0 === $this->galleryPhotoCount) {
            $missing[] = self::MISSING_PHOTO;
        }

        return $missing;
    }
}
