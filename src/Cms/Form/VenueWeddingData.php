<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use App\Cms\ValueObject\TriState;
use App\Venues\Command\ChangeVenueWeddingFacts;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\TermGroup;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Hochzeit (#31's facts, D17): seated and standing capacity, party rules, the four texts per locale
 * that has a row (the handler writes no other), and the wedding term groups (#79: table_shape, rules,
 * service joined them). #79 also added «Sperrstunde verlängerbar» (a `TriState`; «Ja» needs the curfew
 * on «Ja», and the venue keeps any answer only while it has a curfew) and «Hotel in der Nähe» in km,
 * a decimal string with the rules of the Adresse card's distances.
 */
final class VenueWeddingData implements VenueCardData
{
    use CarriesLoadedAt;

    /** The groups this card owns, the same as `ChangeVenueWeddingFactsHandler::GROUPS` (pinned by a test). */
    public const array GROUPS = [
        TermGroup::Ceremony,
        TermGroup::Amenity,
        TermGroup::Dining,
        TermGroup::Vendor,
        TermGroup::Usage,
        TermGroup::Language,
        TermGroup::TableShape,
        TermGroup::Rules,
        TermGroup::Service,
    ];

    #[Assert\Range(notInRangeMessage: 'cms.venue.capacity.range', min: 1, max: 50000)]
    public ?int $capacitySeated = null;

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

    /** @var array<string, VenueLocaleWeddingData> */
    #[Assert\Valid]
    public array $texts = [];

    /** @var array<string, list<string>> TermGroup value → selected codes */
    public array $terms = [];

    public static function from(VenueEdit $edit): static
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        $data->capacitySeated = $edit->capacitySeated;
        $data->capacityStanding = $edit->capacityStanding;
        $data->party = $edit->party;
        $data->hasCurfew = TriState::fromBool($edit->hasCurfew);
        $data->curfewAt = $edit->curfewAt;
        $data->curfewExtendable = TriState::fromBool($edit->curfewExtendable);
        $data->hotelNearbyKm = $edit->hotelNearbyKm;
        foreach ($edit->translations as $locale => $translation) {
            $data->texts[$locale] = VenueLocaleWeddingData::from($translation);
        }
        foreach (self::GROUPS as $group) {
            $data->terms[$group->value] = $edit->terms[$group->value] ?? [];
        }

        return $data;
    }

    public function toCommand(int $venueNumber, VenueEdit $edit, array $changedFields): ChangeVenueWeddingFacts
    {
        return new ChangeVenueWeddingFacts(
            $venueNumber,
            $this->token(),
            $changedFields,
            $this->capacitySeated,
            $this->capacityStanding,
            $this->party,
            ($this->hasCurfew ?? TriState::Unknown)->toBool(),
            $this->curfewAt,
            array_map(static fn (VenueLocaleWeddingData $texts): array => $texts->toArray(), $this->texts),
            $this->terms,
            ($this->curfewExtendable ?? TriState::Unknown)->toBool(),
            $this->hotelNearbyKm,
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
