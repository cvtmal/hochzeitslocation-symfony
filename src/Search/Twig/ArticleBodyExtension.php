<?php

declare(strict_types=1);

namespace App\Search\Twig;

use App\Search\ReadModel\ArticleImageQuery;
use App\Shared\Twig\StaffMarkdownExtension;
use Twig\Attribute\AsTwigFilter;
use Twig\Environment;

/**
 * `article_body`: an article's Markdown as `staff_markdown` renders it, with each uploaded image
 * (#24.6), written `![Beschreibung](bild:<basename>)`, as a `<picture>`
 * (`search/guide/_article_image.html.twig`). A basename without an image prints nothing.
 *
 * The pattern is CommonMark's own `<img>` for a `bild:` address (pinned in ArticleBodyExtensionTest).
 * It cannot match what staff typed: the renderer escapes raw HTML, so every `<` is its own.
 */
final class ArticleBodyExtension
{
    private const string IMAGE = '~<img src="bild:([^"]*)" alt="([^"]*)"(?: title="[^"]*")? />~';

    public function __construct(
        private readonly StaffMarkdownExtension $markdown,
        private readonly ArticleImageQuery $images,
    ) {
    }

    #[AsTwigFilter('article_body', needsEnvironment: true, isSafe: ['html'])]
    public function render(Environment $twig, string $markdown): string
    {
        $html = $this->markdown->render($markdown);
        if (0 === (int) preg_match_all(self::IMAGE, $html, $matches)) {
            return $html;
        }
        $images = $this->images->byBasenames(array_values(array_unique($matches[1])));

        return (string) preg_replace_callback(
            self::IMAGE,
            static function (array $match) use ($twig, $images): string {
                $image = $images[$match[1]] ?? null;

                return null === $image ? '' : trim($twig->render('search/guide/_article_image.html.twig', [
                    'image' => $image,
                    'alt' => htmlspecialchars_decode($match[2], \ENT_QUOTES | \ENT_HTML5),
                ]));
            },
            $html,
        );
    }
}
