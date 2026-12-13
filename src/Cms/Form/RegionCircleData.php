<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A stored circle of the region editor (#76). Label and centre are carried as loaded and
 * are not in the form; staff change the radius or tick "entfernen".
 */
final class RegionCircleData
{
    #[Assert\Positive(message: 'cms.region.km.range')]
    #[Assert\LessThanOrEqual(value: RegionData::MAX_KM, message: 'cms.region.km.range')]
    public ?float $km = null;

    public bool $remove = false;

    public function __construct(
        public string $label = '',
        public float $lat = 0.0,
        public float $lng = 0.0,
    ) {
    }

    /**
     * @param array{label: string, lat: float, lng: float, km: int|float} $circle
     */
    public static function of(array $circle): self
    {
        $data = new self($circle['label'], $circle['lat'], $circle['lng']);
        $data->km = (float) $circle['km'];

        return $data;
    }

    #[Assert\Callback]
    public function validateKm(ExecutionContextInterface $context): void
    {
        if (!$this->remove && null === $this->km) {
            $context->buildViolation('cms.region.km.required')->atPath('km')->addViolation();
        }
    }
}
