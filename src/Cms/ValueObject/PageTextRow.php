<?php

declare(strict_types=1);

namespace App\Cms\ValueObject;

/**
 * One data row of the «Toni Texte» sheet (#75), as `PageTextSheet` read it.
 *
 * `line` is the sheet's row number (the header is row 1; a cell with a line break does not
 * add one). The texts are trimmed, an empty cell is null. `sections` holds the complete
 * heading/text pairs in sheet order; a half pair is left out and named in `problems`.
 * `faq` is null when column W could not be split into questions and answers (the page's
 * FAQ then stays as it is), `[]` for an empty cell.
 */
final readonly class PageTextRow
{
    /**
     * @param list<array{heading: string, body: string}>         $sections
     * @param list<array{question: string, answer: string}>|null $faq
     * @param list<string>                                       $problems e.g. "section 2 has a heading without text"
     */
    public function __construct(
        public int $line,
        public string $status,
        public string $url,
        public ?string $title,
        public ?string $metaDescription,
        public ?string $h1,
        public ?string $intro,
        public array $sections,
        public ?array $faq,
        public array $problems,
    ) {
    }

    /** Status "fertig", in any case, spaces around ignored. */
    public function isFertig(): bool
    {
        return 'fertig' === mb_strtolower(trim($this->status));
    }

    /**
     * The landing-page slug the URL names: one leading and one trailing `/` dropped, no case
     * folding. Null for `/` and an empty URL, which name no landing page.
     */
    public function slug(): ?string
    {
        $slug = trim($this->url);
        if (str_starts_with($slug, '/')) {
            $slug = substr($slug, 1);
        }
        if (str_ends_with($slug, '/')) {
            $slug = substr($slug, 0, -1);
        }

        return '' === $slug ? null : $slug;
    }
}
