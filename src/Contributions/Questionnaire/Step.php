<?php

declare(strict_types=1);

namespace App\Contributions\Questionnaire;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class Step
{
    public const string TEMPLATE = 'contributions/questionnaire/_fields.html.twig';

    public TranslatableInterface $heading;

    /**
     * @param list<Field>                $fields
     * @param TranslatableInterface|null $heading  the title when null
     * @param string                     $template renders the fields, gets `form`
     */
    public function __construct(
        public TranslatableInterface $title,
        public TranslatableInterface $intro,
        public array $fields,
        ?TranslatableInterface $heading = null,
        public string $template = self::TEMPLATE,
    ) {
        $this->heading = $heading ?? $title;
    }

    /**
     * The fields of the form. The step that asks for the profession holds all of its fields, because the choice is
     * made in the browser.
     *
     * @param array<string, mixed> $answers
     *
     * @return list<Field>
     */
    public function shown(array $answers): array
    {
        return $this->has(FieldType::Profession) ? $this->fields : $this->asked($answers);
    }

    /**
     * The required fields that are asked and empty.
     *
     * @param array<string, mixed> $answers
     *
     * @return list<Field>
     */
    public function missing(array $answers): array
    {
        return array_values(array_filter(
            $this->asked($answers),
            static fn (Field $field): bool => null !== $field->required && $field->isEmpty($answers),
        ));
    }

    public function has(FieldType $type): bool
    {
        return array_any($this->fields, static fn (Field $field): bool => $field->type === $type);
    }

    /**
     * The field that takes files; a step has at most one.
     */
    public function fileField(): ?Field
    {
        return array_find($this->fields, static fn (Field $field): bool => null !== $field->type->fileKind());
    }

    /**
     * @param list<Step>           $steps
     * @param array<string, mixed> $answers
     *
     * @return int|null from 1; null when nothing is missing
     */
    public static function firstIncomplete(array $steps, array $answers): ?int
    {
        $index = array_find_key($steps, static fn (self $step): bool => [] !== $step->missing($answers));

        return null === $index ? null : $index + 1;
    }

    /**
     * @param array<string, mixed> $answers
     *
     * @return list<Field>
     */
    private function asked(array $answers): array
    {
        return array_values(array_filter($this->fields, static fn (Field $field): bool => $field->isAsked($answers)));
    }
}
