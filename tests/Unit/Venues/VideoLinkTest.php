<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues;

use App\Venues\ValueObject\VideoLink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VideoLinkTest extends TestCase
{
    private const string DB_CHECK = '~^https://(www\.youtube\.com/watch\?v=[A-Za-z0-9_-]{11}|vimeo\.com/[0-9]+)$~';

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function links(): iterable
    {
        yield 'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'];
        yield 'watch, no www, http' => ['http://youtube.com/watch?v=dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'];
        yield 'watch, mobile host' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'];
        yield 'watch, extra parameters' => ['https://www.youtube.com/watch?feature=share&v=a-b_c1234XY&t=42s', 'youtube', 'a-b_c1234XY', 'https://www.youtube.com/watch?v=a-b_c1234XY'];
        yield 'short link' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'youtube', 'dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'];
        yield 'embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'];
        yield 'shorts' => ['https://youtube.com/shorts/dQw4w9WgXcQ/', 'youtube', 'dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'];
        yield 'upper-case host, surrounding space' => ['  HTTPS://WWW.YOUTUBE.COM/watch?v=dQw4w9WgXcQ ', 'youtube', 'dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'];
        yield 'vimeo' => ['https://vimeo.com/76979871', 'vimeo', '76979871', 'https://vimeo.com/76979871'];
        yield 'vimeo, www, http' => ['http://www.vimeo.com/76979871', 'vimeo', '76979871', 'https://vimeo.com/76979871'];
        yield 'vimeo player' => ['https://player.vimeo.com/video/76979871?h=abc', 'vimeo', '76979871', 'https://vimeo.com/76979871'];
    }

    #[DataProvider('links')]
    public function test_reads_a_link_and_gives_its_canonical_url(string $input, string $provider, string $id, string $url): void
    {
        $link = VideoLink::fromInput($input);

        self::assertNotNull($link);
        self::assertSame($provider, $link->provider());
        self::assertSame($id, $link->id());
        self::assertSame($url, $link->url());
        self::assertMatchesRegularExpression(self::DB_CHECK, $link->url());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function embeds(): iterable
    {
        $youtube = 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1';
        yield 'youtube watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', $youtube];
        yield 'youtube short link' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', $youtube];
        yield 'youtube shorts' => ['https://youtube.com/shorts/dQw4w9WgXcQ/', $youtube];
        yield 'youtube embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', $youtube];
        yield 'vimeo' => ['https://vimeo.com/76979871', 'https://player.vimeo.com/video/76979871?dnt=1&autoplay=1'];
        yield 'vimeo player' => ['https://player.vimeo.com/video/76979871?h=abc', 'https://player.vimeo.com/video/76979871?dnt=1&autoplay=1'];
    }

    #[DataProvider('embeds')]
    public function test_gives_the_embed_url_of_the_click_to_load_frame(string $input, string $embedUrl): void
    {
        $link = VideoLink::fromInput($input);

        self::assertNotNull($link);
        self::assertSame($embedUrl, $link->embedUrl());
    }

    public function test_blank_is_no_video(): void
    {
        self::assertNull(VideoLink::fromInput(null));
        self::assertNull(VideoLink::fromInput('   '));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'another host' => ['https://example.com/watch?v=dQw4w9WgXcQ'];
        yield 'a host that only starts like youtube' => ['https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ'];
        yield 'youtube as user info' => ['https://youtube.com@evil.example/watch?v=dQw4w9WgXcQ'];
        yield 'a 10-character id' => ['https://www.youtube.com/watch?v=dQw4w9WgXc'];
        yield 'a 12-character embed id' => ['https://www.youtube.com/embed/dQw4w9WgXcQQ'];
        yield 'watch without v' => ['https://www.youtube.com/watch?list=PL123'];
        yield 'a channel' => ['https://www.youtube.com/@remiserebhalde'];
        yield 'vimeo without digits' => ['https://vimeo.com/abc'];
        yield 'vimeo channel' => ['https://vimeo.com/channels/staffpicks'];
        yield 'no scheme' => ['www.youtube.com/watch?v=dQw4w9WgXcQ'];
        yield 'javascript' => ['javascript:alert(1)'];
    }

    #[DataProvider('refused')]
    public function test_refuses_anything_but_a_youtube_or_vimeo_video(string $input): void
    {
        $this->expectException(\InvalidArgumentException::class);

        VideoLink::fromInput($input);
    }
}
