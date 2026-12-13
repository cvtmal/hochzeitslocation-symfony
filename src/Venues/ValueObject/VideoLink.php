<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

/**
 * A venue's video (#70, R-13): a YouTube or a Vimeo video, nothing else. fromInput() reads the links people copy
 * (`youtube.com/watch?v=`, `youtu.be/`, `/embed/`, `/shorts/`, `vimeo.com/<digits>`, `player.vimeo.com/video/<digits>`;
 * `www.` or `m.` optional, http or https, other query parameters ignored); url() is the canonical link stored in
 * `venues.video_url`, the shape chk_venues_video_url allows. provider(), id() and embedUrl() are for a click-to-load frame (#77).
 */
final readonly class VideoLink
{
    public const string YOUTUBE = 'youtube';
    public const string VIMEO = 'vimeo';

    private const string LINK = '~\Ahttps?://(?<host>[^/?#]+)(?<rest>[/?#].*)?\z~is';
    private const string YOUTUBE_ID = '[A-Za-z0-9_-]{11}';
    private const string VIMEO_ID = '[0-9]{1,20}';
    /** What may follow an id in a path: nothing, or a slash, a query or a fragment. */
    private const string TAIL = '(?:[/?#].*)?\z~s';

    private function __construct(
        private string $provider,
        private string $id,
    ) {
    }

    /**
     * Trims; an empty input is no video.
     *
     * @throws \InvalidArgumentException when the input is not a YouTube or Vimeo video link
     */
    public static function fromInput(?string $input): ?self
    {
        $input = trim((string) $input);
        if ('' === $input) {
            return null;
        }

        return self::parse($input) ?? throw new \InvalidArgumentException('The input is not a YouTube or Vimeo video link.');
    }

    public function url(): string
    {
        return self::YOUTUBE === $this->provider
            ? 'https://www.youtube.com/watch?v='.$this->id
            : 'https://vimeo.com/'.$this->id;
    }

    /**
     * The frame's address for the click-to-load player (#77): YouTube's no-cookie host, Vimeo with Do Not Track.
     * `autoplay=1` because the frame appears only after the visitor's click, so that one click plays the video.
     */
    public function embedUrl(): string
    {
        return self::YOUTUBE === $this->provider
            ? 'https://www.youtube-nocookie.com/embed/'.$this->id.'?autoplay=1'
            : 'https://player.vimeo.com/video/'.$this->id.'?dnt=1&autoplay=1';
    }

    /**
     * `youtube` or `vimeo`.
     */
    public function provider(): string
    {
        return $this->provider;
    }

    public function id(): string
    {
        return $this->id;
    }

    private static function parse(string $input): ?self
    {
        if (1 !== preg_match(self::LINK, $input, $link)) {
            return null;
        }
        $host = (string) preg_replace('/\A(?:www|m)\./', '', strtolower($link['host']));
        $rest = $link['rest'] ?? '';

        return match ($host) {
            'youtube.com' => self::youtubeWatch($rest)
                ?? self::fromPath(self::YOUTUBE, '~\A/(?:embed|shorts)/('.self::YOUTUBE_ID.')'.self::TAIL, $rest),
            'youtu.be' => self::fromPath(self::YOUTUBE, '~\A/('.self::YOUTUBE_ID.')'.self::TAIL, $rest),
            'vimeo.com' => self::fromPath(self::VIMEO, '~\A/('.self::VIMEO_ID.')'.self::TAIL, $rest),
            'player.vimeo.com' => self::fromPath(self::VIMEO, '~\A/video/('.self::VIMEO_ID.')'.self::TAIL, $rest),
            default => null,
        };
    }

    private static function youtubeWatch(string $rest): ?self
    {
        if (1 !== preg_match('~\A/watch/?\?([^#]*)~', $rest, $match)) {
            return null;
        }
        parse_str($match[1], $query);
        $id = $query['v'] ?? null;
        if (!\is_string($id) || 1 !== preg_match('/\A'.self::YOUTUBE_ID.'\z/', $id)) {
            return null;
        }

        return new self(self::YOUTUBE, $id);
    }

    private static function fromPath(string $provider, string $pattern, string $rest): ?self
    {
        return 1 === preg_match($pattern, $rest, $match) ? new self($provider, $match[1]) : null;
    }
}
