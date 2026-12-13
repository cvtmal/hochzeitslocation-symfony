<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One FAQ row of the landing editor (#76): both fields or neither. The limits are
 * SaveLandingPageHandler's.
 */
final class LandingPageFaqData
{
    #[Assert\Length(max: LandingPageData::MAX_QUESTION_LENGTH, maxMessage: 'cms.landing.too_long')]
    public ?string $question = null;

    #[Assert\Length(max: LandingPageData::MAX_TEXT_LENGTH, maxMessage: 'cms.landing.too_long')]
    public ?string $answer = null;

    public static function of(?string $question, ?string $answer): self
    {
        $row = new self();
        $row->question = $question;
        $row->answer = $answer;

        return $row;
    }

    public function isEmpty(): bool
    {
        return LandingPageData::isBlank($this->question) && LandingPageData::isBlank($this->answer);
    }

    /**
     * A half-filled row names the empty field.
     */
    #[Assert\Callback]
    public function refuseHalfRow(ExecutionContextInterface $context): void
    {
        if ($this->isEmpty() || (!LandingPageData::isBlank($this->question) && !LandingPageData::isBlank($this->answer))) {
            return;
        }
        $context->buildViolation('cms.landing.faq.incomplete')
            ->atPath(LandingPageData::isBlank($this->question) ? 'question' : 'answer')
            ->addViolation();
    }
}
