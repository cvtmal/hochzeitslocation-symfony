<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueWeddingData;
use App\Cms\ReadModel\VenueEdit;
use App\Portal\ValueObject\EntryAnswers;
use App\Venues\ValueObject\TermGroup;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The screen «Gäste»: the four guest numbers and the usage, null for «Keine Angabe». How the numbers fit each other is
 * App\Venues\CapacityRange's rule.
 */
final class EntryGuestsData implements EntryDraftData
{
    #[Assert\Range(notInRangeMessage: 'cms.venue.capacity.range', min: 1, max: 50000)]
    public ?int $capacityMin = null;

    #[Assert\Range(notInRangeMessage: 'cms.venue.capacity.range', min: 1, max: 50000)]
    public ?int $capacityIdealMin = null;

    #[Assert\Range(notInRangeMessage: 'cms.venue.capacity.range', min: 1, max: 50000)]
    public ?int $capacityIdealMax = null;

    #[Assert\Range(notInRangeMessage: 'cms.venue.capacity.range', min: 1, max: 50000)]
    public ?int $capacityMax = null;

    public ?string $usage = null;

    public bool $inVenue = false;

    public static function fromAnswers(EntryAnswers $answers): static
    {
        $data = new self();
        $data->capacityMin = $answers->capacityMin;
        $data->capacityIdealMin = $answers->capacityIdealMin;
        $data->capacityIdealMax = $answers->capacityIdealMax;
        $data->capacityMax = $answers->capacityMax;
        $data->usage = $answers->usage;

        return $data;
    }

    public static function fromVenue(VenueEdit $edit): static
    {
        $data = new self();
        $data->inVenue = true;
        $data->capacityMin = $edit->capacityMin;
        $data->capacityIdealMin = $edit->capacityIdealMin;
        $data->capacityIdealMax = $edit->capacityIdealMax;
        $data->capacityMax = $edit->capacityMax;
        $data->usage = $edit->terms[TermGroup::Usage->value][0] ?? null;

        return $data;
    }

    public function answers(): array
    {
        return [
            'capacity_min' => $this->capacityMin,
            'capacity_ideal_min' => $this->capacityIdealMin,
            'capacity_ideal_max' => $this->capacityIdealMax,
            'capacity_max' => $this->capacityMax,
            'usage' => $this->usage,
        ];
    }

    public function cards(VenueEdit $edit): array
    {
        $capacity = VenueCapacityData::from($edit);
        $capacity->capacityMin = $this->capacityMin;
        $capacity->capacityIdealMin = $this->capacityIdealMin;
        $capacity->capacityIdealMax = $this->capacityIdealMax;
        $capacity->capacityMax = $this->capacityMax;

        $wedding = VenueWeddingData::from($edit);
        $wedding->usage = $this->usage;

        return [$capacity, $wedding];
    }

    #[Assert\Callback]
    public function validateRules(ExecutionContextInterface $context): void
    {
        if ($this->inVenue && null === $this->capacityMax) {
            $context->buildViolation('portal.entry.needed')->atPath('capacityMax')->addViolation();
        }
    }
}
