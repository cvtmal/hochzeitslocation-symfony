<?php

declare(strict_types=1);

namespace App\Contributions\Questionnaire;

use App\Contributions\ReadModel\UsableInvitation;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\Profession;
use App\Contributions\ValueObject\WritingMode;
use Symfony\Component\Translation\StaticMessage;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The four steps of a Hochzeitstipp (#103, R-106). Step 2 asks the questions of the topic, `question_1` the first one.
 * They are copied into the answers as `questions` with the first save. That is no field, so no form changes it and a
 * later edit of the topic moves no answer. The texts are `questionnaire.guide.*` of the `contributions` catalogue.
 */
final readonly class GuideQuestionnaire implements Questionnaire
{
    use BuildsFields;

    private const string TEXTS = 'questionnaire.guide.';

    private const string TEMPLATE = 'contributions/questionnaire/_guide_post.html.twig';

    /** Of the short tips, and of the questions that couples ask. */
    private const int EXTRAS = 5;

    public function kind(): InvitationKind
    {
        return InvitationKind::Guide;
    }

    public function steps(array $answers): array
    {
        return [
            self::step(1, [
                self::field('full_name', FieldType::Text, required: true, autocomplete: 'name'),
                self::field('company', FieldType::Text, autocomplete: 'organization'),
                self::field('email', FieldType::Email, required: true, autocomplete: 'email'),
                self::field('phone', FieldType::Text, autocomplete: 'tel'),
                self::field('website', FieldType::Text, placeholder: true),
                self::field('instagram', FieldType::Text, placeholder: true),
                self::field('profession', FieldType::Profession, required: true),
                self::field('profession_other', FieldType::Text, required: true, help: true, profession: Profession::Other),
                self::field('portrait', FieldType::Textarea, required: true, help: true),
                self::field('author_photo', FieldType::AuthorPhoto, help: true),
            ]),
            self::step(2, self::post(self::questions($answers)), template: self::TEMPLATE),
            self::step(3, [
                self::field('photos', FieldType::Photos, help: true),
                self::field('links', FieldType::Links, help: true, placeholder: true),
                self::field('photo_credit', FieldType::Text, placeholder: true),
            ], template: 'contributions/questionnaire/_uploads.html.twig'),
            self::step(4, [
                self::field('media_rights', FieldType::Checkbox, required: true),
                self::field('persons_agree', FieldType::Checkbox, required: true),
                self::field('text_exclusivity', FieldType::Checkbox, required: true),
            ]),
        ];
    }

    /**
     * Not the e-mail, for the reason of the expert report.
     */
    public function prefill(UsableInvitation $invitation): array
    {
        $prefill = ['full_name' => $invitation->name];
        if (null !== $invitation->profession) {
            $prefill['profession'] = $invitation->profession->value;
        }
        if ([] !== $invitation->questions) {
            $prefill['questions'] = $invitation->questions;
            $prefill['writing'] = WritingMode::Questions->value;
        }

        return $prefill;
    }

    /**
     * Without questions there is one way to write, and nothing to choose.
     *
     * @param list<string> $questions
     *
     * @return list<Field>
     */
    private static function post(array $questions): array
    {
        $fields = [] === $questions ? [] : [self::field('writing', FieldType::WritingMode)];
        foreach ($questions as $index => $question) {
            $fields[] = new Field('question_'.($index + 1), FieldType::Textarea, new StaticMessage($question));
        }

        $fields[] = self::field('free_text', FieldType::Textarea, help: true);
        $fields[] = self::field('title_proposal', FieldType::Text);
        for ($number = 1; $number <= self::EXTRAS; ++$number) {
            $fields[] = self::numbered('tip', $number, FieldType::Text);
        }
        for ($number = 1; $number <= self::EXTRAS; ++$number) {
            $fields[] = self::numbered('couple_question', $number, FieldType::Text);
            $fields[] = self::numbered('couple_answer', $number, FieldType::Textarea);
        }

        return $fields;
    }

    private static function numbered(string $name, int $number, FieldType $type): Field
    {
        return new Field("{$name}_{$number}", $type, new TranslatableMessage(self::TEXTS."field.{$name}.label", ['number' => $number], 'contributions'));
    }

    /**
     * @param array<string, mixed> $answers
     *
     * @return list<string>
     */
    private static function questions(array $answers): array
    {
        $questions = $answers['questions'] ?? null;

        return \is_array($questions) ? array_values(array_filter($questions, \is_string(...))) : [];
    }
}
