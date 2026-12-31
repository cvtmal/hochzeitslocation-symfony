<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Form\QuestionnaireStepType;
use App\Contributions\Questionnaire\ExpertReportQuestionnaire;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

final class QuestionnaireStepTypeTest extends KernelTestCase
{
    private const array ABOUT = ['full_name' => 'Anna Muster', 'email' => 'anna@example.ch', 'profession' => 'dj_music', 'portrait' => 'DJ seit 2010'];

    public function test_missing_required_fields_are_named_at_their_fields(): void
    {
        self::assertSame([
            'full_name' => 'Bitte gib deinen Namen an.',
            'email' => 'Bitte gib eine gültige E-Mail-Adresse an.',
            'profession' => 'Bitte wähle deine Tätigkeit.',
            'portrait' => 'Bitte stell dich kurz vor.',
        ], $this->errors($this->submit(1, [])));
        self::assertSame(['location' => 'Bitte nenne die Location.'], $this->errors($this->submit(2, ['location' => ' '])));
        self::assertSame([
            'media_rights' => 'Bitte bestätige die Bild- und Videorechte.',
            'text_exclusivity' => 'Bitte bestätige diesen Punkt.',
        ], $this->errors($this->submit(7, [])));
        self::assertSame([], $this->errors($this->submit(1, self::ABOUT)));
        self::assertSame([], $this->errors($this->submit(7, ['media_rights' => '1', 'text_exclusivity' => '1'])));
    }

    public function test_the_own_words_are_required_only_for_another_profession_in_the_same_request(): void
    {
        self::assertSame(
            ['profession_other' => 'Bitte schreib, was du machst.'],
            $this->errors($this->submit(1, [...self::ABOUT, 'profession' => 'other'], ['profession' => 'dj_music'])),
        );
        self::assertSame([], $this->errors($this->submit(1, self::ABOUT, ['profession' => 'other'])));
    }

    public function test_an_address_the_mailer_would_refuse_is_refused(): void
    {
        self::assertSame(['email' => 'Bitte gib eine gültige E-Mail-Adresse an.'], $this->errors($this->submit(1, [...self::ABOUT, 'email' => 'a..b@x.ch'])));
    }

    public function test_a_nul_or_invalid_utf8_is_refused_and_does_not_throw(): void
    {
        self::assertSame(['full_name', 'email'], array_keys($this->errors($this->submit(1, [...self::ABOUT, 'full_name' => "An\0na", 'email' => "a\xff@x.ch"]))));
        self::assertSame(['links.0'], array_keys($this->errors($this->submit(6, ['links' => ["https://x.ch/\0a"]]))));
    }

    public function test_the_way_back_keeps_half_an_answer_but_not_too_long_a_text(): void
    {
        self::assertSame([], $this->errors($this->submit(2, ['back' => '1', 'why_special' => 'Die Aus'])));
        self::assertSame([], $this->errors($this->submit(6, ['back' => '1', 'links' => ['halb']])));
        self::assertSame(
            ['assignment_count' => 'Bitte höchstens 200 Zeichen eingeben.'],
            $this->errors($this->submit(2, ['back' => '1', 'assignment_count' => str_repeat('a', 201)])),
        );
    }

    public function test_a_link_gets_its_scheme_and_must_be_a_web_address(): void
    {
        $form = $this->submit(6, ['links' => ['www.youtube.com/x', '', 'http://vimeo.com/1']]);
        self::assertSame([], $this->errors($form));
        self::assertSame(['https://www.youtube.com/x', null, 'http://vimeo.com/1'], \array_slice($form->getData()['links'], 0, 3));

        $message = 'Bitte gib eine vollständige Adresse an, zum Beispiel https://www.youtube.com/…';
        self::assertSame(
            ['links.0' => $message, 'links.1' => $message, 'links.9' => $message],
            $this->errors($this->submit(6, ['links' => ['javascript:alert(1)', 'ftp://x.ch/a', 9 => 'halb']])),
        );
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $answers
     *
     * @return FormInterface<mixed>
     */
    private function submit(int $step, array $fields, array $answers = ['profession' => 'dj_music']): FormInterface
    {
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $factory);

        return $factory->create(QuestionnaireStepType::class, null, [
            'step' => new ExpertReportQuestionnaire()->steps($answers)[$step - 1],
            'answers' => $answers,
            'with_back' => $step > 1,
            'csrf_protection' => false,
        ])->submit($fields);
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return array<string, string> the first message by field, `links.0` for a link, '' for the form
     */
    private function errors(FormInterface $form): array
    {
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            self::assertInstanceOf(FormError::class, $error);
            $path = [];
            for ($origin = $error->getOrigin(); null !== $origin && !$origin->isRoot(); $origin = $origin->getParent()) {
                array_unshift($path, $origin->getName());
            }
            $errors[implode('.', $path)] ??= $error->getMessage();
        }

        return $errors;
    }
}
