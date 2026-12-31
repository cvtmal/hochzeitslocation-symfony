<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contributions;

use App\Contributions\Questionnaire\ExpertReportQuestionnaire;
use App\Contributions\Questionnaire\Field;
use App\Contributions\Questionnaire\FieldType;
use App\Contributions\Questionnaire\GuideQuestionnaire;
use App\Contributions\Questionnaire\Questionnaires;
use App\Contributions\Questionnaire\Step;
use App\Contributions\ReadModel\UsableInvitation;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\Profession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;

final class ExpertReportQuestionnaireTest extends TestCase
{
    private const array STEPS = [
        ['full_name', 'company', 'email', 'phone', 'website', 'instagram', 'profession', 'profession_other', 'portrait', 'author_photo'],
        ['location', 'assignment_count', 'why_special', 'suited_for', 'not_suited_for'],
        ['where_each_part', 'rain_plan', 'best_time', 'getting_there', 'overnight_stay'],
        ['top_tips', 'common_mistake', 'memorable_wedding', 'frequent_questions'],
        [
            'dj_acoustics_dancefloor', 'dj_noise_curfew', 'dj_power_delivery', 'dj_sound_system',
            'photo_spots', 'photo_light', 'photo_rain', 'photo_shooting_time',
            'ceremony_place', 'ceremony_acoustics_tech', 'ceremony_time_of_day', 'ceremony_seats_paths',
            'planning_catering_choice', 'planning_kitchen', 'planning_setup_teardown', 'planning_decoration_rules',
            'other_expert_view',
        ],
        ['photos', 'links', 'photo_credit'],
        ['media_rights', 'text_exclusivity'],
    ];

    public function test_the_seven_steps_and_their_fields(): void
    {
        $steps = new ExpertReportQuestionnaire()->steps([]);

        self::assertSame(self::STEPS, array_map(static fn (Step $step): array => self::codes($step->fields), $steps));
        $all = array_merge(...self::STEPS);
        self::assertSame($all, array_values(array_unique($all)));
        self::assertSame('contributions/questionnaire/_uploads.html.twig', $steps[5]->template);
        self::assertSame(FieldType::Links, $steps[5]->fields[1]->type);
        self::assertSame(
            ['author_photo', null, null, null, null, 'photos', null],
            array_map(static fn (Step $step): ?string => $step->fileField()?->code, $steps),
        );
    }

    public function test_the_required_fields(): void
    {
        $required = [];
        foreach (new ExpertReportQuestionnaire()->steps([]) as $step) {
            foreach ($step->fields as $field) {
                if (null !== $field->required) {
                    self::assertSame('contributions.questionnaire.'.$field->code, $field->required);
                    $required[] = $field->code;
                }
            }
        }

        self::assertSame(['full_name', 'email', 'profession', 'profession_other', 'portrait', 'location', 'media_rights', 'text_exclusivity'], $required);
    }

    public function test_step_five_asks_by_profession(): void
    {
        $questions = [];
        foreach (Profession::cases() as $profession) {
            $answers = ['profession' => $profession->value];
            $questions[$profession->value] = self::codes(new ExpertReportQuestionnaire()->steps($answers)[4]->shown($answers));
        }

        self::assertSame([
            'dj_music' => \array_slice(self::STEPS[4], 0, 4),
            'photo_video' => \array_slice(self::STEPS[4], 4, 4),
            'officiant' => \array_slice(self::STEPS[4], 8, 4),
            'planning_catering_decor' => \array_slice(self::STEPS[4], 12, 4),
            'other' => ['other_expert_view'],
        ], $questions);
    }

    public function test_the_heading_of_step_five_names_the_profession(): void
    {
        self::assertSame('profession.dj_music', self::headingProfession(['profession' => 'dj_music', 'profession_other' => 'Zauberer']));
        self::assertSame('Zauberer', self::headingProfession(['profession' => 'other', 'profession_other' => ' Zauberer ']));
        self::assertSame('questionnaire.expert_report.step.5.own_profession', self::headingProfession(['profession' => 'other', 'profession_other' => ' ']));
        self::assertSame('questionnaire.expert_report.step.5.own_profession', self::headingProfession([]));
    }

    public function test_the_prefill_is_what_the_invitation_says(): void
    {
        $questionnaire = new ExpertReportQuestionnaire();

        self::assertSame(['full_name' => 'Anna Muster'], $questionnaire->prefill(self::invitation(null, null, null)));
        self::assertSame(
            [
                'full_name' => 'Anna Muster',
                'profession' => 'officiant',
                'location' => ['text' => 'Waldhaus, Meilen', 'venue' => 'venue-id'],
            ],
            $questionnaire->prefill(self::invitation(Profession::Officiant, 'venue-id', 'Waldhaus, Meilen')),
        );
    }

    public function test_questionnaires_finds_each_by_kind(): void
    {
        $report = new ExpertReportQuestionnaire();
        $guide = new GuideQuestionnaire();
        $questionnaires = new Questionnaires([$report, $guide]);

        self::assertSame($report, $questionnaires->for(InvitationKind::ExpertReport));
        self::assertSame($guide, $questionnaires->for(InvitationKind::Guide));
    }

    /**
     * @param array<string, mixed> $answers
     */
    private static function headingProfession(array $answers): string
    {
        $heading = new ExpertReportQuestionnaire()->steps($answers)[4]->heading;
        self::assertInstanceOf(TranslatableMessage::class, $heading);
        self::assertSame('questionnaire.expert_report.step.5.heading', $heading->getMessage());
        $profession = $heading->getParameters()['profession'] ?? null;

        return $profession instanceof TranslatableMessage ? $profession->getMessage() : (string) $profession;
    }

    private static function invitation(?Profession $profession, ?string $venueId, ?string $venueLabel): UsableInvitation
    {
        return new UsableInvitation('id', InvitationKind::ExpertReport, 'Anna Muster', InvitationState::Opened, $profession, $venueId, $venueLabel);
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
