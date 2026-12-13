<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cms\Form;

use App\Cms\Form\LandingPageData;
use App\Cms\Form\LandingPageFaqData;
use App\Cms\Form\LandingPageSectionData;
use App\Cms\ReadModel\LandingPageEdit;
use App\Shared\ValueObject\LandingPageType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The landing editor's data (#76): rows from a loaded page, the lists SaveLandingPage takes,
 * and the half-filled rows the form refuses.
 */
final class LandingPageDataTest extends TestCase
{
    public function test_from_edit_carries_the_fields_and_three_rows_beyond_the_stored_faq(): void
    {
        $data = LandingPageData::fromEdit($this->edit(
            [['heading' => 'Erster', 'body' => 'Text eins']],
            [['question' => 'Warum?', 'answer' => 'Darum.'], ['question' => 'Wann?', 'answer' => 'Jetzt.']],
        ));

        self::assertSame('1765000000', $data->loadedAt);
        self::assertSame('zuerich', $data->slug);
        self::assertSame('Zürich', $data->name);
        self::assertSame('hochzeitslocation zürich', $data->mainKeyword);
        self::assertFalse($data->indexable);
        self::assertSame('Ein Titel', $data->title);
        self::assertSame([1, 2, 3], array_keys($data->sectionRows));
        self::assertSame('Erster', $data->sectionRows[1]->heading);
        self::assertTrue($data->sectionRows[2]->isEmpty());
        self::assertSame([1, 2, 3, 4, 5], array_keys($data->faqRows));
        self::assertSame('Wann?', $data->faqRows[2]->question);
        self::assertTrue($data->faqRows[3]->isEmpty());
    }

    public function test_the_faq_rows_stop_at_twenty(): void
    {
        $faq = array_fill(0, 19, ['question' => 'Frage?', 'answer' => 'Antwort.']);

        self::assertCount(20, LandingPageData::fromEdit($this->edit([], $faq))->faqRows);
        self::assertCount(3, LandingPageData::blank()->faqRows);
        self::assertCount(3, LandingPageData::blank()->sectionRows);
    }

    public function test_the_lists_drop_empty_rows_and_keep_the_order(): void
    {
        $data = LandingPageData::blank();
        $data->sectionRows[2] = LandingPageSectionData::of('Zweiter', 'Text zwei');
        $data->sectionRows[3] = LandingPageSectionData::of('  ', '');
        $data->faqRows[1] = LandingPageFaqData::of('Warum?', 'Darum.');
        $data->faqRows[3] = LandingPageFaqData::of('Wann?', 'Jetzt.');

        self::assertSame([['heading' => 'Zweiter', 'body' => 'Text zwei']], $data->sections());
        self::assertSame([['question' => 'Warum?', 'answer' => 'Darum.'], ['question' => 'Wann?', 'answer' => 'Jetzt.']], $data->faq());
    }

    public function test_a_loaded_page_round_trips_its_lists(): void
    {
        $sections = [['heading' => 'Erster', 'body' => 'Text eins'], ['heading' => 'Zweiter', 'body' => 'Text zwei']];
        $faq = [['question' => 'Warum?', 'answer' => 'Darum.']];

        $data = LandingPageData::fromEdit($this->edit($sections, $faq));

        self::assertSame($sections, $data->sections());
        self::assertSame($faq, $data->faq());
        self::assertSame([], $this->messages($data));
    }

    public function test_a_half_filled_row_is_refused_on_its_empty_field(): void
    {
        $data = LandingPageData::blank();
        $data->slug = 'zuerich';
        $data->name = 'Zürich';
        $data->sectionRows[1] = LandingPageSectionData::of('Nur Überschrift', null);
        $data->faqRows[2] = LandingPageFaqData::of(null, 'Nur Antwort.');

        self::assertSame([
            'sectionRows[1].body' => 'cms.landing.section.incomplete',
            'faqRows[2].question' => 'cms.landing.faq.incomplete',
        ], $this->messages($data));
    }

    public function test_slug_name_and_limits_are_checked(): void
    {
        $data = LandingPageData::blank();
        $data->slug = 'Zürich/';
        $data->name = null;
        $data->metaDescription = str_repeat('a', 321);

        self::assertSame([
            'slug' => 'cms.landing.slug.format',
            'name' => 'cms.landing.name.required',
            'metaDescription' => 'cms.landing.too_long',
        ], $this->messages($data));
    }

    /**
     * @return array<string, string> property path → message template
     */
    private function messages(LandingPageData $data): array
    {
        $messages = [];
        /** @var ConstraintViolationInterface $violation */
        foreach ($this->validator()->validate($data) as $violation) {
            $messages[$violation->getPropertyPath()] = $violation->getMessageTemplate();
        }

        return $messages;
    }

    private function validator(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    /**
     * @param list<array{heading: string, body: string}>    $sections
     * @param list<array{question: string, answer: string}> $faq
     */
    private function edit(array $sections, array $faq): LandingPageEdit
    {
        return new LandingPageEdit(
            '0190a5b4-0000-7000-8000-000000000001', 'zuerich', 'Zürich', LandingPageType::Region, 'zuerich', [], null,
            'hochzeitslocation zürich', false, 'Ein Titel', null, null, null, $sections, $faq, '1765000000',
        );
    }
}
