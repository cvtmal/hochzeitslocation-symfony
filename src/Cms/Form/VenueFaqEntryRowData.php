<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEditFaqEntry;
use App\Venues\FaqEntrySet;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One row of the card «Häufige Fragen» (#83). A row with both texts empty is no entry; a filled row needs question
 * and answer; a row marked `remove` is dropped unchecked. The lengths are the columns' (`FaqEntrySet`).
 */
final class VenueFaqEntryRowData
{
    #[Assert\Range(notInRangeMessage: 'cms.venue.position.range', min: 1, max: 99)]
    public ?int $position = null;

    #[Assert\Length(max: FaqEntrySet::QUESTION_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $question = null;

    #[Assert\Length(max: FaqEntrySet::ANSWER_MAX, maxMessage: 'cms.venue.too_long')]
    public ?string $answer = null;

    public bool $remove = false;

    public static function from(VenueEditFaqEntry $entry, int $position): self
    {
        $row = new self();
        $row->position = $position;
        $row->question = $entry->question;
        $row->answer = $entry->answer;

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
            $context->buildViolation('cms.venue.faq.question_required')->atPath('question')->addViolation();
        }
        if (null === self::text($this->answer)) {
            $context->buildViolation('cms.venue.faq.answer_required')->atPath('answer')->addViolation();
        }
    }

    /**
     * @return array{question: string, answer: string}
     */
    public function toArray(): array
    {
        $invalid = static fn (): never => throw new \LogicException('Validate the form before building its command.');

        return [
            'question' => self::text($this->question) ?? $invalid(),
            'answer' => self::text($this->answer) ?? $invalid(),
        ];
    }

    private static function text(?string $value): ?string
    {
        $value = null === $value ? '' : trim(str_replace("\r\n", "\n", $value));

        return '' === $value ? null : $value;
    }
}
