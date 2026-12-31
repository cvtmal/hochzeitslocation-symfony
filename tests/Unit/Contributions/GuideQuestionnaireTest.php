<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contributions;

use App\Contributions\Questionnaire\Field;
use App\Contributions\Questionnaire\FieldType;
use App\Contributions\Questionnaire\GuideQuestionnaire;
use App\Contributions\Questionnaire\Step;
use App\Contributions\ReadModel\UsableInvitation;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\Profession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\StaticMessage;

final class GuideQuestionnaireTest extends TestCase
{
    private const array QUESTIONS = ['Was kostet {das}?', 'Was heisst <b>früh</b>?'];

    private const array EXTRAS = [
        'free_text', 'title_proposal', 'tip_1', 'tip_2', 'tip_3', 'tip_4', 'tip_5',
        'couple_question_1', 'couple_answer_1', 'couple_question_2', 'couple_answer_2', 'couple_question_3', 'couple_answer_3',
        'couple_question_4', 'couple_answer_4', 'couple_question_5', 'couple_answer_5',
    ];

    public function test_the_four_steps_and_their_fields(): void
    {
        $steps = new GuideQuestionnaire()->steps(['questions' => self::QUESTIONS]);

        self::assertSame([
            ['full_name', 'company', 'email', 'phone', 'website', 'instagram', 'profession', 'profession_other', 'portrait', 'author_photo'],
            ['writing', 'question_1', 'question_2', ...self::EXTRAS],
            ['photos', 'links', 'photo_credit'],
            ['media_rights', 'persons_agree', 'text_exclusivity'],
        ], array_map(self::codes(...), $steps));
        self::assertSame('contributions/questionnaire/_guide_post.html.twig', $steps[1]->template);
        self::assertSame('contributions/questionnaire/_uploads.html.twig', $steps[2]->template);
    }

    public function test_the_required_fields(): void
    {
        $required = [];
        foreach (new GuideQuestionnaire()->steps(['questions' => self::QUESTIONS]) as $step) {
            foreach ($step->fields as $field) {
                if (null !== $field->required) {
                    $required[] = $field->code;
                }
            }
        }

        self::assertSame(
            ['full_name', 'email', 'profession', 'profession_other', 'portrait', 'media_rights', 'persons_agree', 'text_exclusivity'],
            $required,
        );
    }

    public function test_a_question_of_the_topic_is_the_label_as_it_was_typed(): void
    {
        $fields = new GuideQuestionnaire()->steps(['questions' => self::QUESTIONS])[1]->fields;

        self::assertSame(FieldType::WritingMode, $fields[0]->type);
        foreach (self::QUESTIONS as $index => $question) {
            self::assertEquals(new StaticMessage($question), $fields[$index + 1]->label);
        }
    }

    public function test_without_questions_there_is_only_the_free_text(): void
    {
        $questionnaire = new GuideQuestionnaire();

        foreach ([[], ['questions' => []], ['questions' => 'kaputt']] as $answers) {
            self::assertSame(self::EXTRAS, self::codes($questionnaire->steps($answers)[1]));
        }
        self::assertSame(['full_name' => 'Anna Muster'], $questionnaire->prefill(self::invitation()));
    }

    public function test_the_invitation_fills_in_the_name_the_profession_and_the_questions(): void
    {
        self::assertSame(
            ['full_name' => 'Anna Muster', 'profession' => 'officiant', 'questions' => self::QUESTIONS, 'writing' => 'questions'],
            new GuideQuestionnaire()->prefill(self::invitation(Profession::Officiant, self::QUESTIONS)),
        );
    }

    /**
     * @return list<string>
     */
    private static function codes(Step $step): array
    {
        return array_map(static fn (Field $field): string => $field->code, $step->fields);
    }

    /**
     * @param list<string> $questions
     */
    private static function invitation(?Profession $profession = null, array $questions = []): UsableInvitation
    {
        return new UsableInvitation('id', InvitationKind::Guide, 'Anna Muster', InvitationState::Open, $profession, null, null, questions: $questions);
    }
}
