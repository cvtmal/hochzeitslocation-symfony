<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Questionnaire\ExpertReportQuestionnaire;
use App\Contributions\Questionnaire\Field;
use App\Contributions\Questionnaire\FieldType;
use App\Contributions\Questionnaire\Step;
use App\Contributions\Questionnaire\StepAnswers;
use App\Contributions\ReadModel\VenueChoiceQuery;
use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Shared\Translation\EnabledLocale;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\StaticMessage;
use Zenstruck\Foundry\Test\Factories;

final class StepAnswersTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_a_venue_is_stored_with_its_id_and_shown_as_its_text(): void
    {
        $venue = VenueFactory::createOne(['name' => 'Einmaliges Haus']);
        VenueTranslationFactory::createOne(['venue' => $venue]);
        $step = new ExpertReportQuestionnaire()->steps([])[1];

        $stored = $this->answers()->fromForm($step, ['location' => 'einmaliges haus', 'assignment_count' => null, 'links' => ['x']], null);
        self::assertSame(['location' => ['text' => 'einmaliges haus', 'venue' => $venue->id()], 'assignment_count' => ''], $stored);
        self::assertSame(['location' => 'einmaliges haus', 'assignment_count' => ''], $this->answers()->toForm($step, $stored + ['full_name' => 'Anna']));

        self::assertSame(
            ['location' => ['text' => 'Unser Garten', 'venue' => null]],
            $this->answers()->fromForm($step, ['location' => 'Unser Garten'], null),
        );
    }

    public function test_empty_links_are_dropped(): void
    {
        $step = new ExpertReportQuestionnaire()->steps([])[5];

        $stored = $this->answers()->fromForm($step, ['links' => [null, 'https://vimeo.com/1', '', ' ', 'https://vimeo.com/2']], null);
        self::assertSame(['links' => ['https://vimeo.com/1', 'https://vimeo.com/2']], $stored);
        self::assertSame($stored, $this->answers()->toForm($step, $stored));
    }

    public function test_the_profession_and_a_tick(): void
    {
        $steps = new ExpertReportQuestionnaire()->steps([]);

        self::assertSame(['profession' => null, 'profession_other' => ''], $this->answers()->fromForm($steps[0], ['profession' => null, 'profession_other' => null], null));
        self::assertSame(['profession' => 'other'], $this->answers()->fromForm($steps[0], ['profession' => 'other'], null));
        self::assertSame(['media_rights' => true, 'text_exclusivity' => false], $this->answers()->fromForm($steps[6], ['media_rights' => true, 'text_exclusivity' => false], null));

        $text = new StaticMessage('Text');
        $step = new Step($text, $text, [new Field('writing', FieldType::WritingMode, $text)]);
        self::assertSame(['writing' => 'free'], $this->answers()->fromForm($step, ['writing' => 'free'], null));
        self::assertSame(['writing' => null], $this->answers()->fromForm($step, ['writing' => null], null));
    }

    public function test_files_are_no_answers(): void
    {
        $steps = new ExpertReportQuestionnaire()->steps([]);

        self::assertSame(['photo_credit' => 'Anna'], $this->answers()->fromForm($steps[5], ['photos' => ['x'], 'photo_credit' => 'Anna'], null));
        self::assertSame(['company' => ''], $this->answers()->fromForm($steps[0], ['company' => null, 'author_photo' => null], null));
        self::assertSame([], $this->answers()->toForm($steps[5], ['photos' => ['x']]));
    }

    private function answers(): StepAnswers
    {
        return new StepAnswers(new VenueChoiceQuery($this->connection, new EnabledLocale(['de'], 'de')));
    }
}
