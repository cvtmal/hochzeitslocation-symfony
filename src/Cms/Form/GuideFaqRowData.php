<?php

declare(strict_types=1);

namespace App\Cms\Form;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One FAQ row of the guide editor (#80), the shape of `VenuePartnerRowData`: a row with both
 * fields empty is no entry, a filled row needs question and answer, a row marked `remove` is
 * dropped unchecked. Lengths per P1.
 */
final class GuideFaqRowData
{
    public const int QUESTION_MAX = 200;
    public const int ANSWER_MAX = 5000;

    #[Assert\Range(notInRangeMessage: 'cms.venue.position.range', min: 1, max: 99)]
    public ?int $position = null;

    #[Assert\Length(max: self::QUESTION_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $question = null;

    #[Assert\Length(max: self::ANSWER_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $answer = null;

    public bool $remove = false;

    /**
     * @param array{question: string, answer: string} $entry
     */
    public static function from(array $entry, int $position): self
    {
        $row = self::blank($position);
        $row->question = $entry['question'];
        $row->answer = $entry['answer'];

        return $row;
    }

    public static function blank(int $position): self
    {
        $row = new self();
        $row->position = $position;

        return $row;
    }

    public function isBlank(): bool
    {
        return null === self::text($this->question) && null === self::text($this->answer);
    }

    /**
     * Whether the row becomes an entry: neither removed nor blank.
     */
    public function isKept(): bool
    {
        return !$this->remove && !$this->isBlank();
    }

    #[Assert\Callback]
    public function validateComplete(ExecutionContextInterface $context): void
    {
        if (!$this->isKept()) {
            return;
        }
        if (null === self::text($this->question)) {
            $context->buildViolation('cms.guide.faq.question_required')->atPath('question')->addViolation();
        }
        if (null === self::text($this->answer)) {
            $context->buildViolation('cms.guide.faq.answer_required')->atPath('answer')->addViolation();
        }
    }

    /**
     * Call only for a kept row of a validated form.
     *
     * @return array{question: string, answer: string}
     */
    public function toArray(): array
    {
        return [
            'question' => self::text($this->question) ?? throw new \LogicException('Validate the form before building its command.'),
            'answer' => self::text($this->answer) ?? throw new \LogicException('Validate the form before building its command.'),
        ];
    }

    private static function text(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
