<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\LandingPageEdit;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The landing editor (#76): the page's texts, its slug, name and main keyword, and the stale
 * token of the page as loaded (#75). Type, region, criteria and parent are not in the form;
 * the controller passes them back as loaded (P4). The limits equal SaveLandingPageHandler's,
 * so a long text is a 422 on its field before the handler sees it. Sections are three rows,
 * the FAQ the stored entries plus three empty rows (at most twenty); an empty row is dropped,
 * a half-filled one refused.
 */
final class LandingPageData
{
    use CarriesLoadedAt;

    public const int MAX_SLUG_LENGTH = 64;
    public const int MAX_LINE_LENGTH = 120;
    public const int MAX_META_DESCRIPTION_LENGTH = 320;
    public const int MAX_TEXT_LENGTH = 5000;
    public const int MAX_HEADING_LENGTH = 120;
    public const int MAX_QUESTION_LENGTH = 200;
    public const int SECTION_ROWS = 3;
    public const int EMPTY_FAQ_ROWS = 3;
    public const int MAX_FAQ_ROWS = 20;
    /** chk_landing_pages_slug: one or two segments of lower-case words joined by single hyphens. */
    public const string SLUG_PATTERN = '/\A[a-z0-9]+(-[a-z0-9]+)*(\/[a-z0-9]+(-[a-z0-9]+)*)?\z/';

    #[Assert\NotBlank(message: 'cms.landing.slug.required')]
    #[Assert\Length(max: self::MAX_SLUG_LENGTH, maxMessage: 'cms.landing.too_long')]
    #[Assert\Regex(pattern: self::SLUG_PATTERN, message: 'cms.landing.slug.format', normalizer: 'mb_scrub')]
    public ?string $slug = null;

    #[Assert\NotBlank(message: 'cms.landing.name.required')]
    #[Assert\Length(max: self::MAX_LINE_LENGTH, maxMessage: 'cms.landing.too_long')]
    public ?string $name = null;

    #[Assert\Length(max: self::MAX_LINE_LENGTH, maxMessage: 'cms.landing.too_long')]
    public ?string $mainKeyword = null;

    public bool $indexable = true;

    #[Assert\Length(max: self::MAX_LINE_LENGTH, maxMessage: 'cms.landing.too_long')]
    public ?string $title = null;

    #[Assert\Length(max: self::MAX_META_DESCRIPTION_LENGTH, maxMessage: 'cms.landing.too_long')]
    public ?string $metaDescription = null;

    #[Assert\Length(max: self::MAX_LINE_LENGTH, maxMessage: 'cms.landing.too_long')]
    public ?string $h1 = null;

    #[Assert\Length(max: self::MAX_TEXT_LENGTH, maxMessage: 'cms.landing.too_long')]
    public ?string $intro = null;

    /** @var array<int, LandingPageSectionData> keyed 1 to 3, the form's child names */
    #[Assert\Valid]
    public array $sectionRows = [];

    /** @var array<int, LandingPageFaqData> keyed from 1, the form's child names */
    #[Assert\Valid]
    public array $faqRows = [];

    /**
     * A new page: three empty section rows and three empty FAQ rows. Its token is '0', which
     * the controller does not pass on: a new page has nothing to compare.
     */
    public static function blank(): self
    {
        $data = new self();
        $data->loadedAt = '0';

        return self::withRows($data, [], []);
    }

    public static function fromEdit(LandingPageEdit $edit): self
    {
        $data = new self();
        $data->loadedAt = $edit->loadedAt;
        $data->slug = $edit->slug;
        $data->name = $edit->name;
        $data->mainKeyword = $edit->mainKeyword;
        $data->indexable = $edit->indexable;
        $data->title = $edit->title;
        $data->metaDescription = $edit->metaDescription;
        $data->h1 = $edit->h1;
        $data->intro = $edit->intro;

        return self::withRows($data, $edit->sections, $edit->faq);
    }

    /**
     * The filled section rows in order, as SaveLandingPage takes them.
     *
     * @return list<array{heading: string, body: string}>
     */
    public function sections(): array
    {
        $sections = [];
        foreach ($this->sectionRows as $row) {
            if (!$row->isEmpty()) {
                $sections[] = ['heading' => (string) $row->heading, 'body' => (string) $row->body];
            }
        }

        return $sections;
    }

    /**
     * The filled FAQ rows in order, as SaveLandingPage takes them.
     *
     * @return list<array{question: string, answer: string}>
     */
    public function faq(): array
    {
        $faq = [];
        foreach ($this->faqRows as $row) {
            if (!$row->isEmpty()) {
                $faq[] = ['question' => (string) $row->question, 'answer' => (string) $row->answer];
            }
        }

        return $faq;
    }

    /**
     * The stale token as the form sent it back.
     */
    public function loadedAt(): string
    {
        return $this->token();
    }

    public static function isBlank(?string $value): bool
    {
        return null === $value || '' === trim($value);
    }

    /**
     * @param list<array{heading: string, body: string}>    $sections
     * @param list<array{question: string, answer: string}> $faq
     */
    private static function withRows(self $data, array $sections, array $faq): self
    {
        for ($i = 1; $i <= self::SECTION_ROWS; ++$i) {
            $section = $sections[$i - 1] ?? null;
            $data->sectionRows[$i] = LandingPageSectionData::of($section['heading'] ?? null, $section['body'] ?? null);
        }
        $rows = min(self::MAX_FAQ_ROWS, \count($faq) + self::EMPTY_FAQ_ROWS);
        for ($i = 1; $i <= $rows; ++$i) {
            $entry = $faq[$i - 1] ?? null;
            $data->faqRows[$i] = LandingPageFaqData::of($entry['question'] ?? null, $entry['answer'] ?? null);
        }

        return $data;
    }
}
