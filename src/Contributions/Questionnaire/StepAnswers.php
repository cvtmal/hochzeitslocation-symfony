<?php

declare(strict_types=1);

namespace App\Contributions\Questionnaire;

use App\Contributions\ReadModel\VenueChoiceQuery;

/**
 * Between the stored answers and the data of a step's form. Only the venue and the links differ, and
 * files are left out. The venue's id is looked up here, after the validation, so that a NUL never reaches SQL.
 */
final readonly class StepAnswers
{
    public function __construct(
        private VenueChoiceQuery $venues,
    ) {
    }

    /**
     * @param array<string, mixed> $answers
     *
     * @return array<string, mixed> only the fields that have an answer
     */
    public function toForm(Step $step, array $answers): array
    {
        $data = [];
        foreach ($step->fields as $field) {
            if (null !== $field->type->fileKind() || !\array_key_exists($field->code, $answers)) {
                continue;
            }

            $value = $answers[$field->code];
            $data[$field->code] = FieldType::Venue === $field->type && \is_array($value) ? $value['text'] ?? '' : $value;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data the form's data
     *
     * @return array<string, mixed> only the fields of the step that the form holds
     */
    public function fromForm(Step $step, array $data, ?string $ownVenueId): array
    {
        $answers = [];
        foreach ($step->fields as $field) {
            if (null === $field->type->fileKind() && \array_key_exists($field->code, $data)) {
                $answers[$field->code] = $this->stored($field->type, $data[$field->code], $ownVenueId);
            }
        }

        return $answers;
    }

    private function stored(FieldType $type, mixed $value, ?string $ownVenueId): mixed
    {
        $text = \is_string($value) ? $value : '';

        return match ($type) {
            FieldType::Text, FieldType::Email, FieldType::Textarea => $text,
            FieldType::Checkbox => true === $value,
            FieldType::Profession, FieldType::WritingMode => '' === $text ? null : $text,
            FieldType::Venue => ['text' => $text, 'venue' => $this->venues->idOf($text, $ownVenueId)],
            FieldType::Links => array_values(array_filter(
                \is_array($value) ? $value : [],
                static fn (mixed $link): bool => \is_string($link) && '' !== trim($link),
            )),
            FieldType::Photos, FieldType::AuthorPhoto => throw new \LogicException('A file is no answer.'),
        };
    }
}
