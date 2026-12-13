<?php

declare(strict_types=1);

namespace App\Shared\Twig;

use App\Shared\Markdown\MarkdownRenderer;
use Twig\Attribute\AsTwigFilter;

/**
 * `staff_markdown`: staff Markdown stored outside content blocks (#66's landing page texts) as safe
 * HTML for a public page. MarkdownRenderer escapes HTML input and drops unsafe links; a page has
 * one h1, so `#` steps down to h2, as ContentBlocks does for its blocks.
 */
final class StaffMarkdownExtension
{
    public function __construct(private readonly MarkdownRenderer $markdown)
    {
    }

    #[AsTwigFilter('staff_markdown', isSafe: ['html'])]
    public function render(string $markdown): string
    {
        return (string) preg_replace('~<(/?)h1>~', '<$1h2>', $this->markdown->render($markdown));
    }
}
