<?php

declare(strict_types=1);

namespace App\Tests\Unit\Search;

use App\Search\ReadModel\ArticleImageQuery;
use App\Search\Twig\ArticleBodyExtension;
use App\Shared\Markdown\MarkdownRenderer;
use App\Shared\Twig\StaffMarkdownExtension;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * `article_body` (#24.6). The first test pins the `<img>` league/commonmark writes for a `bild:` address, which the
 * filter's pattern reads: a library update that changes it fails here, not on the page.
 */
final class ArticleBodyExtensionTest extends TestCase
{
    private const string KNOWN = '019b1a2c-0000-7000-8000-000000000001';

    public function test_commonmark_writes_the_image_the_pattern_reads(): void
    {
        self::assertSame(
            '<p><img src="bild:abc" alt="Ein &quot;Saal&quot; &amp; Garten" /></p>'."\n",
            (new MarkdownRenderer())->render('![Ein "Saal" & Garten](bild:abc)'),
        );
        self::assertSame(
            '<p><img src="bild:abc" alt="Saal" title="Titel" /></p>'."\n",
            (new MarkdownRenderer())->render('![Saal](bild:abc "Titel")'),
        );
    }

    public function test_a_known_image_becomes_a_picture_with_the_description_as_alt(): void
    {
        $html = $this->filter('Vorher ![Ein "Saal" & Garten](bild:'.self::KNOWN.' "Titel") nachher');

        $base = '/media/articles/'.self::KNOWN;
        self::assertStringStartsWith('<p>Vorher <picture><source type="image/webp" srcset="'.$base.'-360.webp 360w, '.$base.'-1280.webp 1280w"', $html);
        self::assertStringContainsString('src="'.$base.'-360.jpg"', $html);
        self::assertStringContainsString('width="1600" height="900" alt="Ein &quot;Saal&quot; &amp; Garten" loading="lazy"', $html);
        self::assertStringEndsWith("</picture> nachher</p>\n", $html);
    }

    public function test_an_unknown_image_prints_nothing(): void
    {
        self::assertSame("<p>Vorher  nachher</p>\n", $this->filter('Vorher ![Saal](bild:gibt-es-nicht) nachher'));
    }

    public function test_other_text_is_what_staff_markdown_renders(): void
    {
        $text = "# Titel\n\nEin **Text** mit [Link](https://example.ch).\n\n![Fremd](https://example.ch/bild.jpg)";

        self::assertSame((new StaffMarkdownExtension(new MarkdownRenderer()))->render($text), $this->filter($text));
    }

    public function test_a_pasted_img_stays_escaped(): void
    {
        $html = $this->filter('<img src="bild:'.self::KNOWN.'" alt="x" />');

        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<picture', $html);
        self::assertStringContainsString('&lt;img', $html);
    }

    private function filter(string $markdown): string
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllKeyValue')->willReturn([self::KNOWN => json_encode([
            'width' => 1600,
            'height' => 900,
            'dominantColor' => '#aabbcc',
            'variants' => ['widths' => [360, 1280], 'formats' => ['webp', 'jpg']],
        ], \JSON_THROW_ON_ERROR)]);
        $extension = new ArticleBodyExtension(new StaffMarkdownExtension(new MarkdownRenderer()), new ArticleImageQuery($connection));

        return $extension->render(new Environment(new FilesystemLoader(\dirname(__DIR__, 3).'/templates')), $markdown);
    }
}
