<?php

declare(strict_types=1);

namespace App\Contributions\Questionnaire;

use App\Contributions\ReadModel\UsableInvitation;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\Profession;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The seven steps of a Location-Empfehlung (#98, R-100, R-101). Step 5 depends on the profession of step 1. The
 * texts are `questionnaire.expert_report.*` of the `contributions` catalogue, by step number and field code.
 */
final readonly class ExpertReportQuestionnaire implements Questionnaire
{
    private const string TEXTS = 'questionnaire.expert_report.';

    public function kind(): InvitationKind
    {
        return InvitationKind::ExpertReport;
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
                self::field('profession', FieldType::Profession, required: true, help: true),
                self::field('profession_other', FieldType::Text, required: true, help: true, profession: Profession::Other),
                self::field('portrait', FieldType::Textarea, required: true, help: true),
                self::field('author_photo', FieldType::AuthorPhoto, help: true),
            ]),
            self::step(2, [
                self::field('location', FieldType::Venue, required: true, help: true, placeholder: true),
                self::field('assignment_count', FieldType::Text, placeholder: true),
                self::field('why_special', FieldType::Textarea),
                self::field('suited_for', FieldType::Textarea),
                self::field('not_suited_for', FieldType::Textarea),
            ]),
            self::step(3, [
                self::field('where_each_part', FieldType::Textarea),
                self::field('rain_plan', FieldType::Textarea),
                self::field('best_time', FieldType::Textarea),
                self::field('getting_there', FieldType::Textarea),
                self::field('overnight_stay', FieldType::Textarea),
            ]),
            self::step(4, [
                self::field('top_tips', FieldType::Textarea),
                self::field('common_mistake', FieldType::Textarea),
                self::field('memorable_wedding', FieldType::Textarea),
                self::field('frequent_questions', FieldType::Textarea),
            ]),
            self::step(5, [
                self::field('dj_acoustics_dancefloor', FieldType::Textarea, profession: Profession::DjMusic),
                self::field('dj_noise_curfew', FieldType::Textarea, profession: Profession::DjMusic),
                self::field('dj_power_delivery', FieldType::Textarea, profession: Profession::DjMusic),
                self::field('dj_sound_system', FieldType::Textarea, profession: Profession::DjMusic),
                self::field('photo_spots', FieldType::Textarea, profession: Profession::PhotoVideo),
                self::field('photo_light', FieldType::Textarea, profession: Profession::PhotoVideo),
                self::field('photo_rain', FieldType::Textarea, profession: Profession::PhotoVideo),
                self::field('photo_shooting_time', FieldType::Textarea, profession: Profession::PhotoVideo),
                self::field('ceremony_place', FieldType::Textarea, profession: Profession::Officiant),
                self::field('ceremony_acoustics_tech', FieldType::Textarea, profession: Profession::Officiant),
                self::field('ceremony_time_of_day', FieldType::Textarea, profession: Profession::Officiant),
                self::field('ceremony_seats_paths', FieldType::Textarea, profession: Profession::Officiant),
                self::field('planning_catering_choice', FieldType::Textarea, profession: Profession::PlanningCateringDecor),
                self::field('planning_kitchen', FieldType::Textarea, profession: Profession::PlanningCateringDecor),
                self::field('planning_setup_teardown', FieldType::Textarea, profession: Profession::PlanningCateringDecor),
                self::field('planning_decoration_rules', FieldType::Textarea, profession: Profession::PlanningCateringDecor),
                self::field('other_expert_view', FieldType::Textarea, profession: Profession::Other),
            ], heading: self::specialistHeading($answers)),
            self::step(6, [
                self::field('photos', FieldType::Photos, help: true),
                self::field('links', FieldType::Links, help: true, placeholder: true),
                self::field('photo_credit', FieldType::Text, placeholder: true),
            ], template: 'contributions/questionnaire/_uploads.html.twig'),
            self::step(7, [
                self::field('media_rights', FieldType::Checkbox, required: true),
                self::field('text_exclusivity', FieldType::Checkbox, required: true),
            ]),
        ];
    }

    /**
     * Not the e-mail: the address of the invitation may be a company's, and the person confirms their own.
     */
    public function prefill(UsableInvitation $invitation): array
    {
        $prefill = ['full_name' => $invitation->name];
        if (null !== $invitation->profession) {
            $prefill['profession'] = $invitation->profession->value;
        }
        if (null !== $invitation->venueLabel) {
            $prefill['location'] = ['text' => $invitation->venueLabel, 'venue' => $invitation->venueId];
        }

        return $prefill;
    }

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

    /**
     * «Zusatzfragen: DJ und Musik»; for «Andere Tätigkeit» the person's own words.
     *
     * @param array<string, mixed> $answers
     */
    private static function specialistHeading(array $answers): TranslatableInterface
    {
        $profession = $answers['profession'] ?? null;
        $profession = \is_string($profession) ? Profession::tryFrom($profession) : null;
        $ownWords = $answers['profession_other'] ?? null;

        $name = match (true) {
            null !== $profession && Profession::Other !== $profession => new TranslatableMessage('profession.'.$profession->value, [], 'contributions'),
            Profession::Other === $profession && \is_string($ownWords) && '' !== trim($ownWords) => trim($ownWords),
            default => self::text('step.5.own_profession'),
        };

        return new TranslatableMessage(self::TEXTS.'step.5.heading', ['profession' => $name], 'contributions');
    }

    private static function text(string $key): TranslatableMessage
    {
        return new TranslatableMessage(self::TEXTS.$key, [], 'contributions');
    }
}
