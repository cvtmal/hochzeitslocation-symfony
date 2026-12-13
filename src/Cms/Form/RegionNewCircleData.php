<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * An empty circle row of the region editor (#76): a town id from the town combobox and a
 * radius. The controller turns the town into the circle's label and centre. A row with only
 * one of the two is refused on the empty field.
 */
final class RegionNewCircleData
{
    public ?string $town = null;

    #[Assert\Positive(message: 'cms.region.km.range')]
    #[Assert\LessThanOrEqual(value: RegionData::MAX_KM, message: 'cms.region.km.range')]
    public ?float $km = null;

    public function isEmpty(): bool
    {
        return RegionData::isBlank($this->town) && null === $this->km;
    }

    #[Assert\Callback]
    public function validateRow(ExecutionContextInterface $context): void
    {
        if (!RegionData::isBlank($this->town) && null === $this->km) {
            $context->buildViolation('cms.region.km.required')->atPath('km')->addViolation();
        }
        if (RegionData::isBlank($this->town) && null !== $this->km) {
            $context->buildViolation('cms.region.circle.town_required')->atPath('town')->addViolation();
        }
    }
}
