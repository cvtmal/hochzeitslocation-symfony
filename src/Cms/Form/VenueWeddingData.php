<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Cms\ValueObject\TriState;
use App\Venues\Command\ChangeVenueWeddingFacts;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\TermGroup;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Hochzeit (#31's facts, D17): standing capacity, party rules, the two texts per locale that has a row
 * (the handler writes no other), and the wedding term groups (#79: table_shape, rules, service joined
 * them). #79 also added «Sperrstunde verlängerbar» (a `TriState`; «Ja» needs the curfew on «Ja», and the
 * venue keeps any answer only while it has a curfew) and «Hotel in der Nähe» in km, a decimal string with
 * the rules of the Adresse card's distances.
 *
 * #83: the catering, the corkage in whole francs (Rappen in the command), the rooms to sleep in, the
 * parking spaces and «Parkplätze gratis» (P-8); the handler ticks amenity.corkage, .overnight or .parking
 * when its number is given and refuses «gratis» without the parking tick. The usage is one code (P-10):
 * `$usage` is the radio's `?string`, `terms` holds the other groups, and `toCommand()` joins them back into
 * a list. The seated capacity, the capacity note and the opening hours are gone, and so is the vendor group.
 */
final class VenueWeddingData implements VenueCardData
{
    use CarriesLoadedAt;

    /** The groups this card owns, the same as `ChangeVenueWeddingFactsHandler::GROUPS` (pinned by a test). */
    public const array GROUPS = [
        TermGroup::Ceremony,
        TermGroup::Amenity,
        TermGroup::Dining,
        TermGroup::Usage,
        TermGroup::Language,
        TermGroup::TableShape,
        TermGroup::Rules,
        TermGroup::Service,
    ];

    /** The `dining` codes the button «Alles möglich» ticks (#90). The button itself is never stored. */
    public const array DIET_CODES = ['vegetarian', 'vegan', 'gluten_free', 'lactose_free', 'allergy_friendly', 'halal', 'kosher', 'organic', 'diabetic', 'no_pork'];

    #[Assert\Range(notInRangeMessage: 'cms.venue.capacity.range', min: 1, max: 50000)]
    public ?int $capacityStanding = null;

    public ?PartyAllowed $party = null;

    #[Assert\NotNull(message: 'cms.venue.choice.required')]
    public ?TriState $hasCurfew = TriState::Unknown;

    /** `H:i` */
    public ?string $curfewAt = null;

    #[Assert\NotNull(message: 'cms.venue.choice.required')]
    public ?TriState $curfewExtendable = TriState::Unknown;

    #[Assert\Sequentially(constraints: [
        new Assert\Regex(pattern: '/\A\d{1,3}(\.\d)?\z/', message: 'cms.venue.km.format', normalizer: 'mb_scrub'),
        new Assert\Range(notInRangeMessage: 'cms.venue.km.range', min: 0, max: 500),
    ])]
    public ?string $hotelNearbyKm = null;

    public ?Catering $catering = null;

    /** Whole francs per bottle; chk_venues_corkage allows up to 1'000'000'000 Rappen. */
    #[Assert\Range(notInRangeMessage: 'cms.venue.price.range', min: 0, max: VenuePricesData::MAX_FRANCS)]
    public ?int $corkageChf = null;

    /** chk_venues_overnight_rooms */
    #[Assert\Range(notInRangeMessage: 'cms.venue.capacity.range', min: 1, max: 5000)]
    public ?int $overnightRooms = null;

    /** chk_venues_parking_spaces */
    #[Assert\Range(notInRangeMessage: 'cms.venue.capacity.range', min: 1, max: 100000)]
    public ?int $parkingSpaces = null;

    /** «Parkplätze gratis»: Ja / Nein / Keine Angabe, because the profile shows «Kostenpflichtig» for a stored false. */
    #[Assert\NotNull(message: 'cms.venue.choice.required')]
    public ?TriState $parkingFree = TriState::Unknown;

    /** The one usage code (P-10), null for «Keine Angabe». */
    public ?string $usage = null;

    /** @var array<string, VenueLocaleWeddingData> */
    #[Assert\Valid]
    public array $texts = [];

    /** @var array<string, list<string>> TermGroup value → selected codes, every group of GROUPS but usage */
    public array $terms = [];

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        $data->capacityStanding = $edit->capacityStanding;
        $data->party = $edit->party;
        $data->hasCurfew = TriState::fromBool($edit->hasCurfew);
        $data->curfewAt = $edit->curfewAt;
        $data->curfewExtendable = TriState::fromBool($edit->curfewExtendable);
        $data->hotelNearbyKm = $edit->hotelNearbyKm;
        $data->catering = $edit->catering;
        $data->corkageChf = VenuePricesData::francs($edit->corkageRappen);
        $data->overnightRooms = $edit->overnightRooms;
        $data->parkingSpaces = $edit->parkingSpaces;
        $data->parkingFree = TriState::fromBool($edit->parkingFree);
        $data->usage = $edit->terms[TermGroup::Usage->value][0] ?? null;
        foreach ($edit->translations as $locale => $translation) {
            $data->texts[$locale] = VenueLocaleWeddingData::from($translation);
        }
        foreach (self::GROUPS as $group) {
            if (TermGroup::Usage !== $group) {
                $data->terms[$group->value] = $edit->terms[$group->value] ?? [];
            }
        }

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenueWeddingFacts
    {
        return new ChangeVenueWeddingFacts(
            $venueNumber,
            $this->token(),
            $changedFields,
            $this->capacityStanding,
            $this->party,
            ($this->hasCurfew ?? TriState::Unknown)->toBool(),
            $this->curfewAt,
            array_map(static fn (VenueLocaleWeddingData $texts): array => $texts->toArray(), $this->texts),
            [TermGroup::Usage->value => null === $this->usage ? [] : [$this->usage]] + $this->terms,
            ($this->curfewExtendable ?? TriState::Unknown)->toBool(),
            $this->hotelNearbyKm,
            $this->catering,
            VenuePricesData::rappen($this->corkageChf),
            $this->overnightRooms,
            $this->parkingSpaces,
            ($this->parkingFree ?? TriState::Unknown)->toBool(),
        );
    }

    #[Assert\Callback]
    public function validateRules(ExecutionContextInterface $context): void
    {
        if (null !== $this->curfewAt && TriState::Yes !== $this->hasCurfew) {
            $context->buildViolation('cms.venue.curfew.needs_yes')->atPath('curfewAt')->addViolation();
        }
        if (TriState::Yes === $this->curfewExtendable && TriState::Yes !== $this->hasCurfew) {
            $context->buildViolation('cms.venue.curfew.extendable_needs_yes')->atPath('curfewExtendable')->addViolation();
        }
    }
}
