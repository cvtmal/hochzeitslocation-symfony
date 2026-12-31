<?php

declare(strict_types=1);

namespace App\Contributions\Questionnaire;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The text answers under their questions, as the body of a draft that staff rewrite (#106). The answers are not
 * escaped: raw HTML is escaped when the body is rendered.
 */
final readonly class AnswersAsMarkdown
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<Step>           $steps   only the steps that belong into the text
     * @param array<string, mixed> $answers
     *
     * @return string empty when none of the questions was answered
     */
    public function of(array $steps, array $answers): string
    {
        $blocks = [];
        foreach ($steps as $step) {
            foreach ($step->fields as $field) {
                $answer = $answers[$field->code] ?? null;
                if (!\in_array($field->type, [FieldType::Text, FieldType::Textarea], true) || !$field->isAsked($answers) || $field->isEmpty($answers) || !\is_string($answer)) {
                    continue;
                }
                $blocks[] = \sprintf("## %s\n\n%s", $field->label->trans($this->translator), trim(str_replace("\r\n", "\n", $answer)));
            }
        }

        return implode("\n\n", $blocks);
    }
}
