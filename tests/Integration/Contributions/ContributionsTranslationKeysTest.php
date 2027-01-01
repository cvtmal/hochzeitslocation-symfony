<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Questionnaire\Questionnaires;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\NextStep;
use App\Contributions\ValueObject\PieceStage;
use App\Contributions\ValueObject\Profession;
use App\Contributions\ValueObject\WritingMode;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * Keys of the `contributions` catalogue that are built at runtime, invisible to `debug:translation`.
 */
final class ContributionsTranslationKeysTest extends KernelTestCase
{
    public function test_runtime_keys_exist_in_the_catalogue(): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);
        $catalogue = $translator->getCatalogue('de');

        $keys = [];
        foreach (InvitationKind::cases() as $kind) {
            $keys[] = 'kind.'.$kind->value;
        }
        foreach (InvitationState::cases() as $state) {
            $keys[] = 'state.'.$state->value;
        }
        foreach (PieceStage::cases() as $stage) {
            $keys[] = 'stage.'.$stage->value;
        }
        foreach (NextStep::cases() as $step) {
            $keys[] = 'next_step.'.$step->value;
        }
        foreach ([PieceStage::Draft, PieceStage::Scheduled, PieceStage::Published] as $stage) {
            $keys[] = 'topic.guide.'.$stage->value;
        }
        foreach (Profession::cases() as $profession) {
            $keys[] = 'profession.'.$profession->value;
        }
        foreach (WritingMode::cases() as $mode) {
            $keys[] = 'writing_mode.'.$mode->value;
        }
        foreach (FileKind::cases() as $kind) {
            $keys[] = 'file_kind.'.$kind->value;
        }

        foreach ($keys as $key) {
            self::assertTrue($catalogue->defines($key, 'contributions+intl-icu'), $key);
        }
    }

    /**
     * Label, help and placeholder of every field, the texts of every step and the message of every required field.
     */
    public function test_the_texts_of_every_questionnaire_exist(): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);
        $catalogue = $translator->getCatalogue('de');
        $questionnaires = self::getContainer()->get(Questionnaires::class);
        self::assertInstanceOf(Questionnaires::class, $questionnaires);

        foreach (InvitationKind::cases() as $kind) {
            foreach ([
                'start.eyebrow', 'start.title', 'start.lead', 'start.button', 'next.title', 'next.text', 'submit', 'thanks.title', 'thanks.text',
                'start.keywords.title', 'start.keywords.text', 'start.optional.title', 'start.optional.text',
                'start.upload.title', 'start.upload.text', 'start.duration.title', 'start.duration.text',
                'start.access.title', 'start.access.text',
            ] as $key) {
                self::assertTrue($catalogue->defines("questionnaire.{$kind->value}.{$key}", 'contributions+intl-icu'), $key);
            }
            foreach (Profession::cases() as $profession) {
                foreach ($questionnaires->for($kind)->steps(['profession' => $profession->value, 'questions' => ['Eine Frage?']]) as $step) {
                    $texts = [$step->title, $step->heading, $step->intro];
                    foreach ($step->fields as $field) {
                        array_push($texts, $field->label, $field->help);
                        if (null !== $field->placeholder) {
                            self::assertTrue($catalogue->defines($field->placeholder, 'contributions+intl-icu'), $field->placeholder);
                        }
                        if (null !== $field->required) {
                            self::assertTrue($catalogue->defines($field->required, 'validators+intl-icu'), $field->required);
                        }
                    }

                    foreach ($texts as $text) {
                        if ($text instanceof TranslatableMessage) {
                            self::assertTrue($catalogue->defines($text->getMessage(), $text->getDomain().'+intl-icu'), $text->getMessage());
                        }
                    }
                }
            }
        }
    }
}
