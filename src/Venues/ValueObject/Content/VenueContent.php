<?php

declare(strict_types=1);

namespace App\Venues\ValueObject\Content;

use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;

/**
 * One validated content folder (venue.yaml and its files), as ContentReader read it.
 * Decimals are strings in the entities' format ('0.9', '6.50').
 *
 * Prices are in Rappen (the file has whole CHF); `videoUrl` is VideoLink's canonical URL (#70).
 * The #79 fields (curfew extension, external caterer fee, hotel distance, billing, offer period and
 * text) are null when the file leaves them out, and the import then clears them.
 *
 * The #83 fields (catering, corkage, rooms to sleep in, parking spaces and whether parking is
 * free) are null when the file leaves them out, and the import then clears them.
 *
 * `package` and `award` are null when the file has no such key (#65, D10): the import then
 * leaves an existing venue's pair alone, and a new venue is Gratis without an award.
 *
 * The #96 values (salutation, hosts' photo, custom kind, further languages) come with a `states…`
 * flag: a key the file leaves out keeps the stored value, null clears it.
 */
final readonly class VenueContent
{
    /**
     * @param array<string, list<string>>                                                                                                                                                                                                                                                                                                                                $terms           codes by TermGroup value; `kind` holds the further kinds, never the main kind
     * @param array<string, string>                                                                                                                                                                                                                                                                                                                                      $mainTerms       code by TermGroup value
     * @param array<string, array{summary: string, description: ?string, metaDescription: ?string, parkingText: ?string, ambience: ?string, partyNote: ?string, region: ?string, answerUnique: ?string, answerPhotoSpot: ?string, answerTip: ?string, offer: ?string, customKind: ?string, statesCustomKind: bool, languagesOther: ?string, statesLanguagesOther: bool}> $translations    by locale
     * @param list<PhotoContent>                                                                                                                                                                                                                                                                                                                                         $photos          gallery photos
     * @param list<RoomContent>                                                                                                                                                                                                                                                                                                                                          $rooms
     * @param list<WeddingPackageContent>                                                                                                                                                                                                                                                                                                                                $weddingPackages
     * @param list<PartnerContent>                                                                                                                                                                                                                                                                                                                                       $partners
     * @param list<FaqEntryContent>                                                                                                                                                                                                                                                                                                                                      $faqEntries
     * @param list<DocumentContent>                                                                                                                                                                                                                                                                                                                                      $documents
     */
    public function __construct(
        public string $key,
        public string $contentHash,
        public string $name,
        public ?Package $package,
        public ?Award $award,
        public ?VenueKind $mainKind,
        public VenueStatus $status,
        public int $capacityMax,
        public ?int $capacityMin,
        public ?int $capacityIdealMin,
        public ?int $capacityIdealMax,
        /** The folder names the ideal range, null for "none" included; without the keys the import keeps the stored one. */
        public bool $statesCapacityIdeal,
        public ?string $street,
        public ?string $zip,
        public ?string $townName,
        public ?string $cantonCode,
        public ?float $lat,
        public ?float $lng,
        public ?string $stationKm,
        public ?string $stationName,
        public ?string $highwayKm,
        public ?string $highwayName,
        public ?string $airportKm,
        public ?string $airportName,
        public ?string $phone,
        public ?string $inquiryEmail,
        public ?string $website,
        public ?string $contactPerson,
        public ?ContactSalutation $contactSalutation,
        public bool $statesContactSalutation,
        public ?PhotoContent $hostsPhoto,
        public bool $statesHostsPhoto,
        public ?PriceLevel $priceLevel,
        public ?int $roomRentFromRappen,
        public ?int $roomRentToRappen,
        public ?int $menuFromRappen,
        public ?int $minimumSpendRappen,
        public ?string $videoUrl,
        public bool $aperoLocation,
        public ?int $capacityStanding,
        public ?PartyAllowed $party,
        public ?bool $hasCurfew,
        public ?\DateTimeImmutable $curfewAt,
        public ?string $instagram,
        public ?bool $curfewExtendable,
        public ?int $externalCatererFeeRappen,
        public ?string $hotelNearbyKm,
        public ?string $legalName,
        public ?string $billingAddress,
        public ?\DateTimeImmutable $offerFrom,
        public ?\DateTimeImmutable $offerUntil,
        public ?Catering $catering,
        public ?int $corkageRappen,
        public ?int $overnightRooms,
        public ?int $parkingSpaces,
        public ?bool $parkingFree,
        public array $terms,
        public array $mainTerms,
        public array $translations,
        public array $photos,
        public array $rooms,
        public array $documents,
        public array $weddingPackages,
        public array $partners,
        public array $faqEntries,
    ) {
    }
}
