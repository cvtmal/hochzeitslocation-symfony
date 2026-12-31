<?php

declare(strict_types=1);

namespace App\Venues\Exception;

use App\Shared\Exception\DomainException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

/**
 * A venue rule a CMS save broke (#24, #25). The message is a key of the `cms` catalogue, with
 * `parameters` for it. `field` names the form field the error belongs to (`slug`, `town`,
 * `lat`); null means the whole form.
 */
final class VenueRuleViolation extends DomainException
{
    /**
     * @param array<string, int|string> $parameters
     * @param list<string>              $missing    what a publish lacks: `summary`, `main_kind`, `photo`
     */
    private function __construct(
        string $translationKey,
        public readonly ?string $field = null,
        public readonly array $parameters = [],
        public readonly array $missing = [],
    ) {
        parent::__construct($translationKey);
    }

    public static function slugTaken(): self
    {
        return new self('venue.error.slug_taken', 'slug');
    }

    public static function slugWithoutLetters(): self
    {
        return new self('venue.error.slug_without_letters', 'slug');
    }

    public static function unknownTown(): self
    {
        return new self('venue.error.unknown_town', 'town');
    }

    public static function ambiguousTown(): self
    {
        return new self('venue.error.ambiguous_town', 'town');
    }

    public static function townCentreNeedsTown(): self
    {
        return new self('venue.error.town_centre_needs_town', 'town');
    }

    public static function coordinatesRequired(): self
    {
        return new self('venue.error.coordinates_required', 'lat');
    }

    /**
     * @param list<string> $missing `summary`, `main_kind`, `photo`
     */
    public static function notPublishable(array $missing): self
    {
        return new self('venue.error.not_publishable', null, ['count' => \count($missing)], $missing);
    }

    public static function stillPublished(): self
    {
        return new self('venue.error.still_published');
    }

    public static function tooManyPhotos(): self
    {
        return new self('venue.error.too_many_photos', 'file');
    }

    /**
     * More than three weitere Arten (S18): the Haupt-Art is not one of them.
     */
    public static function tooManyKinds(): self
    {
        return new self('venue.error.too_many_kinds', 'kind');
    }

    /**
     * The Haupt-Art is `venues.main_kind`; it is never also a weitere Art (S18).
     */
    public static function mainKindAmongKinds(): self
    {
        return new self('venue.error.main_kind_among_kinds', 'kind');
    }

    /**
     * A published venue keeps its Haupt-Art: the publication rule (`VenuePublishGaps`) holds after publication too.
     */
    public static function mainKindRequired(): self
    {
        return new self('venue.error.main_kind_required', 'mainKind');
    }

    /**
     * A free kind (#96) names the Haupt-Art `special` and goes with no other.
     */
    public static function customKindNeedsSpecial(): self
    {
        return new self('venue.error.custom_kind_needs_special', 'mainKind');
    }

    /**
     * The PDF is already one of the venue's documents (#25: same bytes, same path).
     */
    public static function documentAlreadyUploaded(): self
    {
        return new self('documents.error.already_uploaded', 'file');
    }

    /**
     * A document needs a title in the default locale (#25).
     */
    public static function documentTitleRequired(string $defaultLocale): self
    {
        return new self('documents.error.title_required', 'titles.'.$defaultLocale);
    }

    /**
     * A room needs a name in the default locale (#25).
     */
    public static function roomNameRequired(string $defaultLocale): self
    {
        return new self('rooms.error.name_required', 'names.'.$defaultLocale);
    }

    /**
     * The region is not marked as one that may be stated by hand (#60), or does not exist.
     */
    public static function regionNotStatable(): self
    {
        return new self('venue.error.region_not_statable', 'stated');
    }

    /**
     * The chosen primary region is none of the venue's regions (#60), or a lock came without a choice.
     */
    public static function primaryRegionNotAssigned(): self
    {
        return new self('venue.error.primary_region_not_assigned', 'primary');
    }

    /**
     * Saalmiete «bis» without «von», or below it (#70, chk_venues_room_rent_range).
     */
    public static function roomRentRange(): self
    {
        return new self('venue.error.room_rent_range', 'roomRentTo');
    }

    /**
     * The video link is not a YouTube or Vimeo video (#70, VideoLink).
     */
    public static function videoHost(): self
    {
        return new self('venue.error.video_host', 'videoUrl');
    }

