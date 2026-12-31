<?php

declare(strict_types=1);

namespace App\Contributions\Questionnaire;

use App\Contributions\ValueObject\Profession;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Steps and fields whose texts lie in the `contributions` catalogue under `TEXTS`, by step number and field code. The
 * using class defines that constant, for example `questionnaire.guide.`.
 */
trait BuildsFields
{
    /**
     * @param list<Field> $fields
     */
    private static function step(int $number, array $fields, ?TranslatableInterface $heading = null, string $template = Step::TEMPLATE): Step
    {
        return new Step(self::text("step.{$number}.title"), self::text("step.{$number}.intro"), $fields, $heading, $template);
    }

    private static function field(
        string $code,
        FieldType $type,
        bool $required = false,
        bool $help = false,
        bool $placeholder = false,
        ?Profession $profession = null,
        ?string $autocomplete = null,
    ): Field {
        return new Field(
            $code,
            $type,
            self::text("field.{$code}.label"),
            $required ? "contributions.questionnaire.{$code}" : null,
            $help ? self::text("field.{$code}.help") : null,
            $placeholder ? self::TEXTS."field.{$code}.placeholder" : null,
            $profession,
            $autocomplete,
        );
    }

    private static function text(string $key): TranslatableMessage
    {
        return new TranslatableMessage(self::TEXTS.$key, [], 'contributions');
    }
}
