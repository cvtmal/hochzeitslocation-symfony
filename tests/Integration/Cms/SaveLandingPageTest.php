<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Command\SaveLandingPage;
use App\Cms\Entity\LandingPage;
use App\Cms\Exception\InvalidLandingPage;
use App\Cms\Exception\LandingPageSlugReserved;
use App\Cms\Exception\LandingPageSlugTaken;
use App\Cms\Exception\LandingPageStale;
use App\Cms\Repository\LandingPageRepository;
use App\Shared\ValueObject\LandingPageType;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * SaveLandingPage on the bus, against the 52 seeded pages (#66): create and revise, the
 * refusals, the `{}` of a page without criteria through the ORM, the purge and the audit row.
 */
final class SaveLandingPageTest extends KernelTestCase
{
    use RollsBackDatabase;

    private const array SECTION = ['heading' => 'Feiern im Schloss', 'body' => 'Ein **Saal** mit Aussicht.'];
    private const array FAQ_ENTRY = ['question' => 'Was kostet ein Schloss?', 'answer' => 'Das hängt vom Schloss ab.'];

    public function test_a_new_page_is_stored_trimmed_with_its_criteria_as_given(): void
    {
        $id = $this->answer(new SaveLandingPage(
            null, 'burg', '  Burg  ', LandingPageType::Kind, null, ['kind' => ['castle'], 'capacity_min' => '80'], 'schloss',
            ' hochzeit auf der burg ', false, 'Hochzeit auf der Burg', "  \n", ' Burgen für eure Hochzeit ', "Feiert auf einer **Burg**.\n",
            [['heading' => ' Feiern im Schloss ', 'body' => " Ein **Saal** mit Aussicht.\n"]], [self::FAQ_ENTRY],
        ));

        self::assertIsString($id);
        self::assertSame([
            'slug' => 'burg',
            'name' => 'Burg',
            'type' => 'kind',
            'region' => null,
            'criteria' => ['capacity_min' => '80', 'kind' => ['castle']],
            'parent' => 'schloss',
            'main_keyword' => 'hochzeit auf der burg',
            'indexable' => false,
            'title' => 'Hochzeit auf der Burg',
            'meta_description' => null,
            'h1' => 'Burgen für eure Hochzeit',
            'intro' => 'Feiert auf einer **Burg**.',
            'sections' => [['body' => 'Ein **Saal** mit Aussicht.', 'heading' => 'Feiern im Schloss']],
            'faq' => [['answer' => 'Das hängt vom Schloss ab.', 'question' => 'Was kostet ein Schloss?']],
        ], $this->row($id));
    }

    public function test_a_page_is_revised_and_keeps_its_id(): void
    {
        $id = $this->pageId('schloss');

        $answer = $this->answer(new SaveLandingPage(
            $id, 'schloss-burg', 'Schloss und Burg', LandingPageType::Modifier, null, ['setting' => ['mountains']], 'berge',
            null, true, null, 'Schlösser und Burgen.', null, null, [self::SECTION, self::SECTION, self::SECTION], [],
        ));

        self::assertSame($id, $answer);
        self::assertSame(0, $this->rows('schloss'));
        self::assertSame([
            'slug' => 'schloss-burg',
            'name' => 'Schloss und Burg',
            'type' => 'modifier',
            'region' => null,
            'criteria' => ['setting' => ['mountains']],
            'parent' => 'berge',
            'main_keyword' => null,
            'indexable' => true,
            'title' => null,
            'meta_description' => 'Schlösser und Burgen.',
            'h1' => null,
            'intro' => null,
            'sections' => array_fill(0, 3, ['body' => 'Ein **Saal** mit Aussicht.', 'heading' => 'Feiern im Schloss']),
            'faq' => [],
        ], $this->row($id));
    }

    public function test_a_page_keeps_its_own_slug_on_a_change(): void
    {
        $id = $this->pageId('schloss');

        self::assertSame($id, $this->answer($this->kind('schloss', $id)));
        self::assertSame(1, $this->rows('schloss'));
    }

    /**
     * A region page has no criteria: the entity must store `{}`, never the `[]` an empty PHP
     * array encodes to (chk_landing_pages_shape), when it is new, revised, and revised after
     * the ORM loaded it with an empty array.
     */
    public function test_a_region_page_stores_empty_criteria_as_an_object_through_the_orm(): void
    {
        $id = $this->answer($this->region('zuerich-stadt', 'zuerich'));
        self::assertIsString($id);
        $this->assertCriteriaStoredAsAnObject($id);

        // Revised right after its creation: the entity is still the one the handler built.
        $this->answer(new SaveLandingPage($id, 'zuerich-stadt', 'Stadt Zürich', LandingPageType::Region, 'zuerich', [], 'zuerich', null, true, null, null, null, null, [], []));
        $this->assertCriteriaStoredAsAnObject($id);

        // Revised after a fresh load: the entity now holds the `[]` Doctrine decoded.
        $loaded = $this->reloaded($id);
        self::assertSame('Stadt Zürich', $loaded->name());
        self::assertSame([], $loaded->criteria());
        self::assertSame('zuerich', $loaded->region()?->slug());
        self::assertSame('zuerich', $loaded->parent()?->slug());
        $this->answer(new SaveLandingPage($id, 'zuerich-stadt', 'Zürich Stadt', LandingPageType::Region, 'zuerich', [], null, null, true, null, null, null, null, [], []));
        $this->assertCriteriaStoredAsAnObject($id);

        $reloaded = $this->reloaded($id);
        self::assertSame('Zürich Stadt', $reloaded->name());
        self::assertSame([], $reloaded->criteria());
        self::assertNull($reloaded->parent());
    }

    public function test_a_seeded_region_page_is_revised_and_keeps_its_empty_criteria(): void
    {
        $id = $this->pageId('luzern');

        $this->answer(new SaveLandingPage($id, 'luzern', 'Luzern', LandingPageType::Region, 'luzern', [], 'vierwaldstaettersee', 'hochzeitslocation luzern', true, 'Heiraten in Luzern', null, null, null, [], [self::FAQ_ENTRY]));

        $this->assertCriteriaStoredAsAnObject($id);
        $page = $this->reloaded($id);
        self::assertSame([], $page->criteria());
        self::assertSame('Heiraten in Luzern', $page->title());
        // JSONB keeps its own key order (`answer` before `question`), so not assertSame.
        self::assertEquals([self::FAQ_ENTRY], $page->faq());
    }

    #[DataProvider('reservedSlugs')]
    public function test_a_reserved_first_segment_is_refused(string $slug, LandingPageType $type, ?string $region): void
    {
        $this->refusal(new SaveLandingPage(null, $slug, 'Testseite', $type, $region, ['kind' => ['castle']], null, null, true, null, null, null, null, [], []), LandingPageSlugReserved::class);

        self::assertSame(0, $this->rows($slug));
    }

    /**
     * @return iterable<string, array{string, LandingPageType, ?string}>
     */
    public static function reservedSlugs(): iterable
    {
        yield 'locations' => ['locations', LandingPageType::Kind, null];
        yield 'admin' => ['admin', LandingPageType::Kind, null];
        yield 'admin/hochzeitssaal' => ['admin/hochzeitssaal', LandingPageType::Combo, 'zuerich'];
    }

    public function test_the_second_slug_segment_is_not_compared_with_the_reserved_paths(): void
    {
        $seeded = $this->pageId('zuerich/hochzeitssaal');
        self::assertSame($seeded, $this->answer(new SaveLandingPage($seeded, 'zuerich/hochzeitssaal', 'Hochzeitssaal Zürich', LandingPageType::Combo, 'zuerich', ['kind' => ['hall'], 'capacity_min' => '80'], 'zuerich', 'hochzeitssaal zürich', true, null, null, null, null, [], [])));

        // #76: the second segment is always `hochzeitssaal`, which is not reserved; `bern/admin`
        // is refused as a combo slug now (test_a_two_segment_slug_must_end_in_hochzeitssaal).
        $id = $this->answer(new SaveLandingPage(null, 'bern/hochzeitssaal', 'Hochzeitssaal Bern', LandingPageType::Combo, 'bern', ['kind' => ['hall']], 'bern', null, true, null, null, null, null, [], []));

        self::assertIsString($id);
        self::assertSame(1, $this->rows('bern/hochzeitssaal'));
        self::assertSame('bern', $this->row($id)['region']);
    }

    public function test_a_two_segment_slug_must_end_in_hochzeitssaal(): void
    {
        $refusal = $this->refusal(new SaveLandingPage(null, 'bern/admin', 'Admin Bern', LandingPageType::Combo, 'bern', ['kind' => ['hall']], 'bern', null, true, null, null, null, null, [], []), InvalidLandingPage::class);

        self::assertSame(InvalidLandingPage::comboSlug('bern/admin', 'hochzeitssaal')->getMessage(), $refusal->getMessage());
        self::assertSame(0, $this->rows('bern/admin'));

        $seeded = $this->pageId('zuerich/hochzeitssaal');
        $this->refusal(new SaveLandingPage($seeded, 'zuerich/saal', 'Hochzeitssaal Zürich', LandingPageType::Combo, 'zuerich', ['kind' => ['hall'], 'capacity_min' => '80'], 'zuerich', null, true, null, null, null, null, [], []), InvalidLandingPage::class);
        self::assertSame(1, $this->rows('zuerich/hochzeitssaal'));
    }

    #[DataProvider('publicDirectorySlugs')]
    public function test_admin_and_media_are_refused(string $slug): void
    {
        $this->refusal($this->kind($slug), LandingPageSlugReserved::class);

        self::assertSame(0, $this->rows($slug));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function publicDirectorySlugs(): iterable
    {
        yield 'admin' => ['admin'];
        yield 'media' => ['media'];
        yield 'assets' => ['assets'];
        yield 'admin-build' => ['admin-build'];
    }

    public function test_a_renamed_page_keeps_its_old_slug_in_the_history(): void
    {
        $id = $this->pageId('schloss');

        self::assertSame($id, $this->answer($this->kind('schloss-und-burg', $id)));

        self::assertSame(['schloss'], $this->history($id));
        self::assertSame(0, $this->rows('schloss'));
        self::assertSame(1, $this->rows('schloss-und-burg'));
    }

    public function test_an_unchanged_slug_writes_no_history(): void
    {
        $id = $this->pageId('schloss');

        $this->answer($this->kind('schloss', $id));

        self::assertSame([], $this->history($id));
    }

    public function test_taking_back_an_old_slug_removes_it_from_the_history(): void
    {
        $id = $this->pageId('schloss');
        $this->answer($this->kind('schloss-und-burg', $id));
        $this->em->clear();

        self::assertSame($id, $this->answer($this->kind('schloss', $id)));

        self::assertSame(['schloss-und-burg'], $this->history($id));
        self::assertSame(1, $this->rows('schloss'));
    }

    public function test_a_slug_in_another_pages_history_is_taken(): void
    {
        $id = $this->pageId('schloss');
        $this->answer($this->kind('schloss-und-burg', $id));
        $this->em->clear();

        $refusal = $this->refusal($this->kind('schloss'), LandingPageSlugTaken::class);
        self::assertSame(LandingPageSlugTaken::forSlug('schloss')->getMessage(), $refusal->getMessage());
        $this->refusal($this->kind('schloss', $this->pageId('weingut')), LandingPageSlugTaken::class);

        self::assertSame(0, $this->rows('schloss'));
        self::assertSame(1, $this->rows('weingut'));
        self::assertSame(['schloss'], $this->history($id));
    }

    public function test_a_taken_slug_is_refused(): void
    {
        $this->refusal($this->kind('luzern'), LandingPageSlugTaken::class);
        self::assertSame(1, $this->rows('luzern'));

        $this->refusal($this->kind('weingut', $this->pageId('schloss')), LandingPageSlugTaken::class);
        self::assertSame(1, $this->rows('schloss'));
    }

    #[DataProvider('malformedSlugs')]
    public function test_a_malformed_slug_is_refused(string $slug): void
    {
        $refusal = $this->refusal($this->kind($slug), InvalidLandingPage::class);

        self::assertSame(InvalidLandingPage::slugFormat($slug, 64)->getMessage(), $refusal->getMessage());
        self::assertSame(0, $this->rows($slug));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedSlugs(): iterable
    {
        foreach (['Zürich', 'a--b', '-a', 'a//b', 'a/b/c', '/a', 'a/'] as $slug) {
            yield $slug => [$slug];
        }
        yield 'a closing line feed' => ["a\n"];
        yield '65 characters' => [str_repeat('a', 65)];
    }

    public function test_a_slug_of_64_characters_is_stored(): void
    {
        $slug = str_repeat('a', 64);

        self::assertIsString($this->answer($this->kind($slug)));
        self::assertSame(1, $this->rows($slug));
    }

    public function test_four_sections_are_refused(): void
    {
        $refusal = $this->refusal($this->withTexts(sections: [self::SECTION, self::SECTION, self::SECTION, self::SECTION]), InvalidLandingPage::class);

        self::assertSame(InvalidLandingPage::tooManySections(3)->getMessage(), $refusal->getMessage());
        self::assertSame(0, $this->rows('burg'));
    }

    /**
     * @param array<mixed> $sections
     */
    #[DataProvider('malformedSections')]
    public function test_a_section_needs_exactly_a_heading_and_a_body(array $sections, int $number): void
    {
        $refusal = $this->refusal($this->withTexts(sections: $sections), InvalidLandingPage::class);

        self::assertSame(InvalidLandingPage::section($number)->getMessage(), $refusal->getMessage());
        self::assertSame(0, $this->rows('burg'));
    }

    /**
     * @return iterable<string, array{array<mixed>, int}>
     */
    public static function malformedSections(): iterable
    {
        yield 'no body' => [[['heading' => 'Feiern']], 1];
        yield 'a blank heading' => [[self::SECTION, ['heading' => '  ', 'body' => 'Text']], 2];
        yield 'a blank body' => [[['heading' => 'Feiern', 'body' => "\n"]], 1];
        yield 'a third key' => [[self::SECTION + ['image' => 'x.jpg']], 1];
        yield 'a text, not a pair' => [['Feiern'], 1];
        yield 'a body that is no text' => [[['heading' => 'Feiern', 'body' => ['Text']]], 1];
        yield 'a heading above 120 characters' => [[['heading' => str_repeat('a', 121), 'body' => 'Text']], 1];
        yield 'a body above 5000 characters' => [[['heading' => 'Feiern', 'body' => str_repeat('a', 5001)]], 1];
    }

    public function test_sections_and_faq_must_be_lists(): void
    {
        $refusal = $this->refusal($this->withTexts(sections: ['first' => self::SECTION]), InvalidLandingPage::class);
        self::assertSame(InvalidLandingPage::tooManySections(3)->getMessage(), $refusal->getMessage());

        $refusal = $this->refusal($this->withTexts(faq: ['first' => self::FAQ_ENTRY]), InvalidLandingPage::class);
        self::assertSame(InvalidLandingPage::tooManyFaqEntries(20)->getMessage(), $refusal->getMessage());

        $refusal = $this->refusal($this->withTexts(faq: array_fill(0, 21, self::FAQ_ENTRY)), InvalidLandingPage::class);
        self::assertSame(InvalidLandingPage::tooManyFaqEntries(20)->getMessage(), $refusal->getMessage());
    }

    /**
     * @param array<mixed> $faq
     */
    #[DataProvider('malformedFaq')]
    public function test_an_faq_entry_needs_exactly_a_question_and_an_answer(array $faq, int $number): void
    {
        $refusal = $this->refusal($this->withTexts(faq: $faq), InvalidLandingPage::class);

        self::assertSame(InvalidLandingPage::faqEntry($number)->getMessage(), $refusal->getMessage());
        self::assertSame(0, $this->rows('burg'));
    }

    /**
     * @return iterable<string, array{array<mixed>, int}>
     */
    public static function malformedFaq(): iterable
    {
        yield 'no answer' => [[self::FAQ_ENTRY, ['question' => 'Was kostet es?']], 2];
        yield 'a blank question' => [[['question' => ' ', 'answer' => 'Viel.']], 1];
        yield 'a section instead' => [[self::SECTION], 1];
        yield 'a question above 200 characters' => [[['question' => str_repeat('a', 201), 'answer' => 'Viel.']], 1];
    }

    /**
     * chk_landing_pages_shape, refused before the database is asked.
     *
     * @param array<mixed> $criteria
     */
    #[DataProvider('shapeViolations')]
    public function test_a_type_that_does_not_fit_region_and_criteria_is_refused(LandingPageType $type, ?string $region, array $criteria, string $message): void
    {
        $refusal = $this->refusal(new SaveLandingPage(null, 'burg', 'Burg', $type, $region, $criteria, null, null, true, null, null, null, null, [], []), InvalidLandingPage::class);

        self::assertSame($message, $refusal->getMessage());
        self::assertSame(0, $this->rows('burg'));
    }

    /**
     * @return iterable<string, array{LandingPageType, ?string, array<mixed>, string}>
     */
    public static function shapeViolations(): iterable
    {
        $criteria = ['kind' => ['castle']];

        yield 'a region page without a region' => [LandingPageType::Region, null, [], InvalidLandingPage::regionRequired(LandingPageType::Region)->getMessage()];
        yield 'a region page with criteria' => [LandingPageType::Region, 'zuerich', $criteria, InvalidLandingPage::criteriaNotAllowed(LandingPageType::Region)->getMessage()];
        yield 'a kind page with a region' => [LandingPageType::Kind, 'zuerich', $criteria, InvalidLandingPage::regionNotAllowed(LandingPageType::Kind)->getMessage()];
        yield 'a kind page without criteria' => [LandingPageType::Kind, null, [], InvalidLandingPage::criteriaRequired(LandingPageType::Kind)->getMessage()];
        yield 'a modifier page with a region' => [LandingPageType::Modifier, 'zuerich', $criteria, InvalidLandingPage::regionNotAllowed(LandingPageType::Modifier)->getMessage()];
        yield 'a modifier page without criteria' => [LandingPageType::Modifier, null, [], InvalidLandingPage::criteriaRequired(LandingPageType::Modifier)->getMessage()];
        yield 'a combination without a region' => [LandingPageType::Combo, null, $criteria, InvalidLandingPage::regionRequired(LandingPageType::Combo)->getMessage()];
        yield 'a combination without criteria' => [LandingPageType::Combo, 'zuerich', [], InvalidLandingPage::criteriaRequired(LandingPageType::Combo)->getMessage()];
        yield 'a region that does not exist' => [LandingPageType::Combo, 'atlantis', $criteria, InvalidLandingPage::unknownRegion('atlantis')->getMessage()];
    }

    /**
     * No CHECK says the criteria are a JSON object of texts and text lists; the handler does.
     *
     * @param array<mixed> $criteria
     */
    #[DataProvider('malformedCriteria')]
    public function test_criteria_must_map_parameters_to_texts_or_text_lists(array $criteria): void
    {
        $refusal = $this->refusal(new SaveLandingPage(null, 'burg', 'Burg', LandingPageType::Kind, null, $criteria, null, null, true, null, null, null, null, [], []), InvalidLandingPage::class);

        self::assertSame(InvalidLandingPage::criteriaShape()->getMessage(), $refusal->getMessage());
        self::assertSame(0, $this->rows('burg'));
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function malformedCriteria(): iterable
    {
        yield 'a list' => [['castle']];
        yield 'a numeric parameter name' => [['7' => 'castle']];
        yield 'an empty parameter name' => [['' => 'castle']];
        yield 'a number' => [['capacity_min' => 80]];
        yield 'a null' => [['kind' => null]];
        yield 'an empty text' => [['q' => '']];
        yield 'an empty list' => [['kind' => []]];
        yield 'a keyed list' => [['kind' => ['a' => 'castle']]];
        yield 'a list of lists' => [['kind' => [['castle']]]];
        yield 'a list with a number' => [['kind' => ['castle', 3]]];
        yield 'invalid UTF-8' => [['q' => "Schlo\xDF"]];
        yield 'a NUL' => [['kind' => ["castle\0"]]];
    }

    public function test_the_texts_have_limits(): void
    {
        $long = str_repeat('ä', 121);

        self::assertSame(InvalidLandingPage::name(120)->getMessage(), $this->refusal(new SaveLandingPage(null, 'burg', "  \n", LandingPageType::Kind, null, ['kind' => ['castle']], null, null, true, null, null, null, null, [], []), InvalidLandingPage::class)->getMessage());
        self::assertSame(InvalidLandingPage::tooLong('name', 120)->getMessage(), $this->refusal(new SaveLandingPage(null, 'burg', $long, LandingPageType::Kind, null, ['kind' => ['castle']], null, null, true, null, null, null, null, [], []), InvalidLandingPage::class)->getMessage());
        self::assertSame(InvalidLandingPage::tooLong('main keyword', 120)->getMessage(), $this->refusal($this->withTexts(mainKeyword: $long), InvalidLandingPage::class)->getMessage());
        self::assertSame(InvalidLandingPage::tooLong('title', 120)->getMessage(), $this->refusal($this->withTexts(title: $long), InvalidLandingPage::class)->getMessage());
        self::assertSame(InvalidLandingPage::tooLong('meta description', 320)->getMessage(), $this->refusal($this->withTexts(metaDescription: str_repeat('ä', 321)), InvalidLandingPage::class)->getMessage());
        self::assertSame(InvalidLandingPage::tooLong('h1', 120)->getMessage(), $this->refusal($this->withTexts(h1: $long), InvalidLandingPage::class)->getMessage());
        self::assertSame(InvalidLandingPage::tooLong('intro', 5000)->getMessage(), $this->refusal($this->withTexts(intro: str_repeat('ä', 5001)), InvalidLandingPage::class)->getMessage());
        self::assertSame(InvalidLandingPage::unreadable('title')->getMessage(), $this->refusal($this->withTexts(title: "Schlo\xDF"), InvalidLandingPage::class)->getMessage());
        self::assertSame(InvalidLandingPage::unreadable('intro')->getMessage(), $this->refusal($this->withTexts(intro: "Schloss\0"), InvalidLandingPage::class)->getMessage());
        self::assertSame(0, $this->rows('burg'));

        $id = $this->answer($this->withTexts(mainKeyword: str_repeat('ä', 120), title: str_repeat('ä', 120), metaDescription: str_repeat('ä', 320), h1: str_repeat('ä', 120), intro: str_repeat('ä', 5000)));
        self::assertIsString($id);
        self::assertSame(str_repeat('ä', 320), $this->row($id)['meta_description']);
    }

    public function test_an_unknown_page_and_an_unknown_parent_are_refused(): void
    {
        $unknown = '019a0000-0000-7000-8000-0000000000ff';

        self::assertSame(InvalidLandingPage::unknown($unknown)->getMessage(), $this->refusal($this->kind('burg', $unknown), InvalidLandingPage::class)->getMessage());
        self::assertSame(InvalidLandingPage::unknown('keine-uuid')->getMessage(), $this->refusal($this->kind('burg', 'keine-uuid'), InvalidLandingPage::class)->getMessage());
        self::assertSame(InvalidLandingPage::unknownParent('atlantis')->getMessage(), $this->refusal($this->kind('burg', null, 'atlantis'), InvalidLandingPage::class)->getMessage());
        // A new page is not stored yet, so it cannot be its own parent.
        self::assertSame(InvalidLandingPage::unknownParent('burg')->getMessage(), $this->refusal($this->kind('burg', null, 'burg'), InvalidLandingPage::class)->getMessage());
        self::assertSame(0, $this->rows('burg'));
    }

    public function test_a_parent_loop_is_refused(): void
    {
        $hub = $this->pageId('vierwaldstaettersee');

        $below = $this->refusal(new SaveLandingPage($hub, 'vierwaldstaettersee', 'Vierwaldstättersee', LandingPageType::Region, 'vierwaldstaettersee', [], 'luzern', null, true, null, null, null, null, [], []), InvalidLandingPage::class);
        $itself = $this->refusal(new SaveLandingPage($hub, 'vierwaldstaettersee', 'Vierwaldstättersee', LandingPageType::Region, 'vierwaldstaettersee', [], 'vierwaldstaettersee', null, true, null, null, null, null, [], []), InvalidLandingPage::class);

        self::assertSame(InvalidLandingPage::parentLoop()->getMessage(), $below->getMessage());
        self::assertSame(InvalidLandingPage::parentLoop()->getMessage(), $itself->getMessage());
        self::assertNull($this->connection->fetchOne('SELECT parent_id FROM landing_pages WHERE id = :id', ['id' => $hub]));
    }

    public function test_each_save_purges_the_listings_once_and_a_refusal_never(): void
    {
        $purges = $this->purger()->listings;

        $this->refusal($this->kind('admin'), LandingPageSlugReserved::class);
        $this->refusal($this->kind('luzern'), LandingPageSlugTaken::class);
        self::assertSame($purges, $this->purger()->listings);

        $id = $this->answer($this->kind('burg'));
        self::assertSame($purges + 1, $this->purger()->listings);

        self::assertIsString($id);
        $this->answer($this->kind('burg', $id));
        self::assertSame($purges + 2, $this->purger()->listings);
    }

    public function test_the_audit_row_names_the_page_by_its_slug_and_no_text(): void
    {
        $id = $this->answer($this->withTexts(title: 'Ein geheimer Titel', intro: 'Ein geheimer Text', sections: [self::SECTION], faq: [self::FAQ_ENTRY]));
        self::assertIsString($id);
        $this->answer(new SaveLandingPage($id, 'burg', 'Burg', LandingPageType::Kind, null, ['kind' => ['castle']], null, null, false, null, null, null, null, [], []));
        $this->refusal($this->kind('admin'), LandingPageSlugReserved::class);

        $rows = $this->connection->fetchAllAssociative("SELECT command, subject_type, subject_id, changes::text AS changes FROM admin_audit_log WHERE subject_type = 'landing_page' ORDER BY created_at, id");
        $rows = array_map(static function (array $row): array {
            self::assertIsString($row['changes']);
            $changes = json_decode($row['changes'], true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($changes);
            ksort($changes);

            return ['command' => $row['command'], 'subject_type' => $row['subject_type'], 'subject_id' => $row['subject_id'], 'changes' => $changes];
        }, $rows);

        self::assertSame([
            ['command' => SaveLandingPage::class, 'subject_type' => 'landing_page', 'subject_id' => 'burg', 'changes' => ['created' => true, 'indexable' => true, 'type' => 'kind']],
            ['command' => SaveLandingPage::class, 'subject_type' => 'landing_page', 'subject_id' => 'burg', 'changes' => ['created' => false, 'indexable' => false, 'type' => 'kind']],
        ], $rows);
        self::assertStringNotContainsString('geheim', (string) $this->connection->fetchOne("SELECT string_agg(changes::text, ' ') FROM admin_audit_log"));
    }

    public function test_a_stale_token_is_refused(): void
    {
        $id = $this->answer($this->kind('burg'));
        self::assertIsString($id);
        $token = $this->token($id);
        // Reloaded, or the in-memory microseconds could round to the token minus one.
        $this->em->clear();

        $refusal = $this->refusal($this->staleChecked($id, 'Ein neuer Titel', (string) ((int) $token - 1)), LandingPageStale::class);

        self::assertSame(LandingPageStale::forSlug('burg')->getMessage(), $refusal->getMessage());
        self::assertNull($this->row($id)['title']);
        self::assertSame($token, $this->token($id));
    }

    public function test_a_fresh_token_is_accepted(): void
    {
        $id = $this->answer($this->kind('burg'));
        self::assertIsString($id);
        $token = $this->token($id);
        // updated_at is TIMESTAMP(0): reload, so the entity holds the stored, rounded value.
        $this->em->clear();

        self::assertSame($id, $this->answer($this->staleChecked($id, 'Ein neuer Titel', $token)));
        self::assertSame('Ein neuer Titel', $this->row($id)['title']);
    }

    public function test_a_new_page_ignores_the_token(): void
    {
        $id = $this->answer(new SaveLandingPage(null, 'burg', 'Testseite', LandingPageType::Kind, null, ['kind' => ['castle']], null, null, true, null, null, null, null, [], [], '1'));

        self::assertIsString($id);
        self::assertSame(1, $this->rows('burg'));
    }

    private function kind(string $slug, ?string $id = null, ?string $parentSlug = null): SaveLandingPage
    {
        return new SaveLandingPage($id, $slug, 'Testseite', LandingPageType::Kind, null, ['kind' => ['castle']], $parentSlug, null, true, null, null, null, null, [], []);
    }

    private function staleChecked(string $id, string $title, string $loadedAt): SaveLandingPage
    {
        return new SaveLandingPage($id, 'burg', 'Testseite', LandingPageType::Kind, null, ['kind' => ['castle']], null, null, true, $title, null, null, null, [], [], $loadedAt);
    }

    /**
     * The stale token as a reader takes it: `updated_at` in Unix seconds.
     */
    private function token(string $id): string
    {
        $token = $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM landing_pages WHERE id = :id', ['id' => $id]);
        self::assertIsNumeric($token);

        return (string) $token;
    }

    private function region(string $slug, string $regionSlug): SaveLandingPage
    {
        return new SaveLandingPage(null, $slug, 'Testregion', LandingPageType::Region, $regionSlug, [], null, null, true, null, null, null, null, [], []);
    }

    /**
     * @param array<mixed> $sections
     * @param array<mixed> $faq
     */
    private function withTexts(?string $mainKeyword = null, ?string $title = null, ?string $metaDescription = null, ?string $h1 = null, ?string $intro = null, array $sections = [], array $faq = []): SaveLandingPage
    {
        return new SaveLandingPage(null, 'burg', 'Burg', LandingPageType::Kind, null, ['kind' => ['castle']], null, $mainKeyword, true, $title, $metaDescription, $h1, $intro, $sections, $faq);
    }

    /**
     * The page as the table holds it, JSONB decoded with sorted keys (JSONB keeps its own order).
     *
     * @return array<string, mixed>
     */
    private function row(string $id): array
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT l.slug, l.name, l.type, r.slug AS region, l.criteria::text AS criteria, p.slug AS parent, l.main_keyword, l.indexable,
                   l.title, l.meta_description, l.h1, l.intro, l.sections::text AS sections, l.faq::text AS faq
            FROM landing_pages l
            LEFT JOIN regions r ON r.id = l.region_id
            LEFT JOIN landing_pages p ON p.id = l.parent_id
            WHERE l.id = :id
            SQL, ['id' => $id]);
        self::assertIsArray($row);

        foreach (['criteria', 'sections', 'faq'] as $column) {
            self::assertIsString($row[$column]);
            $decoded = json_decode($row[$column], true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($decoded);
            if ('criteria' === $column) {
                ksort($decoded);
            } else {
                $decoded = array_map(static function (mixed $item): mixed {
                    if (\is_array($item)) {
                        ksort($item);
                    }

                    return $item;
                }, $decoded);
            }
            $row[$column] = $decoded;
        }

        return $row;
    }

    private function assertCriteriaStoredAsAnObject(string $id): void
    {
        self::assertSame('{}', $this->connection->fetchOne('SELECT criteria::text FROM landing_pages WHERE id = :id', ['id' => $id]));
    }

    /**
     * The page from the database, not from the identity map.
     */
    private function reloaded(string $id): LandingPage
    {
        $this->em->clear();
        $pages = self::getContainer()->get(LandingPageRepository::class);
        self::assertInstanceOf(LandingPageRepository::class, $pages);
        $page = $pages->find($id);
        self::assertInstanceOf(LandingPage::class, $page);

        return $page;
    }

    private function pageId(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM landing_pages WHERE slug = :slug', ['slug' => $slug]);
        self::assertIsString($id);

        return $id;
    }

    /**
     * @return list<string> the page's former slugs, sorted
     */
    private function history(string $id): array
    {
        /** @var list<string> $slugs */
        $slugs = $this->connection->fetchFirstColumn('SELECT slug FROM landing_page_slug_history WHERE landing_page_id = :id ORDER BY slug', ['id' => $id]);

        return $slugs;
    }

    private function rows(string $slug): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM landing_pages WHERE slug = :slug', ['slug' => $slug]);
        self::assertIsNumeric($count);

        return (int) $count;
    }

    private function purger(): RecordingHttpCachePurger
    {
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);

        return $purger;
    }

    private function answer(object $command): mixed
    {
        return $this->bus()->dispatch($command)->last(HandledStamp::class)?->getResult();
    }

    /**
     * @template T of \Throwable
     *
     * @param class-string<T> $expected
     *
     * @return T
     */
    private function refusal(object $command, string $expected): \Throwable
    {
        try {
            $this->bus()->dispatch($command);
        } catch (HandlerFailedException $failure) {
            $refusal = $failure->getPrevious();
            self::assertInstanceOf($expected, $refusal);

            return $refusal;
        }

        self::fail('The command should have been refused.');
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
