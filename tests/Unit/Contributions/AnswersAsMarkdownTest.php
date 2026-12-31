<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contributions;

use App\Contributions\Questionnaire\AnswersAsMarkdown;
use App\Contributions\Questionnaire\Field;
use App\Contributions\Questionnaire\FieldType;
use App\Contributions\Questionnaire\Step;
use App\Contributions\ValueObject\Profession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The answers as the body of a draft (#106).
 */
final class AnswersAsMarkdownTest extends TestCase
{
    public function test_the_text_answers_stand_under_their_questions_in_the_order_of_the_steps(): void
    {
        self::assertSame(
            "## Wie oft?\n\n12 Mal\n\n## Warum?\n\nDer Garten.\n\nUnd der Saal.\n\n## Lärm?\n\nBis 2 Uhr",
            $this->markdown([
                'noise' => 'Bis 2 Uhr',
                'why' => "  Der Garten.\r\n\r\nUnd der Saal.\r\n",
                'count' => '12 Mal',
                'profession' => 'dj_music',
            ]),
        );
    }

    public function test_an_answer_of_an_earlier_profession_empty_answers_and_other_types_are_left_out(): void
    {
        self::assertSame("## Warum?\n\nDer Garten.", $this->markdown([
            'profession' => 'officiant',
            'noise' => 'Bis 2 Uhr',
            'why' => 'Der Garten.',
            'count' => ' ',
            'location' => ['text' => 'Waldhaus', 'venue' => null],
            'links' => ['https://vimeo.com/76979871'],
        ]));
    }

    public function test_no_answer_gives_no_text(): void
    {
        self::assertSame('', $this->markdown([]));
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function markdown(array $answers): string
    {
        return (new AnswersAsMarkdown(new IdentityTranslator()))->of([
            self::step([self::field('location', FieldType::Venue, 'Wo?'), self::field('count', FieldType::Text, 'Wie oft?'), self::field('why', FieldType::Textarea, 'Warum?')]),
            self::step([self::field('noise', FieldType::Textarea, 'Lärm?', Profession::DjMusic), self::field('links', FieldType::Links, 'Links?')]),
        ], $answers);
    }

    /**
     * @param list<Field> $fields
     */
    private static function step(array $fields): Step
    {
        return new Step(new TranslatableMessage('Titel'), new TranslatableMessage('Text'), $fields);
    }

    private static function field(string $code, FieldType $type, string $label, ?Profession $profession = null): Field
    {
        return new Field($code, $type, new TranslatableMessage($label), profession: $profession);
    }
}
