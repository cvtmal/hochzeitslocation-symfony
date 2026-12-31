<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use App\Media\ValueObject\Picture;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\Term;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenuePlace;
use App\Venues\ValueObject\VideoLink;

/**
 * Everything the venue detail page (`venue_show`, DP-2 to DP-17) renders, in one locale. The
 * phone number itself is not part of it (DP-11: never in the page HTML), only `hasPhone`.
 * VenueDetailQuery has already cut it to what the venue's package shows (S19): a hidden value is
 * null, false or left out of its list here, so a template renders what it gets.
 * `coordinatesFromTown` says lat/lng are the town centre ("Ortsmitte übernehmen", #24), not
 * the venue's own point: no map pin and no geo data may claim them. `googlePlaceId` is the only
 * Google value we hold (#53); the rating itself is never read or stored, Google's element shows it.
 */
final readonly class VenueDetail
{
    /**
     * @param ?VenueKind                 $mainKind                  the Haupt-Art (S18); null only on an unpublished venue (the CMS preview)
     * @param ?string                    $customKind                the venue's own words for the Haupt-Art «Besondere Location» (#96), shown in its place in head and facts; null with any other
     * @param list<DetailFactGroup>      $factGroups                in DP-7 order, empty groups dropped; "Art" leads with the Haupt-Art
     * @param bool                       $aperoLocation             one fact line of its own, shown only when true
     * @param list<DetailDistance>       $distances                 station, highway, airport (those with a distance)
     * @param bool                       $hasPhone                  a phone number exists and the package shows contact data
     * @param bool                       $acceptsInquiries          the venue has an inquiry address; the form shows for every package
     * @param ?string                    $email                     the inquiry address as a contact link, null when the package hides contact data
     * @param list<DetailDocument>       $documents                 in position order
     * @param list<DetailRoom>           $rooms                     in position order
     * @param list<Picture>              $photos                    venue-level photos in position order
     * @param ?DetailPrices              $prices                    in whole francs; null when the package hides prices (showsPrices())
     * @param list<DetailWeddingPackage> $weddingPackages           in position order, cut to weddingPackageLimit()
     * @param bool                       $highlightsWeddingPackages the package highlights the Hochzeitspakete (Premium)
     * @param list<DetailPartner>        $partners                  in position order, cut to partnerLimit()
     * @param ?VideoLink                 $video                     null when the package hides the video (showsVideo()) or none is stored
     * @param DetailStory                $story                     the three answers; every package shows them
     * @param ?string                    $instagram                 `https://www.instagram.com/<handle>`, null when the stored value names no profile (`InstagramProfile`)
     * @param ?DetailRegion              $primaryRegion             the primary of `venue_regions`, null when the venue has no region
     * @param list<string>               $regionNames               every region's name, the primary first, then by name
     * @param ?DetailOffer               $offer                     null without a text, after its end, or when the package hides the "Standard" fields (#79, D12)
     * @param list<DetailFaqEntry>       $faqEntries                the venue's own questions in position order, empty when the package hides the FAQ (showsFaq())
     * @param bool                       $expertRecommended         a published Erfahrungsbericht is about this venue (#22); every package shows it
     * @param ?Picture                   $hostsPhoto                the one photo of the hosts (#96); every package shows it
     */
    public function __construct(
        public string $id,
        public int $number,
        public string $name,
        public Package $package,
        public ?Award $award,
        public string $slug,
        public string $summary,
        public ?string $description,
        public ?string $metaDescription,
        public ?string $street,
        public ?string $zip,
        public VenuePlace $place,
        public ?float $lat,
        public ?float $lng,
        public ?int $capacityMin,
        public int $capacityMax,
        public ?int $capacityIdealMin,
        public ?int $capacityIdealMax,
        public ?VenueKind $mainKind,
        public ?string $customKind,
        public ?Term $mainSetting,
        public array $factGroups,
        public bool $aperoLocation,
        public ?string $parkingText,
        public array $distances,
        public bool $hasPhone,
        public bool $acceptsInquiries,
        public ?string $email,
        public ?string $website,
        public ?string $contactPerson,
        public array $documents,
        public array $rooms,
        public array $photos,
        public DetailWedding $wedding,
        public ?DetailPrices $prices,
        public array $weddingPackages,
        public bool $highlightsWeddingPackages,
        public array $partners,
        public ?VideoLink $video,
        public DetailStory $story,
        public ?string $instagram,
        public bool $coordinatesFromTown,
        public ?string $googlePlaceId,
        public bool $googleRatingHidden,
        public ?DetailRegion $primaryRegion,
        public array $regionNames,
        public ?DetailOffer $offer,
        public array $faqEntries,
        public bool $expertRecommended,
        public ?Picture $hostsPhoto,
    ) {
    }

    /**
     * Whether the page shows Google's rating (#53): a place ID is set and staff have not hidden it.
     */
    public function showsGoogleRating(): bool
    {
        return null !== $this->googlePlaceId && !$this->googleRatingHidden;
    }

    /**
     * The head block's text (D13): the description, or the summary when there is none.
     */
    public function descriptionText(): string
    {
        return $this->description ?? $this->summary;
    }

    /**
     * The FAQ's daylight row (#69), derived from the rooms since #83: yes when any room has daylight,
     * no when every room says no, else unknown (null), also without rooms.
     */
    public function daylight(): ?bool
    {
        $answers = array_map(static fn (DetailRoom $room): ?bool => $room->daylight, $this->rooms);
        if (\in_array(true, $answers, true)) {
            return true;
        }

        return [] !== $answers && !\in_array(null, $answers, true) ? false : null;
    }

    public function hasFacts(): bool
    {
        return [] !== $this->factGroups || $this->aperoLocation;
    }

    /**
     * Whether the Standort section has anything to show (town, coordinates or distances).
     */
    public function hasLocation(): bool
    {
        return null !== $this->place->townName || null !== $this->lat || [] !== $this->distances;
    }

    public function hasContact(): bool
    {
        return $this->hasPhone || null !== $this->email || null !== $this->website || null !== $this->instagram || null !== $this->contactPerson;
    }

    /**
     * Whether the page has a Kontakt section: contact data, or the photo of the hosts alone (#96), as on a Gratis profile.
     */
    public function showsContactSection(): bool
    {
        return $this->hasContact() || null !== $this->hostsPhoto;
    }

    /**
     * Share-image paths of the first photos, as plain strings: Seo may not name a Media type.
     *
     * @return list<string>
     */
    public function imageUrls(int $limit): array
    {
        return array_map(
            static fn (Picture $photo): string => $photo->shareImage()->url,
            \array_slice($this->photos, 0, $limit),
        );
    }
}
