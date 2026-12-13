<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One of the three section rows of the landing editor (#76): both fields or neither. The
 * limits are SaveLandingPageHandler's.
 */
final class LandingPageSectionData
{
    #[Assert\Length(max: LandingPageData::MAX_HEADING_LENGTH, maxMessage: 'cms.landing.too_long')]
    public ?string $heading = null;

    #[Assert\Length(max: LandingPageData::MAX_TEXT_LENGTH, maxMessage: 'cms.landing.too_long')]
    public ?string $body = null;

    public static function of(?string $heading, ?string $body): self
    {
        $row = new self();
        $row->heading = $heading;
        $row->body = $body;

        return $row;
    }

    public function isEmpty(): bool
    {
        return LandingPageData::isBlank($this->heading) && LandingPageData::isBlank($this->body);
    }

    /**
     * A half-filled row names the empty field.
     */
    #[Assert\Callback]
    public function refuseHalfRow(ExecutionContextInterface $context): void
    {
        if ($this->isEmpty() || (!LandingPageData::isBlank($this->heading) && !LandingPageData::isBlank($this->body))) {
            return;
        }
        $context->buildViolation('cms.landing.section.incomplete')
            ->atPath(LandingPageData::isBlank($this->heading) ? 'heading' : 'body')
            ->addViolation();
    }
}
