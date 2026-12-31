<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contributions;

use App\Contributions\Questionnaire\Field;
use App\Contributions\Questionnaire\FieldType;
use App\Contributions\Questionnaire\Step;
use App\Contributions\ValueObject\Profession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;

final class QuestionnaireStepTest extends TestCase
{
    public function test_a_field_for_another_profession_is_neither_asked_nor_missing(): void
    {
        $step = self::step(
            self::field('for_all', required: true),
            self::field('for_dj', required: true, profession: Profession::DjMusic),
        );

        self::assertSame(['for_all'], self::codes($step->shown(['profession' => 'officiant'])));
        self::assertSame(['for_all'], self::codes($step->missing(['profession' => 'officiant'])));
        self::assertSame(['for_all'], self::codes($step->missing([])));
        self::assertSame(['for_all', 'for_dj'], self::codes($step->shown(['profession' => 'dj_music'])));
        self::assertSame(['for_dj'], self::codes($step->missing(['profession' => 'dj_music', 'for_all' => 'x'])));
    }

    public function test_the_step_with_the_profession_shows_all_of_its_fields(): void
    {
        $step = self::step(
            self::field('profession', FieldType::Profession, required: true),
            self::field('profession_other', required: true, profession: Profession::Other),
        );

        self::assertTrue($step->has(FieldType::Profession));
        self::assertFalse($step->has(FieldType::Links));
        self::assertSame(['profession', 'profession_other'], self::codes($step->shown(['profession' => 'dj_music'])));
        self::assertSame([], $step->missing(['profession' => 'dj_music']));
        self::assertSame(['profession_other'], self::codes($step->missing(['profession' => 'other'])));
    }

    #[DataProvider('emptyValues')]
    public function test_an_empty_required_answer_is_missing(FieldType $type, mixed $value): void
    {
        $step = self::step(self::field('it', $type, required: true), self::field('optional', $type));

        self::assertSame(['it'], self::codes($step->missing(['it' => $value, 'optional' => $value])));
    }

    /**
     * @return iterable<string, array{FieldType, mixed}>
     */
    public static function emptyValues(): iterable
    {
        yield 'empty text' => [FieldType::Text, ''];
        yield 'spaces' => [FieldType::Textarea, " \n "];
        yield 'null' => [FieldType::Profession, null];
        yield 'unticked' => [FieldType::Checkbox, false];
        yield 'venue without text' => [FieldType::Venue, ['text' => '', 'venue' => null]];
        yield 'venue as typed' => [FieldType::Venue, ' '];
        yield 'no link' => [FieldType::Links, []];
        yield 'empty links' => [FieldType::Links, ['', null]];
    }

    #[DataProvider('givenValues')]
    public function test_a_given_answer_is_not_missing(FieldType $type, mixed $value): void
    {
        self::assertSame([], self::step(self::field('it', $type, required: true))->missing(['it' => $value]));
    }

    /**
     * @return iterable<string, array{FieldType, mixed}>
     */
    public static function givenValues(): iterable
    {
        yield 'zero is a text' => [FieldType::Text, '0'];
        yield 'ticked' => [FieldType::Checkbox, true];
        yield 'venue without id' => [FieldType::Venue, ['text' => 'Waldhaus', 'venue' => null]];
        yield 'venue as typed' => [FieldType::Venue, 'Waldhaus'];
        yield 'second link' => [FieldType::Links, ['', 'https://vimeo.com/1']];
    }

    public function test_first_incomplete_counts_from_one(): void
    {
        $steps = [
            self::step(self::field('a', required: true)),
            self::step(self::field('optional')),
            self::step(self::field('b', required: true)),
        ];

        self::assertSame(1, Step::firstIncomplete($steps, []));
        self::assertSame(3, Step::firstIncomplete($steps, ['a' => 'x']));
        self::assertNull(Step::firstIncomplete($steps, ['a' => 'x', 'b' => 'y']));
    }

    public function test_the_heading_is_the_title_unless_given(): void
    {
        $title = new TranslatableMessage('title');
        $heading = new TranslatableMessage('heading');

        self::assertSame($title, new Step($title, new TranslatableMessage('intro'), [])->heading);
        self::assertSame($heading, new Step($title, new TranslatableMessage('intro'), [], $heading)->heading);
    }

    private static function step(Field ...$fields): Step
    {
        return new Step(new TranslatableMessage('title'), new TranslatableMessage('intro'), array_values($fields));
    }

    private static function field(string $code, FieldType $type = FieldType::Text, bool $required = false, ?Profession $profession = null): Field
    {
        return new Field($code, $type, new TranslatableMessage($code), $required ? 'required.'.$code : null, profession: $profession);
    }

    /**
     * @param list<Field> $fields
     *
     * @return list<string>
     */
    private static function codes(array $fields): array
    {
        return array_map(static fn (Field $field): string => $field->code, $fields);
    }
}