    /**
     * More than 20 Hochzeitspakete (#70, chk_venue_wedding_packages_position).
     */
    public static function tooManyWeddingPackages(): self
    {
        return new self('venue.error.too_many_wedding_packages', 'packages');
    }

    /**
     * More than 30 Partner-Dienstleister (#70, chk_venue_partners_position).
     */
    public static function tooManyPartners(): self
    {
        return new self('venue.error.too_many_partners', 'partners');
    }

    /**
     * A Hochzeitspaket without title, price or price unit (#70, plan P3).
     */
    public static function weddingPackageIncomplete(): self
    {
        return new self('venue.error.wedding_package_incomplete', 'packages');
    }

    /**
     * A Partner-Dienstleister without category or name (#70, plan P3).
     */
    public static function partnerIncomplete(): self
    {
        return new self('venue.error.partner_incomplete', 'partners');
    }

    /**
     * More than 20 «Häufige Fragen» (#83, chk_venue_faq_entries_position).
     */
    public static function tooManyFaqEntries(): self
    {
        return new self('venue.error.too_many_faq_entries', 'entries');
    }

    /**
     * A question without answer, an answer without question, or a text longer than its column (#83).
     */
    public static function faqEntryIncomplete(): self
    {
        return new self('venue.error.faq_entry_incomplete', 'entries');
    }

    /**
     * An offer whose first day is after its last (#79, chk_venues_offer_period).
     */
    public static function offerPeriod(): self
    {
        return new self('venue.error.offer_period', 'offerUntil');
    }

    /**
     * «Parkplätze gratis» ticked without the parking tick or a number of spaces (#83, P-8).
     */
    public static function parkingFreeWithoutParking(): self
    {
        return new self('venue.error.parking_free_without_parking', 'parkingFree');
    }

    /**
     * More than one «Nutzung» (#83, P-10): it is a single choice (uk_venue_terms_venue_id_usage).
     */
    public static function moreThanOneUsage(): self
    {
        return new self('venue.error.more_than_one_usage', 'usage');
    }

    public static function capacityRange(): self
    {
        return new self('venue.error.capacity_range', 'capacityMax');
    }

    public static function capacityIdealIncomplete(string $emptyField): self
    {
        return new self('venue.error.capacity_ideal_incomplete', $emptyField);
    }

    public static function capacityIdealRange(): self
    {
        return new self('venue.error.capacity_ideal_range', 'capacityIdealMax');
    }

    public static function capacityIdealOutside(string $field): self
    {
        return new self('venue.error.capacity_ideal_outside', $field);
    }

    /**
     * The bus wraps what a handler throws. Returns the rule violation inside, or rethrows the original.
     */
    public static function unwrap(HandlerFailedException $failure): self
    {
        foreach ($failure->getWrappedExceptions(self::class) as $violation) {
            return $violation;
        }

        throw $failure;
    }

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        return [
            self::slugTaken(),
            self::slugWithoutLetters(),
            self::unknownTown(),
            self::ambiguousTown(),
            self::townCentreNeedsTown(),
            self::coordinatesRequired(),
            self::notPublishable(['summary']),
            self::stillPublished(),
            self::tooManyPhotos(),
            self::tooManyKinds(),
            self::mainKindAmongKinds(),
            self::mainKindRequired(),
            self::customKindNeedsSpecial(),
            self::documentAlreadyUploaded(),
            self::documentTitleRequired('de'),
            self::roomNameRequired('de'),
            self::regionNotStatable(),
            self::primaryRegionNotAssigned(),
            self::roomRentRange(),
            self::videoHost(),
            self::tooManyWeddingPackages(),
            self::tooManyPartners(),
            self::weddingPackageIncomplete(),
            self::partnerIncomplete(),
            self::tooManyFaqEntries(),
            self::faqEntryIncomplete(),
            self::offerPeriod(),
            self::parkingFreeWithoutParking(),
            self::moreThanOneUsage(),
            self::capacityRange(),
            self::capacityIdealIncomplete('capacityIdealMax'),
            self::capacityIdealRange(),
            self::capacityIdealOutside('capacityIdealMin'),
        ];
    }

    public function translationKey(): string
    {
        return $this->getMessage();
    }
}
